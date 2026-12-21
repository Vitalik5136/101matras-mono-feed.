<?php
// ==========================================
// CONFIGURATION
// ==========================================
define('HOROSHOP_FEED_URL', 'https://101matras.ua/content/export/dd757bfda4c054c1f046c00885623795.xml');
define('SUPPLIER_STOCK_CSV_URL', 'https://docs.google.com/spreadsheets/d/e/2PACX-1vRGcRlGkFyXq5e7fp6crNoKM3iOyp7A96vCHGjTBvK_FJz0uHXkkf8kqUCFPkAbHBPHWDM_aHcqeClU/pub?gid=1912985661&single=true&output=tsv');

// ---------------------------------------------------------------
// Точкове блокування окремих товарів за vendorCode (артикул з 1С).
// 'remove'      -- товар не потрапляє у фід взагалі
// 'unavailable' -- товар лишається, але недоступний до замовлення
// ---------------------------------------------------------------
$BLOCKED_SKUS = [
    'УТ000099199', // Матрац Eurosleep City Twin Cocos 17 -- ціна вказана за кв. метр

    // --- DORMISAN Luna: модель повністю виключена з фіда (усі 16 розмірів) ---
    '00000001659', 'УТ000008584', 'УТ000008585', 'УТ000008586', 'УТ000008587',
    'УТ000008588', 'УТ000008591', 'УТ000008592', 'УТ000008593', 'УТ000008594',
    'УТ000008595', 'УТ000008596', 'УТ000008590', 'УТ000008598', 'УТ000108626',
    'УТ000108627',

    // --- EMM Twist / Twist Cocos / Karat / Agat: повністю виключені з фіда ---
    'УТ000108939', 'УТ000108940', 'УТ000108947', 'УТ000108941', 'УТ000108948',
    'УТ000108942', 'УТ000108949', 'УТ000108943', 'УТ000108950', 'УТ000108944',
    'УТ000108951', 'УТ000108945', 'УТ000108952', 'УТ000108946', 'УТ000108953',
    'УТ000108954', // EMM Twist (16 розмірів)
    'УТ000108958', // EMM Agat
    'УТ000108957', // EMM Karat
    'УТ000111348', 'УТ000111349', 'УТ000111356', 'УТ000111350', 'УТ000111357',
    'УТ000111351', 'УТ000111358', 'УТ000111352', 'УТ000111359', 'УТ000111353',
    'УТ000111360', 'УТ000111354', 'УТ000111361', 'УТ000111355', 'УТ000111362',
    'УТ000111363', // EMM Twist Cocos (16 розмірів)
];
define('BLOCKED_SKU_MODE', 'remove'); // 'remove' | 'unavailable'

// ---------------------------------------------------------------
// Бренди, які лишаються у фіді, але завжди позначені як недоступні
// до замовлення (Мономаркет їх бачить, замовити не можна).
// Підрядковий пошук без урахування регістру -- 'brn' ловить і
// "BRN", і "BRN Family" одним записом.
// DORMISAN прибрано звідси 2026-09-24 -- тепер доступний до
// замовлення, термін відправки 14 днів (див. нижче в type=prices).
// ---------------------------------------------------------------
// 2026-12-01: Billerbeck додано сюди за проханням Віталика -- раніше
// бренд слідував за реальним прапорцем Horoshop (був замовлений
// одеяло Billerbeck, яке Horoshop помилково/на той момент позначив як
// "в наявності"). Тепер Billerbeck завжди "Немає в наявності", як і
// решта брендів у цьому списку, незалежно від прапорця Horoshop.
// 2026-12-18: Materasso (матраси) додано сюди за проханням Віталика --
// завжди "Немає в наявності", незалежно від прапорця Horoshop.
// 2026-12-18: Come-for Aero прибрано звідси за проханням Віталика --
// раніше бренд був прихований із 15 окремими дозволеними моделями
// (див. $COME_FOR_ENABLED_MODELS нижче, тепер порожній), тепер весь
// бренд виходить із прихованих і живе за звичайними правилами, як і
// решта "неприхованих" брендів матраців (уся розмірна сітка -- "в
// наявності" в каталозі, окрім "турецьких" брендів, див. вище).
// 2026-12-21: DORMISAN додано сюди за проханням Віталика -- завжди
// "Немає в наявності", незалежно від прапорця Horoshop. (Раніше, з
// 2026-09-24, бренд навпаки був прибраний зі скритих і йшов за
// власним правилом -- завжди 14 днів відправки; це правило лишається
// в коді нижче на випадок, якщо бренд колись знову розкриють, але
// тепер isHiddenBrand() все одно перекриває його остаточним
// "Немає в наявності".)
$HIDDEN_BRANDS = ['brn', 'magniflex', 'jbm', 'billerbeck', 'біллербек', 'биллербек', 'materasso', 'матерасо', 'матерассо', 'dormisan'];

function isHiddenBrand($brand) {
    global $HIDDEN_BRANDS;
    foreach ($HIDDEN_BRANDS as $b) {
        if (mb_stripos($brand, $b) !== false) return true;
    }
    return false;
}

// ---------------------------------------------------------------
// 2026-12-18, за проханням Віталика: у каталозі (type=catalog) для
// звичайних брендів матраців <availability> досі просто дзеркалило
// сирий прапорець Horoshop по кожному розміру окремо -- тобто якщо
// Horoshop зараз позначив конкретний розмір як "немає в наявності",
// то й у каталозі він лишався недоступним, НАВІТЬ ХОЧА у прайс-листі
// (type=prices) цей самий матрац вже давно завжди показується
// доступним (з довшим терміном відправки, якщо реально немає в
// наявності) -- це й спричиняло розбіжність: Мономаркет орієнтується
// саме на каталог, тож реально показував покупцям лише ту частину
// розмірної сітки, яку Horoshop зараз тримає "в наявності" (приклад:
// EMM Take&Go Slim Roll -- з 13 розмірів доступними лишались лише 4).
//
// Тепер: уся розмірна сітка матраців показується в каталозі як "в
// наявності" (так само, як вже робилось у прайс-листі) -- термін
// відправки (days_to_dispatch, у type=prices) і далі залежить від
// реального залишку/прапорця Horoshop за звичайними правилами бренду,
// це правило міняє лише видимість (availability) у каталозі.
//
// ВИНЯТОК -- "турецькі" бренди матраців (перелік від Віталика):
// для них наявність і далі має відображати РЕАЛЬНИЙ стан (прапорець
// Horoshop по конкретному розміру), тобто показувати тільки ті
// розміри, які справді є в наявності зараз -- так само, як це вже й
// було до цієї правки.
// 2026-12-18: BRN прибрано з цього списку -- BRN/BRN Family тепер
// ПОВНІСТЮ прихований бренд (через $HIDDEN_BRANDS, без жодних
// винятків, див. $BRN_ENABLED_MODELS вище), а не "показувати лише
// реальний залишок". "Турецькими" з реальним залишком лишаються
// тільки Artisan, SILENCE, FDM.
$TURKISH_REAL_STOCK_BRANDS = ['silence', 'fdm', 'artisan'];

function isTurkishRealStockBrand($brand) {
    global $TURKISH_REAL_STOCK_BRANDS;
    foreach ($TURKISH_REAL_STOCK_BRANDS as $b) {
        if (mb_stripos($brand, $b) !== false) return true;
    }
    return false;
}

