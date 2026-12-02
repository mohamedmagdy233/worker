<?php
mb_internal_encoding('UTF-8');
date_default_timezone_set('Africa/Cairo');

// ملاحظة: لتغيير التوكن بعدين، غيّر القيمة جوه الـ'' في سطر $accessToken تحت،
// أو الأفضل ضيف secret باسم FB_TOKEN في GitHub (Settings > Secrets > Actions) وهيتاخد بدل القيمة اللي هنا.
$pageId = '434309674008905';
$accessToken = getenv('FB_TOKEN') ?: 'EAARdg15lAY8BSSOZCuzBq7xLpKVVRwlb41BMwEcZAXnbD65x6AdDDxoMf2NoXqH0BZConBvxcHA8mb5auwTB5UYZAviyTySJJbk56hEn1sEH1zyAcTLd2Fm1VVIrLVBe2WlNd2aMe2nRyc7afA4dOIy3cwaBWh588n5o8fFK47eVNB03l92paZAFiX1sMTpmuQSLX';
$dry = getenv('DRY_RUN') ? true : false;

function getJson($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => true]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) return null;
    return json_decode($body, true);
}

function pick($arr) { return $arr[array_rand($arr)]; }

// ---------- آية + تفسير (التفسير الميسر) من api.alquran.cloud ----------
function ayahPost($fridayKahf) {
    for ($i = 0; $i < 5; $i++) {
        if ($fridayKahf) {
            $ref = '18:' . mt_rand(1, 110);
        } else {
            $ref = (string) mt_rand(1, 6236);
        }
        $d = getJson("https://api.alquran.cloud/v1/ayah/$ref/editions/quran-uthmani,ar.muyassar");
        if (!$d || empty($d['data'][0]['text']) || empty($d['data'][1]['text'])) continue;
        $ayah = trim($d['data'][0]['text']);
        $tafsir = trim($d['data'][1]['text']);
        $surah = $d['data'][0]['surah']['name'];
        $num = $d['data'][0]['numberInSurah'];
        if (mb_strlen($tafsir) > 450) continue; // نتجنب التفسير الطويل
        return [
            'body' => "﴿ $ayah ﴾\n\n📖 $surah - الآية $num\n\n💡 التفسير الميسر:\n$tafsir",
            'tags' => ['#القرآن_الكريم', '#تدبر', '#آية_وتفسير'],
        ];
    }
    return null;
}

// ---------- حديث صحيح مع الدرجة والمصدر من موسوعة الأحاديث HadeethEnc ----------
function hadithPost() {
    $base = 'https://hadeethenc.com/api/v1';
    $roots = getJson("$base/categories/roots/?language=ar");
    if (!$roots) return null;
    for ($i = 0; $i < 10; $i++) {
        $cat = pick($roots);
        $list = getJson("$base/hadeeths/list/?language=ar&category_id=" . $cat['id'] . "&page=1&per_page=50");
        if (!$list || empty($list['data'])) continue;
        $item = pick($list['data']);
        $h = getJson("$base/hadeeths/one/?language=ar&id=" . $item['id']);
        if (!$h || empty($h['hadeeth'])) continue;
        $grade = $h['grade'] ?? '';
        if (mb_strpos($grade, 'صحيح') === false) continue;   // صحيح فقط
        $text = trim($h['hadeeth']);
        if (mb_strlen($text) > 500) continue;                // قصير يتقرا
        $attr = trim($h['attribution'] ?? '');
        $body = "«{$text}»\n\n📚 الراوي/المصدر: $attr";
        if (!empty($h['reference'])) {
            $refLines = explode("\n", trim($h['reference']));
            $body .= "\n📌 " . trim($refLines[0]);
        }
        $body .= "\n✅ الدرجة: $grade";
        return ['body' => $body, 'tags' => ['#حديث_شريف', '#سنة_نبوية', '#أحاديث_صحيحة']];
    }
    return null;
}

$questions = [
    'إيه أكتر معنى لمسك في الآية/الحديث ده؟ شاركنا في التعليقات 👇',
    'إيه حاجة هتطبقها النهارده من الكلام ده؟ 👇',
    'تعرف حد محتاج يسمع الكلام ده؟ ابعتله ❤️',
    'قول "سبحان الله وبحمده" في التعليقات وخلّيها صدقة جارية 🤍',
    'إيه أكتر آية أو حديث بيريّحك؟ 👇',
];

$now = new DateTime('now', new DateTimeZone('Africa/Cairo'));
$hour = (int) $now->format('G');
$isFriday = ($now->format('N') == 5);
$morning = ($hour < 15);

if ($morning) {
    $post = ayahPost($isFriday);
    if (!$post) $post = hadithPost();
} else {
    $post = hadithPost();
    if (!$post) $post = ayahPost(false);
}
if (!$post) { echo "مفيش محتوى متاح دلوقتي، هنحاول في الميعاد الجاي.\n"; exit(1); }

$intro = $isFriday ? "جمعة مباركة 🤍 اللهم صلِّ وسلِّم على نبينا محمد ﷺ\n\n" : '';
$message = $intro . $post['body'] . "\n\n" . pick($questions) . "\n\n" . implode(' ', $post['tags']) . ' #الأثر_الطيب';

if ($dry) { echo $message . "\n"; exit(0); }

$ch = curl_init("https://graph.facebook.com/v23.0/$pageId/feed");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_POSTFIELDS => http_build_query(['message' => $message, 'access_token' => $accessToken]),
]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
$r = json_decode($body, true);
if ($code === 200 && isset($r['id'])) {
    echo "تم النشر ✅ " . $r['id'] . "\n" . $message . "\n";
} else {
    echo "فشل النشر (HTTP $code)\n" . ($r['error']['message'] ?? $body) . "\n";
    exit(1);
}