// ---------------------------------------------------------------
// Виняток для бренду BRN: решта BRN лишається прихованою (через
// $HIDDEN_BRANDS вище), але ці конкретні моделі й розміри можна
// зробити доступними до замовлення з кількістю "10 шт.", коли буде
// підтвердження реального залишку від постачальника.
//   - 2026-09-17: King Firm додано (тестова позиція).
//   - 2026-10-11: Exuberant, Elegant, Eclipse, Majestic додано.
//   - 2026-10-12: усі винятки прибрано за проханням Віталика -- весь
//     BRN знову позначається як "Немає в наявності", без винятків.
//   - 2026-11-06: ці ж 5 моделей знову додано, за конкретними розмірами
//     від Віталика, разом із терміном відправки 3 дні (див. нижче,
//     де застосовується $isBrnEnabledException -- там тепер явно
//     ставиться daysToDispatch = 3, а не звичайне правило за
//     прапорцем Horoshop).
//   - 2026-11-26: Exuberant (160x200, 180x200, 200x200) прибрано за
//     проханням Віталика -- знову "Немає в наявності", як решта BRN.
//   - 2026-12-18: усі залишені винятки (Elegant, Eclipse, Majestic,
//     King Firm) прибрано за проханням Віталика -- BRN і BRN Family
//     тепер ПОВНІСТЮ приховані, без жодних винятків (BRN більше НЕ
//     входить до "турецьких" брендів із реальним залишком нижче --
//     решта "турецьких" брендів (Artisan, SILENCE, FDM) і далі
//     показують реальний стан, а BRN завжди "Немає в наявності").
// ---------------------------------------------------------------
$BRN_ENABLED_MODELS = [];

function brnSizeToPattern($size) {
    $parts = preg_split('/x/i', $size);
    if (count($parts) !== 2) return preg_quote($size, '/');
    return preg_quote(trim($parts[0]), '/') . '\s*[xхX×]\s*' . preg_quote(trim($parts[1]), '/');
}

function isBrnEnabledModelSize($brand, $title) {
    global $BRN_ENABLED_MODELS;
    if (mb_stripos($brand, 'brn') === false) return false;
    foreach ($BRN_ENABLED_MODELS as $model => $sizes) {
        if (mb_stripos($title, $model) === false) continue;
        if ($sizes === null) return true; // усі розміри цієї моделі
        foreach ($sizes as $size) {
            if (preg_match('/' . brnSizeToPattern($size) . '/ui', $title)) return true;
        }
        return false; // модель знайдена, але розмір не з дозволеного списку
    }
    return false;
}

// ---------------------------------------------------------------
// Виняток для бренду Come-for Aero -- БУВ за проханням Віталика,
// 2026-11-23: 15 конкретних модельних ліній показувались доступними,
// решта бренду лишалась прихованою (через $HIDDEN_BRANDS).
//   - 2026-12-18: за проханням Віталика Come-for Aero повністю
//     прибрано з $HIDDEN_BRANDS (див. вище) -- тепер УВЕСЬ бренд живе
//     за звичайними правилами, однаково для будь-якої моделі, тож цей
//     окремий список винятків більше не потрібен і лишений порожнім.
// ---------------------------------------------------------------
$COME_FOR_ENABLED_MODELS = [];

function isComeForEnabledModel($brand, $title) {
    global $COME_FOR_ENABLED_MODELS;
    if (mb_stripos($brand, 'come-for') === false) return false;
    foreach ($COME_FOR_ENABLED_MODELS as $model) {
        if (mb_stripos($title, $model) !== false) return true;
    }
    return false;
}

// ---------------------------------------------------------------
// Точкове блокування за НАЗВОЮ моделі (коли точних артикулів/SKU
// немає під рукою -- працює для будь-якого розміру товару з такою
// назвою, автоматично, без потреби перелічувати кожен варіант).
// Повністю видаляє товар із фіда (усі три типи: catalog/prices/variants).
//   - "EMM Sleep&Fly Organic" -- прибрано 2026-10-05.
//   - "Матрас Arabeska"       -- прибрано 2026-10-05, КРІМ "Arabeska Boho",
//                                який лишається в фіді як і раніше.
// ---------------------------------------------------------------
function isBlockedTitle($title) {
    if (mb_stripos($title, 'sleep&fly organic') !== false
        || mb_stripos($title, 'sleep & fly organic') !== false) {
        return true;
    }
    if (mb_stripos($title, 'arabeska') !== false && mb_stripos($title, 'boho') === false) {
        return true;
    }
    return false;
}

function isBlockedSku($offer) {
    global $BLOCKED_SKUS;
    if (empty($BLOCKED_SKUS)) return false;
    $vc = isset($offer->vendorCode) ? trim((string)$offer->vendorCode) : '';
    if ($vc === '') return false;
    foreach ($BLOCKED_SKUS as $blocked) {
        if (mb_strtoupper(trim($blocked)) === mb_strtoupper($vc)) return true;
    }
    return false;
}

// ---------------------------------------------------------------
// "Розмір під замовлення" / "ціна за м2" detector -- extracted into
// its own function (2026-10-29) so both type=prices (availability)
// and type=catalog (listing) use exactly the same rule instead of
// two copies that could drift apart. A product matching this has no
// fixed size/price, so it can never satisfy Мономаркет's required
// size characteristics (Розмір матрацу / Спальний розмір / Ширина і
// Довжина матрацу) -- Мономаркет flagged these as a catalog problem
// (quality report, 2026-10-29: "Нестандарт, ціна за м2" / "розмір
// матрацу на замовлення" / etc.), so type=catalog now excludes them
// entirely rather than listing them with characteristics that can
// never be filled in.
// ---------------------------------------------------------------
function isCustomSizeOrderTitle($title) {
    return mb_stripos($title, 'під замов') !== false // catches "під замовлення" even truncated to "під замов" (Horoshop cuts long titles)
        || mb_stripos($title, 'розмір під замовлення') !== false
        || mb_stripos($title, 'под заказ') !== false
        || mb_stripos($title, 'размер под') !== false
        || mb_stripos($title, 'нестандарт') !== false
        || mb_stripos($title, 'ціна за м2') !== false
        || mb_stripos($title, 'цена за м2') !== false;
}

// ---------------------------------------------------------------
// Fallback brand detection (2026-10-29): Мономаркет's product-quality
// report flagged 93 products with a missing "brand" option entirely
// -- these are offers where Horoshop's own <vendor> tag came through
// empty, so $brand was being sent to Мономаркет as "". This also
// silently broke the brand-specific rules above (Billerbeck/
// Eurosleep/EMM/DORMISAN/hidden-brands) for any of those 93 products
// that actually belong to one of those brands, since those all key
// off the same empty vendor field. When <vendor> is empty, fall back
// to spotting a known brand name inside the title instead of sending
// a blank brand.
// ---------------------------------------------------------------
const KNOWN_BRAND_KEYWORDS = [
    'billerbeck' => 'Billerbeck',
    'біллербек' => 'Billerbeck',
    'биллербек' => 'Billerbeck',
    'eurosleep' => 'Eurosleep',
    'euroslip' => 'Eurosleep',
    'єврослип' => 'Eurosleep',
    'еврослип' => 'Eurosleep',
    // 2026-11-13: "Simplex" is an Eurosleep topper model line whose
    // title apparently doesn't contain the word "Eurosleep"/"Евросліп"
    // at all, and whose Horoshop <vendor> field is empty -- so it fell
    // through both the vendor check and the eurosleep keyword check
    // below, and never got the brand's 10-day dispatch rule (type=prices)
    // or correct brand (type=catalog). Mapping it straight to Eurosleep here.
    'simplex' => 'Eurosleep',
    'сімплекс' => 'Eurosleep',
    'симплекс' => 'Eurosleep',
    'dormisan' => 'DORMISAN',
    'vitalson' => 'VitalSon',
    'come-for aero' => 'Come-for Aero',
    'magniflex' => 'Magniflex',
    'jbm' => 'JBM',
    'brn' => 'BRN',
    'emm' => 'EMM',
    'chef' => 'Chef',
];

function inferBrandFromTitle($title) {
    foreach (KNOWN_BRAND_KEYWORDS as $needle => $canonicalBrand) {
        if (mb_stripos($title, $needle) !== false) return $canonicalBrand;
    }
    return '';
}

ini_set('memory_limit', '512M');
set_time_limit(120);

// ==========================================
// FETCH SOURCE FEED (streamed to disk, not memory)
// ==========================================
function downloadFeedToFile($url, $tmpPath, &$errorMsg = '') {
    $fp = fopen($tmpPath, 'w');
    if (!$fp) {
        $errorMsg = "could not open temp file for writing";
        return false;
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_FILE, $fp); // stream response body straight to disk
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_TIMEOUT, 90);
    $headers = [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        'Accept-Language: uk-UA,uk;q=0.9,en-US;q=0.8,en;q=0.7',
        'Cache-Control: no-cache',
        'Pragma: no-cache',
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');
    $ok = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    if (!$ok || $httpCode !== 200) {
        $errorMsg = "HTTP Code: {$httpCode}. cURL Error: {$curlErr}";
        @unlink($tmpPath);
        return false;
    }
    return true;
}

$tmpFeedFile = tempnam(sys_get_temp_dir(), 'feed_');
$fetchError = '';
if (!downloadFeedToFile(HOROSHOP_FEED_URL, $tmpFeedFile, $fetchError)) {
    http_response_code(500);
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<error>Error fetching source Horoshop XML feed. Details: " . htmlspecialchars($fetchError) . "</error>";
    exit;
}
register_shutdown_function(function () use ($tmpFeedFile) { @unlink($tmpFeedFile); });

// Reads <offer> elements one at a time from the downloaded file using
// XMLReader (a forward-only pull parser) instead of loading the whole feed
// into one big SimpleXML tree. This is what actually fixes the memory
// limit crashes on a large catalog: peak memory now stays roughly the size
// of ONE offer at a time, not the whole feed. Each yielded $offer behaves
// exactly like the old SimpleXMLElement (same ->tag and ->tag['attr']
// access), so the rest of the per-offer logic below is unchanged.
function iterateOffers($tmpPath) {
    $reader = new XMLReader();
    $reader->open($tmpPath);
    while ($reader->read()) {
        if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'offer') {
            $node = $reader->expand();
            $dom = new DOMDocument();
            $imported = $dom->importNode($node, true);
            $dom->appendChild($imported);
            yield simplexml_import_dom($imported);
            $reader->next(); // skip past this offer's children, move to the next sibling
        }
    }
    $reader->close();
}

// Small, cheap first pass just to build the category id -> name map
// (categories are a short section near the top of the file, so this pass
// stops as soon as it reaches <offers>).
$categoryNames = [];
$catReader = new XMLReader();
$catReader->open($tmpFeedFile);
while ($catReader->read()) {
    if ($catReader->nodeType === XMLReader::ELEMENT && $catReader->name === 'category') {
        $id = $catReader->getAttribute('id');
        $catNode = $catReader->expand();
        if ($id !== null) $categoryNames[$id] = trim($catNode->textContent);
    } elseif ($catReader->nodeType === XMLReader::ELEMENT && $catReader->name === 'offers') {
        break; // categories are always listed before offers in this feed
    }
}
$catReader->close();

$type = isset($_GET['type']) ? strtolower($_GET['type']) : 'catalog';

// ==========================================
// SHARED HELPERS
// ==========================================

// GS1 restricted-circulation prefix ("20") -- reserved for internal/company
// use, will never collide with a real manufacturer barcode. Deterministic:
// same offer id always produces the same barcode.
//
// !!! DO NOT CHANGE THIS FUNCTION'S LOGIC !!!
// Changing the formula here would reassign a DIFFERENT barcode to every
// existing product the next time this runs -- breaking the "permanently
// pinned to the product" guarantee. If a real barcode is ever needed
// instead, add it to the source feed (see the barcode override check
// below) rather than editing this function.
function generateBarcode($offerId) {
    $digits = preg_replace('/\D/', '', (string)$offerId);
    if ($digits === '') $digits = '0';
    $body = '20' . str_pad(substr($digits, -10), 10, '0', STR_PAD_LEFT);
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $n = (int)$body[$i];
        $sum += ($i % 2 === 0) ? $n : $n * 3;
    }
    $check = (10 - ($sum % 10)) % 10;
    return $body . $check;
}

// Forbidden topics that must not appear inside <description>: warranty,
// delivery, payment, discounts/promos, "why buy from us" sales pitches.
$FORBIDDEN_KEYWORDS = [
    'гарант', 'доставк', 'оплат', 'розрахун', 'знижк', 'акці', 'розстроч',
    'чому необхідно купити', 'чому потрібно купити', 'вигідні умови',
    'консультац', 'шоурум', 'магазин',
];

// A paragraph mentioning a currency amount ("+2170 грн", "-3640 грн") is
// always configuration/option pricing that leaked into the description --
// this never belongs there (price lives in the separate price-list feed,
// not as free text), so it's removed regardless of the heading above it.
function containsPriceAmount($text) {
    return (bool)preg_match('/\d+\s*(грн|₴|uah)\b/ui', $text);
}

function containsForbidden($text, $keywords) {
    $low = mb_strtolower($text);
    foreach ($keywords as $kw) {
        if (mb_strpos($low, $kw) !== false) return true;
    }
    return false;
}

// Cleans description HTML down to the allowed tag set (h5, br, ul, li, p,
// img) and strips out paragraphs/headings that talk about forbidden topics.
function cleanDescription($html, $forbiddenKeywords) {
    if (trim($html) === '') return '';

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $root = $doc->getElementsByTagName('div')->item(0);
    if (!$root) return strip_tags($html, '<h5><br><ul><li><p><img>');

    // Remove headings (and following siblings up to next heading) whose
    // text matches a forbidden topic.
    $headings = [];
    foreach (['h2', 'h3', 'h4'] as $tag) {
        foreach ($doc->getElementsByTagName($tag) as $h) $headings[] = $h;
    }
    foreach ($headings as $h) {
        if (!$h->parentNode) continue; // already removed
        $text = trim($h->textContent);
        if (containsForbidden($text, $forbiddenKeywords)) {
            $sibling = $h->nextSibling;
            while ($sibling) {
                $next = $sibling->nextSibling;
                if ($sibling->nodeType === XML_ELEMENT_NODE && in_array($sibling->tagName, ['h2', 'h3', 'h4'])) {
                    break;
                }
                $sibling->parentNode->removeChild($sibling);
                $sibling = $next;
            }
            $h->parentNode->removeChild($h);
        }
    }

    // Remove any remaining <p>/<div> whose own text mentions a forbidden
    // topic. IMPORTANT: never match against $root itself -- $root's
    // aggregated textContent includes EVERY descendant's text (including
    // heading titles), so checking it against the same keyword list can
    // catastrophically wipe the entire description if a keyword merely
    // appears anywhere at all in the document (e.g. inside a heading like
    // "Додаткові опції:").
    $blocks = [];
    foreach (['p', 'div'] as $tag) {
        foreach ($doc->getElementsByTagName($tag) as $b) {
            if ($b !== $root) $blocks[] = $b;
        }
    }
    foreach ($blocks as $b) {
        if (!$b->parentNode) continue;
        $text = trim($b->textContent);
        if ($text !== '' && (containsForbidden($text, $forbiddenKeywords) || containsPriceAmount($text))) {
            $b->parentNode->removeChild($b);
        }
    }

    // Normalize h2/h3/h4 -> h5 (only h5 is allowed)
    foreach (['h2', 'h3', 'h4'] as $tag) {
        $nodes = [];
        foreach ($doc->getElementsByTagName($tag) as $n) $nodes[] = $n;
        foreach ($nodes as $n) {
            $h5 = $doc->createElement('h5');
            while ($n->firstChild) $h5->appendChild($n->firstChild);
            $n->parentNode->replaceChild($h5, $n);
        }
    }

    // Drop any heading that no longer has content under it (its
    // paragraphs got removed above, e.g. "Додаткові опції:" once all the
    // priced option lines beneath it are gone).
    $headingsNow = [];
    foreach ($doc->getElementsByTagName('h5') as $h) $headingsNow[] = $h;
    foreach ($headingsNow as $h) {
        if (!$h->parentNode) continue;
        $sibling = $h->nextSibling;
        while ($sibling && $sibling->nodeType === XML_TEXT_NODE && trim($sibling->textContent) === '') {
            $sibling = $sibling->nextSibling;
        }
        $hasContent = $sibling && !($sibling->nodeType === XML_ELEMENT_NODE && $sibling->tagName === 'h5');
        if (!$hasContent) {
            $h->parentNode->removeChild($h);
        }
    }

    $html2 = '';
    foreach ($root->childNodes as $child) {
        $html2 .= $doc->saveHTML($child);
    }

    // Strip to allowed tags, drop all attributes except img's src/alt.
    $html2 = preg_replace_callback(
        '/<img[^>]*>/i',
        function ($m) {
            preg_match('/src="([^"]*)"/i', $m[0], $srcM);
            preg_match('/alt="([^"]*)"/i', $m[0], $altM);
            $src = $srcM[1] ?? '';
            $alt = $altM[1] ?? '';
            if ($src === '') return '';
            return '<img alt="' . htmlspecialchars($alt) . '" src="' . htmlspecialchars($src) . '">';
        },
        $html2
    );
    $html2 = strip_tags($html2, '<h5><br><ul><li><p><img>');
    // strip_tags keeps attributes on non-img tags too -- remove them.
    $html2 = preg_replace('/<(h5|br|ul|li|p)\s+[^>]*>/i', '<$1>', $html2);
    $html2 = preg_replace('/\n\s*\n+/', "\n", trim($html2));
    return $html2;
}

// Extracts "Label: value" spec lines (Тип, Жорсткість, Навантаження,
// Об'ємна висота, Країна виробник) from raw description text.
//
// 2026-10-29: Мономаркет's quality report flagged "Розподіл
// навантаження" (load_distribution) as the single most commonly
// missing characteristic (151 of 274 products). The old version of
// this function collapsed EVERY "...навантаження" label it found
// into one generic "Максимальне навантаження" bucket, so a
// "Розподіл навантаження" line in the source description -- if
// present -- was being renamed and never reached Мономаркет under
// the name it actually asks for. Now the two are kept distinct: a
// line literally about "розподіл" keeps that name, everything else
// navantazhennya-related still falls back to "Максимальне
// навантаження" as before. This does NOT invent a value Horoshop
// doesn't provide -- if "Розподіл навантаження" genuinely isn't in
// the source description for a given product, it will still come
// out missing, same as before.
function extractSpecs($html) {
    $specs = [];
    $labels = [
        "Тип", "Жорсткість", "Навантаження",
        "Розподіл навантаження",
        "Максимальне навантаження на 1 спальне місце",
        "Об'ємна висота", "Об’ємна висота",
        "Країна виробник", "Країна-виробник", "Країна - виробник",
    ];
    $text = strip_tags(str_replace(['</p>', '<br>', '<br/>'], "\n", $html));
    foreach (explode("\n", $text) as $line) {
        $line = trim($line);
        foreach ($labels as $label) {
            if (preg_match('/^' . preg_quote($label, '/') . '\s*[:\-]\s*(.+)$/u', $line, $m)) {
                $value = rtrim(trim($m[1]), ';');
                $normLabel = $label;
                if (mb_strpos($label, 'висота') !== false) $normLabel = "Об'ємна висота";
                elseif (mb_strpos($label, 'виробник') !== false) $normLabel = "Країна виробник";
                elseif (mb_stripos($label, 'розподіл') !== false) $normLabel = "Розподіл навантаження";
                elseif (mb_strpos($label, 'навантаження') !== false) $normLabel = "Максимальне навантаження";
                if ($value !== '') $specs[$normLabel] = $value;
            }
        }
    }
    return $specs;
}

// Keyword-based leaf category classifier (title first, description as
// fallback) -- same rules as suggest_categories.py.
function suggestCategory($title, $descriptionText, $topCategoryId) {
    $rules = [
        '1061' => [
            ['/рулон|\broll\b/ui', 'Матраци в рулоні'],
            ['/кокос/ui', 'З Кокосом'],
            ['/мемор[іi]|memory/ui', 'З меморі'],
            ['/латекс/ui', 'З Латексом'],
            ['/дитяч/ui', 'Дитячі матраци'],
            ['/ортопед/ui', 'Ортопедичні матраци'],
            ['/бонел|bonnel/ui', 'Матраци Bonnel'],
            ['/ел[іi]т|прем[іi]ум|premium|люкс/ui', 'Елітні'],
            ['/топ[ое]р|topper/ui', 'Матраци на диван'],
        ],
        '1064' => [
            ['/подорож|travel/ui', 'Для подорожей'],
            ['/мемор[іi]|memory/ui', 'Меморі'],
            ["/пух|пір'ям|пір'я/ui", 'Пухові та пір\'яні'],
            ['/\bгел\b|gel/ui', 'З гелем'],
            ['/латекс/ui', 'Латексні'],
            ['/антиалерг/ui', 'Антиалергенні'],
            ['/дит/ui', 'Для дітей'],
            ['/ортопед/ui', 'Ортопедичні'],
        ],
        '1059' => [
            ['/\bпм\b|підйомн/ui', 'З Підйомним Механізмом'],
            ["/м'яке узголів'я|узголів'я/ui", 'З м\'яким узголів\'ям'],
            ['/метал/ui', 'Металеві'],
            ['/лофт|loft/ui', 'Лофт'],
            ['/каркас/ui', 'Каркаси'],
            ['/бук|дерев|natural|еко/ui', 'Дерев\'яні'],
        ],
        '1062' => [
            ['/водонепрон|непромок|waterproof|aquastop/ui', 'Водонепроникний'],
            ['/на гумц|гумка по кут|резинка по периметру/ui', 'На гумках по кутах'],
            ['/натяжн.*борт|з бортом/ui', 'Натяжний з бортом'],
            ['/чохол.*блискавц|блискавц.*чохол/ui', 'Чохол на блискавці'],
        ],
        '1063' => [
            ['/\bзима\b|winter/ui', 'Зимові'],
            ['/\bл[іi]то\b|summer/ui', 'Літні'],
            ['/дем[іi]сезон|весна|осінь|autumn/ui', 'Весна - Осінь'],
            ['/пух/ui', 'Пухові'],
            ['/вовн|шерст/ui', 'Вовняні'],
            ['/дит/ui', 'Дитячі'],
            ['/антиалерг/ui', 'Антиалергенні'],
        ],
    ];
    $descFallback = [
        '1061' => [
            ['/без\s*пружин|безпружин/ui', 'Безпружинні матраци'],
            ['/незалежних пружин|pocket spring|блок пружин|independent spring/ui', 'Ортопедичні матраци'],
            ['/кокос/ui', 'З Кокосом'],
            ['/мемор[іi]|memory/ui', 'З меморі'],
            ['/латекс/ui', 'З Латексом'],
        ],
    ];
    foreach ($rules[$topCategoryId] ?? [] as [$pattern, $leaf]) {
        if (preg_match($pattern, $title)) return $leaf;
    }
    foreach ($descFallback[$topCategoryId] ?? [] as [$pattern, $leaf]) {
        if (preg_match($pattern, $descriptionText)) return $leaf;
    }
    return '';
}

// Estimates package L/W/H (cm) from a "WxL" + optional "(NNсм)" pattern
// already stated in the title. Returns null if no size found. Weight is
// intentionally NOT estimated (too unreliable from a simple formula).
function estimateDimensions($title) {
    if (!preg_match('/(\d{2,3})\s*[xхХ×]\s*(\d{2,3})/u', $title, $m)) return null;
    $width = (float)$m[1];
    $length = (float)$m[2];
    if (preg_match('/\(\s*(\d{1,2}(?:[.,]\d)?)\s*см\s*\)/u', $title, $tm)) {
        $height = (float)str_replace(',', '.', $tm[1]);
    } else {
        $height = 20.0; // generic fallback, low confidence
    }
    return ['width' => round($width), 'length' => round($length), 'height' => round($height)];
}

function warrantyMonths($text) {
    if (preg_match('/(\d+)\s*мес/ui', $text, $m)) return (int)$m[1];
    return 0;
}

// ==========================================
// Supplier stock matching (mattresses only)
// ==========================================
// The supplier's stock spreadsheet has no shared article/SKU with our
// catalog -- only free-text model names ("FORTUNA FDM MATTRESS 90*200cm").
// We match by (model keyword, size) instead. This is inherently fuzzier
// than matching by code, but it's the best available signal given what
// the supplier provides.

function extractSizeKey($text) {
    if (preg_match('/(\d{2,3})\s*[*xхX×]\s*(\d{2,3})/u', $text ?? '', $m)) {
        $a = (int)$m[1];
        $b = (int)$m[2];
        return $a < $b ? "$a-$b" : "$b-$a"; // order-independent (90x200 == 200x90)
    }
    return null;
}

// Words that appear in nearly every row/title and carry no product-model
// identity, so they must never be used as the matching key.
const SUPPLIER_MATCH_STOPWORDS = ['MATTRESS', 'TM', 'FDM', 'SILENCE', 'МАТРАЦ', 'МАТРАС'];

function extractSignificantWords($text) {
    preg_match_all('/[A-Za-zА-Яа-яІіЇїЄєҐґ]{3,}/u', $text ?? '', $m);
    $out = [];
    foreach ($m[0] as $w) {
        $up = mb_strtoupper($w);
        if (!in_array($up, SUPPLIER_MATCH_STOPWORDS)) $out[] = $up;
    }
    return $out;
}

// Downloads and parses the supplier's stock CSV (a Google Sheets "publish
// to web as CSV" link -- see the setup instructions). Group/subtotal rows
// (e.g. "FDM ТМ", "ИТОГО:") have no WxH size in them and are skipped
// automatically. Returns [(model, sizeKey) => freeStockQty, ...], or an
// empty array if the URL isn't configured or the fetch fails (callers
// treat that the same as "no match found" for every offer).
function loadSupplierStock($url) {
    $map = [];
    if (!$url) return $map;
    $csv = @file_get_contents($url);
    if ($csv === false) return $map;
    $lines = preg_split('/\r\n|\r|\n/', $csv);
    foreach ($lines as $line) {
        if (trim($line) === '') continue;
        $cols = str_getcsv($line, "\t"); // published sheet is tab-separated (TSV)
        $name = $cols[0] ?? '';
        $sizeKey = extractSizeKey($name);
        if ($sizeKey === null) continue; // group/subtotal/total row -- skip
        $words = extractSignificantWords($name);
        if (empty($words)) continue;
        $model = $words[0]; // supplier's own naming reliably puts the model word first
        $freeStock = isset($cols[3]) && is_numeric(trim($cols[3])) ? (int)$cols[3] : 0;
        $map["$model|$sizeKey"] = max(0, $freeStock);
    }
    return $map;
}

// Looks up a catalog offer's title in the supplier stock map. Tries every
// significant word in the title (not just the first) against the map,
// since our catalog's word order differs from the supplier's ("Матрац FDM
// Fortuna 90х200" vs "FORTUNA FDM MATTRESS 90*200cm"). Returns the real
// free-stock quantity if found, or null if this product has no
// corresponding row in the supplier's file.
function lookupSupplierStock($title, $supplierStock) {
    $sizeKey = extractSizeKey($title);
    if ($sizeKey === null) return null;
    foreach (extractSignificantWords($title) as $w) {
        $key = "$w|$sizeKey";
        if (isset($supplierStock[$key])) return $supplierStock[$key];
    }
    return null;
}

$categoryHasChildren = [];

// ==========================================
// type=catalog -- товарний XML-фід (Market > offers > offer)
// ==========================================
if ($type === 'catalog') {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    // Stream the output with XMLWriter instead of building one giant
    // SimpleXMLElement tree in memory -- for a large catalog, holding the
    // full source parse AND a full duplicate output tree at once is what
    // was exceeding the instance's memory limit. XMLWriter writes each
    // offer straight to output and frees it, keeping peak memory flat
    // regardless of catalog size.
    $writer = new XMLWriter();
    $writer->openURI('php://output');
    $writer->setIndent(true);
    $writer->startDocument('1.0', 'UTF-8');
    $writer->startElement('Market');
    $writer->startElement('offers');

    foreach (iterateOffers($tmpFeedFile) as $offer) {
            $offerId = (string)$offer['id'];
            $categoryIdSrc = isset($offer->categoryId) ? (string)$offer->categoryId : '';
            if (in_array($categoryIdSrc, ['1059', '1064', '1062'], true)) continue; // beds, pillows, and mattress protectors removed from the feed entirely, per agreement with Мономаркет
            $vendorForExclusionCheck = isset($offer->vendor) ? (string)$offer->vendor : '';
            if (mb_stripos($vendorForExclusionCheck, 'utech') !== false || mb_stripos($vendorForExclusionCheck, 'ютек') !== false) continue; // UTech (наматрацники/подушки) removed from the feed entirely
            if (isBlockedSku($offer) && BLOCKED_SKU_MODE === 'remove') continue; // точкове блокування за артикулом
            $vendorCode = isset($offer->vendorCode) ? (string)$offer->vendorCode : '';
            $vendorRaw = isset($offer->vendor) ? (string)$offer->vendor : '';
            $titleRaw = isset($offer->name) ? (string)$offer->name : '';
            if (isBlockedTitle($titleRaw)) continue; // товар видалено з фіда за назвою моделі
            // "Розмір під замовлення" / "ціна за м2" товари прибрані з
            // КАТАЛОГУ повністю (2026-10-29, за звітом Мономаркету про
            // якість картки) -- у них немає фіксованого розміру/ціни, тож
            // обов'язкові характеристики розміру (Розмір матрацу, Спальний
            // розмір, Ширина/Довжина матрацу) для них неможливо заповнити.
            // У прайс-листі (type=prices) вони лишаються, як і раніше, --
            // просто недоступними до замовлення.
            if (isCustomSizeOrderTitle($titleRaw)) continue;
            $title = preg_replace('/\bМатрас\b/u', 'Матрац', $titleRaw);
            // Якщо Horoshop не вказав бренд (<vendor> порожній) -- 93
            // товари в звіті Мономаркету про якість мали зовсім відсутнє
            // поле "бренд" через це -- підставляємо бренд, розпізнаний за
            // назвою товару, замість порожнього рядка.
            $brand = $vendorRaw !== '' ? $vendorRaw : inferBrandFromTitle($title);
            $descriptionHtml = isset($offer->description) ? (string)$offer->description : '';

            $specs = extractSpecs($descriptionHtml);
            $cleanedDesc = cleanDescription($descriptionHtml, $GLOBALS['FORBIDDEN_KEYWORDS']);

            $leaf = suggestCategory($title, strip_tags($descriptionHtml), $categoryIdSrc);
            $categoryText = $leaf !== '' ? $leaf : ($categoryNames[$categoryIdSrc] ?? '');

            // Use the real barcode from the source feed if Horoshop ever
            // starts providing one; only self-generate when it's missing.
            $sourceBarcode = isset($offer->barcode) ? trim((string)$offer->barcode) : '';
            $barcode = $sourceBarcode !== '' ? $sourceBarcode : generateBarcode($offerId);
            $dims = estimateDimensions($title);
            $realMattressSize = null; // for the "Розмір" spec (actual WxL, not rolled package)
            $realWidthCm = null;
            $realLengthCm = null;
            // Weight/dimensions are only reliable for mattresses (category
            // 1061) -- the rolled-width override and volumetric formula
            // below assume a mattress. Everything else (pillows, blankets,
            // beds...) gets 0, not a wrong guess.
            if ($categoryIdSrc !== '1061') {
                $dims = null;
            } elseif ($dims) {
                $realMattressSize = $dims['width'] . 'x' . $dims['length']; // real size, before override
                $realWidthCm = $dims['width'];
                $realLengthCm = $dims['length'];
                // All mattresses ship rolled/compressed -- the real package
                // width is a fixed roll diameter, not the flat mattress
                // width from the title. Length and height stay as estimated.
                $dims['width'] = 30;
            }

            $availAttr = isset($offer['available']) ? strtolower((string)$offer['available']) : 'false';
            $isAvailable = in_array($availAttr, ['true', '1', 'yes']);

            // 2026-12-18: матраци показуємо в каталозі доступними по всій
            // розмірній сітці (як і в type=prices), окрім "турецьких"
            // брендів -- для них лишаємо сирий прапорець Horoshop вище
            // як є. Застосовується лише до категорії "матраци" -- інші
            // категорії (подушки/ковдри/топери тощо) це не чіпає.
            if ($categoryIdSrc === '1061' && !isTurkishRealStockBrand($brand)) {
                $isAvailable = true;
            }

            // 2026-11-07: BRN-enabled-model override, mirrored here from
            // type=prices. Without this, the CATALOG's own <availability>
            // tag kept reflecting Horoshop's raw flag (almost always
            // "false" for BRN, which is the whole reason this brand was
            // hidden in the first place) even for the 5 models Віталик
            // explicitly re-enabled -- so type=prices said available=true
            // while type=catalog still said "Немає в наявності" for the
            // very same offer. Мономаркет apparently won't show a product
            // as purchasable when the catalog feed itself marks it
            // unavailable, no matter what the price feed says, which is
            // why "Exuberant 160x200" showed up in the catalog (title
            // matched) but never actually displayed as available. Custom-
            // size offers can't reach this line at all (skipped earlier),
            // so this can't accidentally make a "під замовлення" item
            // show as available.
            if (isBrnEnabledModelSize($brand, $title)) {
                $isAvailable = true;
            }

            // 2026-11-23: той самий виняток, що й для BRN вище, тільки
            // для 15 дозволених модельних ліній Come-for Aero (див.
            // $COME_FOR_ENABLED_MODELS) -- без нього каталог і далі
            // показував би "Немає в наявності" для цих моделей, навіть
            // якщо type=prices каже, що вони доступні.
            if (isComeForEnabledModel($brand, $title)) {
                $isAvailable = true;
            }

            // 2026-12-01: Billerbeck is now a fully hidden brand (see
            // $HIDDEN_BRANDS / isHiddenBrand) -- mirror that into the
            // catalog's own <availability> tag too, the same way BRN and
            // Come-for's enabled-model exceptions are mirrored above,
            // otherwise the catalog would keep showing Horoshop's raw
            // flag while type=prices says unavailable. Guarded so this
            // doesn't undo the BRN/Come-for enabled-model overrides just
            // above, which must win over the general hidden-brand rule.
            if (isHiddenBrand($brand) && !isBrnEnabledModelSize($brand, $title) && !isComeForEnabledModel($brand, $title)) {
                $isAvailable = false;
            }

            if ($realMattressSize !== null) {
                $specs['Розмір'] = $realMattressSize;
                // 2026-10-29: Мономаркет's quality report asked specifically
                // for these four named characteristics (its own wording,
                // taken verbatim from the report) on top of the generic
                // "Розмір" tag above -- "Розмір" alone wasn't being matched
                // to any of Мономаркет's required fields, so every
                // fixed-size mattress was still showing up as missing
                // mattras_size/sleeping_size/range_mattras_width/
                // range_mattras_length even though we already know the
                // size from the title. Custom-size offers never reach this
                // branch (they're skipped above), so these are only ever
                // filled with a real, known size -- never guessed.
                $specs['Розмір матрацу'] = $realMattressSize;
                $specs['Спальний розмір'] = $realMattressSize;
                $specs['Ширина матрацу'] = (string)$realWidthCm;
                $specs['Довжина матрацу'] = (string)$realLengthCm;
            }

            $writer->startElement('offer');
            $writer->writeElement('code', $offerId);
            $writer->writeElement('id', $offerId);
            if ($categoryIdSrc !== '') $writer->writeElement('category_id', $categoryIdSrc);
            $writer->writeElement('vendor_code', $vendorCode);

            $writer->startElement('title');
            $writer->writeCdata($title);
            $writer->endElement();

            $writer->writeElement('category', $categoryText);
            $writer->writeElement('brand', $brand);
            $writer->writeElement('barcode', $barcode);
            $writer->writeElement('availability', $isAvailable ? 'Є в наявності' : 'Немає в наявності');

            $writer->writeElement('weight', (string)($dims ? round(($dims['length'] * $dims['width'] * $dims['height']) / 4000, 1) : 0));
            $writer->writeElement('height', (string)($dims['height'] ?? 0));
            $writer->writeElement('width', (string)($dims['width'] ?? 0));
            $writer->writeElement('length', (string)($dims['length'] ?? 0));

            if (isset($offer->picture)) {
                $writer->startElement('image_link');
                foreach ($offer->picture as $pic) {
                    $writer->writeElement('picture', (string)$pic);
                }
                $writer->endElement(); // image_link
            }

            // 2026-10-29: <param> used to be nested inside a <tags>
            // wrapper here. That's not part of the standard YML format
            // (the format this whole feed otherwise follows) -- a normal
            // YML/Prom/Rozetka-style feed writes <param name="...">value
            // </param> directly under <offer>, with no wrapping element.
            // Мономаркет's product-quality report showed EVERY tracked
            // characteristic (load_distribution, mattras_size,
            // sleeping_size, range_mattras_width, range_mattras_length,
            // type_stiffness...) as missing on the vast majority of
            // products, across every brand and category -- not just the
            // ones with a genuinely missing value in the source data.
            // That pattern matches "Мономаркет's importer isn't looking
            // inside <tags> at all" better than "every single description
            // happens to lack this field," so <param> is now written as a
            // direct child of <offer>, matching the standard.
            foreach ($specs as $label => $value) {
                $writer->startElement('param');
                $writer->writeAttribute('name', $label);
                $writer->text($value);
                $writer->endElement(); // param
            }

            $writer->startElement('description');
            $writer->writeCdata($cleanedDesc);
            $writer->endElement(); // description

            $writer->endElement(); // offer

            // Free per-offer variables and flush this offer to output now
            // rather than accumulating everything in memory.
            unset($specs, $cleanedDesc, $dims, $descriptionHtml, $titleRaw, $title);
            $writer->flush();
        }

    $writer->endElement(); // offers
    $writer->endElement(); // Market
    $writer->endDocument();
    $writer->flush();
    exit;
}

// ==========================================
// type=prices -- JSON прайс-лист
// ==========================================
if ($type === 'prices') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $supplierStock = loadSupplierStock(SUPPLIER_STOCK_CSV_URL);

    $data = [];
    foreach (iterateOffers($tmpFeedFile) as $offer) {
            $offerId = (string)$offer['id'];
            $categoryIdSrc = isset($offer->categoryId) ? (string)$offer->categoryId : '';
            if (in_array($categoryIdSrc, ['1059', '1064', '1062'], true)) continue; // beds, pillows, and mattress protectors removed from the feed entirely, per agreement with Мономаркет
            $vendorForExclusionCheck = isset($offer->vendor) ? (string)$offer->vendor : '';
            if (mb_stripos($vendorForExclusionCheck, 'utech') !== false || mb_stripos($vendorForExclusionCheck, 'ютек') !== false) continue; // UTech (наматрацники/подушки) removed from the feed entirely
            if (isBlockedSku($offer) && BLOCKED_SKU_MODE === 'remove') continue; // точкове блокування за артикулом
            $availAttr = isset($offer['available']) ? strtolower((string)$offer['available']) : 'false';
            $horoshopAvailable = in_array($availAttr, ['true', '1', 'yes']);
            // If Horoshop says "not in stock", we no longer hide the
            // product as unavailable -- we still show it as available,
            // just with a longer dispatch time (12 days instead of 3).
            $isAvailable = true;

            // "Розмір під замовлення" (custom/made-to-order size) variants
            // exist for every mattress but aren't real purchasable stock --
            // force these to unavailable regardless of category or what
            // the source feed (or the supplier stock match below) says.
            $titleForCustomSizeCheck = isset($offer->name) ? (string)$offer->name : '';
            if (isBlockedTitle($titleForCustomSizeCheck)) continue; // товар видалено з фіда за назвою моделі
            // (2026-10-29: this check now lives in isCustomSizeOrderTitle(),
            // shared with type=catalog, instead of being duplicated here.)
            $isCustomSizeOrder = isCustomSizeOrderTitle($titleForCustomSizeCheck);
            if ($isCustomSizeOrder) {
                $isAvailable = false;
            }

            // Mattresses (category 1061): override with the supplier's
            // real stock quantity when we can match this offer's title to
            // a row in their stock sheet. If no match is found, the
            // product shows as unavailable rather than guessing.
            $realStock = null;
            $mattressMatched = false;
            if ($categoryIdSrc === '1061' && !$isCustomSizeOrder) {
                $titleForMatch = isset($offer->name) ? (string)$offer->name : '';
                $realStock = lookupSupplierStock($titleForMatch, $supplierStock);
                $mattressMatched = $realStock !== null;
                $isAvailable = true; // always show mattresses as available (except custom-size, handled above); days_to_dispatch below reflects the real supplier signal
            }

            // 2026-10-29: fall back to a title-based brand guess when
            // Horoshop's <vendor> is empty -- same fix as type=catalog.
            // Without this, any of these brand-specific rules below
            // (Billerbeck/Eurosleep/EMM/DORMISAN/hidden-brands) would
            // silently never match for a product whose vendor field came
            // through blank, even if it's genuinely one of these brands.
            $vendorForCheckRaw = isset($offer->vendor) ? (string)$offer->vendor : '';
            $brandForCheck = $vendorForCheckRaw !== '' ? $vendorForCheckRaw : inferBrandFromTitle($titleForCustomSizeCheck);

            // 2026-12-18: "турецькі" бренди матраців (Artisan, BRN, SILENCE,
            // FDM -- перелік від Віталика) -- на відміну від решти
            // матраців (які вище завжди показуються available=true),
            // для цих брендів наявність має відображати РЕАЛЬНИЙ стан:
            // підтверджений залишок постачальника, якщо модель знайдена
            // в таблиці постачальника, інакше сирий прапорець Horoshop.
            // Це узгоджує type=prices із type=catalog (де те саме
            // правило застосовується через isTurkishRealStockBrand()) --
            // без цього прайс-лист і далі "брехав" би, що такі товари
            // доступні, навіть коли каталог вже каже протилежне.
            if ($categoryIdSrc === '1061' && !$isCustomSizeOrder && isTurkishRealStockBrand($brandForCheck)) {
                $isAvailable = $mattressMatched ? ($realStock > 0) : $horoshopAvailable;
            }

            // 2026-12-01: Billerbeck used to strictly follow Horoshop's own
            // availability flag here (in stock -> available, out of stock
            // -> unavailable). Changed at Vitalik's request after an order
            // came through for a Billerbeck blanket -- Billerbeck is now
            // added to $HIDDEN_BRANDS above instead, so it's always
            // "Немає в наявності" regardless of Horoshop's flag (handled
            // by the isHiddenBrand() check further down). No per-brand
            // override needed here anymore.

            $price = isset($offer->price) ? (int)$offer->price : null;
            $oldPrice = isset($offer->oldprice) ? (int)$offer->oldprice : null;

            $warrantyMonthsVal = 0;
            foreach ($offer->param as $param) {
                if ((string)$param['name'] === 'Гарантия') {
                    $warrantyMonthsVal = warrantyMonths((string)$param);
                }
            }

            // Use the installment count from the source feed if Horoshop
            // ever starts providing one (checked under a few plausible
            // tag names); default to 6 payments when it's missing.
            // Changed to 7 for ALL brands on 2026-09-24, then reverted
            // back to 6 for ALL brands on 2026-09-28.
            $maxPayInParts = 6;
            foreach (['max_pay_in_parts', 'installment', 'parts', 'rassrochka'] as $tagName) {
                if (isset($offer->{$tagName}) && trim((string)$offer->{$tagName}) !== '') {
                    $maxPayInParts = (int)$offer->{$tagName};
                    break;
                }
            }

            // Dispatch time:
            // - custom/made-to-order size -> always 30 (unchanged)
            // - matched mattress -> 3 if the supplier confirms stock, else 12
            // - everything else -> 3 if Horoshop's own flag says in stock, else 12
            if ($isCustomSizeOrder) {
                $daysToDispatch = 30;
            } elseif ($mattressMatched) {
                $daysToDispatch = $realStock > 0 ? 3 : 12;
            } else {
                $daysToDispatch = $horoshopAvailable ? 3 : 12;
            }

            // Brand exception: Eurosleep always ships in 10 days, regardless
            // of stock/availability signals -- yields only to the
            // custom-size rule above (and to the topper exception below,
            // which still sets toppers of this brand to 15 days).
            // (Changed from 6 -> 5 on 2026-09-24, then 5 -> 10 on 2026-11-10.)
            // 2026-11-13: also check the raw title directly (not only
            // $brandForCheck/vendor) for "simplex"/"сімплекс"/"симплекс" --
            // this is the Eurosleep topper model line that was slipping
            // through, in case its Horoshop <vendor> field is non-empty
            // but doesn't literally say "Eurosleep" (so the vendor-first
            // fallback chain above never even looks at the keyword list).
            $isEuroslip = mb_stripos($brandForCheck, 'eurosleep') !== false
                || mb_stripos($brandForCheck, 'euroslip') !== false
                || mb_stripos($brandForCheck, 'euro slip') !== false
                || mb_stripos($brandForCheck, 'єврослип') !== false
                || mb_stripos($brandForCheck, 'еврослип') !== false
                || mb_stripos($titleForCustomSizeCheck, 'simplex') !== false
                || mb_stripos($titleForCustomSizeCheck, 'сімплекс') !== false
                || mb_stripos($titleForCustomSizeCheck, 'симплекс') !== false;
            if ($isEuroslip && !$isCustomSizeOrder) {
                $daysToDispatch = 10;
            }

            // Manufacturer exception: EMM (covers all their mattress
            // brands, e.g. "EMM Melange") ships in 5 days when Horoshop's
            // own flag says the item is in stock, otherwise 11 days. Still
            // yields to the custom-size rule above. (Changed from a flat
            // 12 on 2026-09-24.)
            $isEmm = mb_stripos($brandForCheck, 'emm') !== false;
            if ($isEmm && !$isCustomSizeOrder) {
                $daysToDispatch = $horoshopAvailable ? 5 : 11;
            }

            // Manufacturer exception: DORMISAN always ships in 14 days
            // (Luna model is removed from the feed entirely above, via
            // $BLOCKED_SKUS). Still yields to the custom-size rule above.
            // DORMISAN was removed from $HIDDEN_BRANDS on 2026-09-24, so
            // this brand is now orderable again -- this is the rule that
            // actually takes effect for it now.
            $isDormisan = mb_stripos($brandForCheck, 'dormisan') !== false;
            if ($isDormisan && !$isCustomSizeOrder) {
                $daysToDispatch = 14;
            }

            // Product-type exception (2026-11-01, за проханням Віталика):
            // ТОПЕРИ (топери/topper) брендів VitalSon і Eurosleep завжди
            // відправляються за 15 днів -- це про сам тип товару
            // (топер), а не про бренд цілком, тож матраци цих же брендів
            // далі йдуть за своїми звичайними правилами (Eurosleep -- 5
            // днів вище; VitalSon -- без окремого правила, звичайний
            // прапорець Horoshop). Застосовується лише після перевірки
            // custom-size -- топер "під замовлення" лишається 30 днів.
            $isVitalson = mb_stripos($brandForCheck, 'vitalson') !== false
                || mb_stripos($brandForCheck, 'віталсон') !== false
                || mb_stripos($brandForCheck, 'виталсон') !== false;
            $isTopper = preg_match('/топ[ое]р|topper/ui', $titleForCustomSizeCheck) === 1;
            if (($isVitalson || $isEuroslip) && $isTopper && !$isCustomSizeOrder) {
                $daysToDispatch = 15;
            }

            // BRN: окремі дозволені модель+розмір (список у
            // $BRN_ENABLED_MODELS вище) показуємо доступними до
            // замовлення з кількістю "10 шт." і терміном відправки 4
            // дні (за проханням Віталика, 2026-11-06). Решта BRN
            // лишається прихованою (isHiddenBrand нижче).
            $isBrnEnabledException = isBrnEnabledModelSize($brandForCheck, $titleForCustomSizeCheck);
            if ($isBrnEnabledException) {
                $isAvailable = true;
                $realStock = 10;
                $daysToDispatch = 4;
            }

            // Come-for Aero: 15 дозволених модельних ліній (список у
            // $COME_FOR_ENABLED_MODELS вище) показуємо доступними до
            // замовлення з кількістю "10 шт." і терміном відправки 14
            // днів, УСІ розміри (за проханням Віталика, 2026-11-23).
            // Решта Come-for Aero лишається прихованою (isHiddenBrand
            // нижче).
            $isComeForEnabledException = isComeForEnabledModel($brandForCheck, $titleForCustomSizeCheck);
            if ($isComeForEnabledException) {
                $isAvailable = true;
                $realStock = 10;
                $daysToDispatch = 14;
            }

            // Hidden brands (BRN, BRN Family, Come-for Aero, Magniflex,
            // JBM): stay in the feed, but never orderable. This overrides
            // the "mattresses always available" rule above, and yields
            // only to nothing -- it's the final word on availability for
            // these brands, applied even for a matched/custom-size row.
            // (Except the BRN and Come-for enabled-model exceptions
            // above, which are meant to win over this.)
            if (isHiddenBrand($brandForCheck) && !$isBrnEnabledException && !$isComeForEnabledException) {
                $isAvailable = false;
            }

            if (isBlockedSku($offer)) { $isAvailable = false; $realStock = 0; } // точкове блокування, режим unavailable

            // Остання перевірка, яка переважає все вище: якщо з Horoshop
            // прийшла порожня/нульова ціна (товар ще не оцінений, помилка
            // вивантаження і т.п.), ніколи не показуємо такий товар як
            // доступний до купівлі. Один товар з price=0 та availability=true
            // може бути причиною того, що Мономаркет відхиляє ВЕСЬ
            // прайс-лист цілком ("Помилка при парсингу прайс-листа").
            //
            // 2026-11-15: виявилось, що просто ставити availability=false
            // БУЛО НЕДОСТАТНЬО -- поле "price" у виводі лишалося рівним 0,
            // і це само по собі знову ламало парсинг всього прайс-листа
            // на боці Мономаркету (знайдено 7 товарів з price=0 у фіді:
            // 16342, 16343, 28377, 39366, 39367, 39368, 39369). Тож тепер
            // такі товари повністю пропускаємо з фіду type=prices --
            // валідної ціни немає, тож коректного рядка для них немає.
            if ($price === null || $price <= 0) {
                continue;
            }

            $data[] = [
                'code' => $offerId,
                'price' => $price,
                'old_price' => $oldPrice,
                'availability' => $isAvailable,
                'warranty_type' => $warrantyMonthsVal > 0 ? 'manufacturer' : 'no',
                'warranty_period' => $warrantyMonthsVal,
                'max_pay_in_parts' => $maxPayInParts,
                'days_to_dispatch' => $daysToDispatch,
                'stock' => ($realStock !== null && $realStock > 0) ? $realStock : ($isAvailable ? 10 : 0), // positive supplier qty when confirmed; otherwise placeholder while still shown as available
                'warehouses' => [
                    [
                        'id' => 'Main',
                        'stock' => ($realStock !== null && $realStock > 0) ? $realStock : ($isAvailable ? 10 : 0),
                    ],
                ],
            ];
        }

    $priceList = [
        'total' => count($data),
        'updatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        'data' => $data,
    ];

    echo json_encode($priceList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ==========================================
// type=variants -- CSV list of mattress models with 2+ sizes, for
// Мономаркет's variant-merge request, plus price/availability per size
// for quick reference. Column A: model name (only on the group's first
// row). Column B: code (matches <code> in the catalog/price feeds).
// ==========================================
if ($type === 'variants') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Модель', 'Вендор код', 'Розмір', 'Ціна', 'Наявність (Horoshop)']);

    $groups = []; // model_key => [ [code, size, price, available], ... ], insertion order preserved
    foreach (iterateOffers($tmpFeedFile) as $offer) {
        $categoryIdSrc = isset($offer->categoryId) ? (string)$offer->categoryId : '';
        if ($categoryIdSrc !== '1061') continue; // mattresses only

        $offerId = (string)$offer['id'];
        $title = isset($offer->name) ? (string)$offer->name : '';
        if (isBlockedTitle($title)) continue; // товар видалено з фіда за назвою моделі

        // Strip the size pattern (and its optional "(NNсм)" thickness) to
        // get the model's identity, the same way estimateDimensions finds
        // the size elsewhere in this file.
        $modelKey = preg_replace('/\d{2,3}\s*[xхX×]\s*\d{2,3}(\s*\(\s*\d+\s*см\s*\))?/u', '', $title);
        $modelKey = preg_replace('/\s*см\b/u', '', $modelKey);
        $modelKey = trim(preg_replace('/\s+/u', ' ', $modelKey));

        $sizeMatch = null;
        if (preg_match('/\d{2,3}\s*[xхX×]\s*\d{2,3}/u', $title, $sm)) {
            $sizeMatch = $sm[0];
        }
        $price = isset($offer->price) ? (string)$offer->price : '';
        $availAttr = isset($offer['available']) ? strtolower((string)$offer['available']) : 'false';
        $availText = in_array($availAttr, ['true', '1', 'yes']) ? 'Так' : 'Ні';

        if (!isset($groups[$modelKey])) $groups[$modelKey] = [];
        $groups[$modelKey][] = [$offerId, $sizeMatch, $price, $availText];
    }

    foreach ($groups as $modelKey => $rows) {
        if (count($rows) < 2) continue; // only models with 2+ sizes are worth merging
        $first = true;
        foreach ($rows as [$code, $size, $price, $availText]) {
            fputcsv($out, [$first ? $modelKey : '', $code, $size, $price, $availText]);
            $first = false;
        }
    }

    fclose($out);
    exit;
}


http_response_code(400);
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<error>Invalid type parameter. Use ?type=catalog or ?type=prices</error>";
