<?php
// ==========================================================
// Мономаркет <-> KeyCRM order integration
// ==========================================================
// Implements the four methods Мономаркет's docs describe:
//   POST   /api/v1/market/orders            -- Create Order
//   GET    /api/v1/market/orders/{id}        -- Get Order
//   POST   /api/v1/market/orders/batch       -- Get Order Batch
//   PUT    /api/v1/market/orders/{id}/cancel -- Cancel Order
//
// Design choice: the {id} we return to Мономаркет on order creation IS
// KeyCRM's own order id. That means Get Order / Cancel Order need no
// separate database to remember the mapping -- we just look the id up
// directly in KeyCRM every time.

// ---------------- CONFIGURATION -- fill these in ----------------
// KEYCRM_SOURCE_ID: the numeric id of the "Мономаркет" source in your
// KeyCRM account (Settings -> Sources). Create it there first, then open
// it and copy the id from the URL, or call GET /source and find it by
// name in the response.
define('KEYCRM_SOURCE_ID', 8); // Мономаркет2

// KEYCRM_NOVAPOST_DELIVERY_SERVICE_ID: the numeric id KeyCRM uses
// internally for "Нова Пошта" as a delivery service (Settings ->
// Delivery services, or GET /order/delivery-service).
define('KEYCRM_NOVAPOST_DELIVERY_SERVICE_ID', 1); // confirmed from real orders: "Новою поштою на Склад"

// KEYCRM_CANCEL_STATUS_ID: which pipeline stage to move an order into
// when Мономаркет asks us to cancel it. Using "Нет в наличии" (id 6) as
// a stand-in since there's no dedicated "Скасовано клієнтом" stage in
// this pipeline yet -- consider adding one in KeyCRM for clarity.
define('KEYCRM_CANCEL_STATUS_ID', 6);

// Status mapping: KeyCRM's numeric status_id (Налаштування -> Воронки,
// pipeline id 1) -> Мономаркет's status enum
// (new/accepted/sent/arrived/completed/canceled).
//
// IMPORTANT: status_id 9's pipeline label says "Дорого" (lost/too
// expensive), but real order data shows orders with this status_id
// actually have a tracking_code AND was_shipped=true -- i.e. it's really
// being used as the "shipped" stage in practice, whatever it's labeled.
// Mapped here based on that observed behavior, not the (apparently
// stale/mislabeled) title. Consider renaming that pipeline stage in
// KeyCRM to avoid future confusion.
const KEYCRM_TO_MONO_STATUS = [
    1 => 'new',        // "Новый"
    2 => 'accepted',   // "Первый контакт"
    3 => 'accepted',   // "Дожать"
    4 => 'completed',  // "Успешный" (final)
    5 => 'canceled',   // "Недозвон" (final)
    6 => 'canceled',   // "Нет в наличии" (final)
    7 => 'canceled',   // "Купил в другом месте" (final)
    8 => 'canceled',   // "Некорректные данные" (final)
    9 => 'sent',       // labeled "Дорого" but observed used as "shipped" (has tracking_code + was_shipped=true)
    28 => 'accepted',  // "Думает"
    29 => 'accepted',  // "Без ответа"
    30 => 'accepted',  // "Звонки"
    // ids 15 and 19 showed up in real order history but are NOT in the
    // current pipeline's status list -- likely orphaned references to
    // statuses that were later deleted/renamed. Best-guess mapping based
    // on the status_on_source text seen alongside them ("Не доставлен").
    15 => 'canceled',
    19 => 'canceled',
];

// Optional shared-secret check: if set, Мономаркет must send this exact
// value in the "X-Api-Key" header on every request to our endpoints. Set
// it as a Render environment variable (MONOMARKET_SHARED_SECRET) and give
// Мономаркет the same value under "Static header" auth (see their docs).
// Leave the env var unset to disable this check entirely.
$expectedSecret = getenv('MONOMARKET_SHARED_SECRET');
if ($expectedSecret) {
    $gotSecret = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if (!hash_equals($expectedSecret, $gotSecret)) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['message' => 'Unauthorized', 'code' => 'UNAUTHORIZED']);
        exit;
    }
}

// ---------------- KeyCRM API helper ----------------
// 2026-11-30: Vitalik reported intermittent "Unauthenticated" errors from
// KeyCRM on order creation -- "sometimes works, sometimes doesn't" with
// no code change in between. That pattern (not a hard, permanent failure)
// points at something transient on the way to/from KeyCRM rather than a
// wrong/missing key outright (a wrong key would fail every single time).
// Two changes to make this survivable and, if it recurs, diagnosable:
//   1. One automatic retry specifically on a 401/"Unauthenticated"
//      response, after a short pause -- cheap insurance against a brief
//      blip (KeyCRM-side hiccup, a slow key-propagation window after the
//      key was last changed, etc.) instead of failing the whole order on
//      the first stumble.
//   2. Log (to Render's own logs, via error_log -- never to the
//      Мономаркет-facing response) which KEYCRM_API_KEY was actually used
//      -- not the key itself, just its length and first/last 4 characters
//      -- plus the raw curl transport error if there was one. If this
//      keeps happening, Render's logs will show whether it's really the
//      same key every time (pointing at KeyCRM itself / a key problem)
//      or a different key length sometimes (pointing at a Render
//      config/env-var problem, e.g. two different deployments or a env
//      var that silently didn't save).
function keycrmRequest($method, $path, $body = null, $isRetry = false) {
    // 2026-12-06: trim() defensively -- a stray leading/trailing space or
    // newline (easy to introduce when pasting into Render's Environment
    // field, or if copied with extra whitespace from KeyCRM's own UI)
    // would silently turn a correct key into one KeyCRM rejects outright
    // with "Unauthenticated.", which looks identical from our side to a
    // genuinely wrong key. This costs nothing even if that's not the
    // actual cause.
    $apiKey = trim((string) getenv('KEYCRM_API_KEY'));
    if ($apiKey === '') {
        error_log('[keycrm] KEYCRM_API_KEY is not set at all for this request');
        return [0, ['message' => 'KEYCRM_API_KEY is not configured on the server', 'code' => 'SERVER_ERROR']];
    }
    $ch = curl_init('https://openapi.keycrm.app/v1' . $path);
    $headers = [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    $raw = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);
    $decoded = json_decode($raw, true);

    $looksUnauthenticated = $httpCode === 401
        || (is_array($decoded) && isset($decoded['message']) && stripos((string)$decoded['message'], 'unauthenticat') !== false);

    if ($looksUnauthenticated) {
        error_log(sprintf(
            '[keycrm] Unauthenticated on %s %s (retry=%s). key_len=%d key_preview=%s...%s curl_err=%s http_code=%d raw=%s',
            $method,
            $path,
            $isRetry ? 'yes' : 'no',
            strlen($apiKey),
            substr($apiKey, 0, 4),
            substr($apiKey, -4),
            $curlErr ?: '-',
            $httpCode,
            substr((string)$raw, 0, 300)
        ));

        // One retry after a short pause -- only once, to avoid doubling
        // every genuinely-broken-key failure into two log lines / two
        // KeyCRM hits for nothing.
        if (!$isRetry) {
            usleep(400000); // 0.4s
            return keycrmRequest($method, $path, $body, true);
        }
    }

    return [$httpCode, $decoded];
}

function sendJson($statusCode, $payload) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// Deduplication: looks through recent orders from our Мономаркет source
// for one already tagged with this exact number (stored in
// manager_comment at creation time). Мономаркет guarantees "at least
// once" delivery of the create-order request, so retries must find and
// reuse the existing KeyCRM order rather than creating a second one.
function findExistingKeycrmOrderByNumber($number) {
    $needle = 'Мономаркет замовлення №' . $number;
    [$code, $result] = keycrmRequest('GET', '/order?filter[source_id]=' . KEYCRM_SOURCE_ID . '&limit=50&sort=-id&include=');
    if ($code !== 200 || !isset($result['data'])) return null;
    foreach ($result['data'] as $order) {
        // startsWith rather than exact match: courier orders get extra
        // " | np_settlement_id=..." appended after the number.
        if (strpos((string)($order['manager_comment'] ?? ''), $needle) === 0) {
            return $order['id'];
        }
    }
    return null;
}

// Validates that every item's Horoshop id resolves to a real product in
// our own catalog (a real vendorCode) before we ever call KeyCRM. Returns
// the first missing item's code, or null if all items are valid.
//
// 2026-12-26: lookupVendorCodeByOfferId() can now return false, meaning
// "we couldn't even check" (Horoshop feed fetch failed/empty) -- distinct
// from null ("checked successfully, this id genuinely isn't in there").
// Only the real null case blocks the order now; a false (our own
// transient fetch problem) must NOT reject a genuine customer order --
// buildKeycrmCreateRequest() below falls back to using the Horoshop id
// as the SKU for every item when this happens.
function findMissingItemCode($monoItems) {
    foreach (($monoItems ?? []) as $item) {
        $code = $item['code'] ?? '';
        if ($code === '') {
            return $code;
        }
        if (lookupVendorCodeByOfferId($code) === null) {
            return $code;
        }
    }
    return null;
}

// ---------------- Status mapping ----------------
function mapKeycrmStatusToMono($keycrmOrder) {
    $statusId = $keycrmOrder['status_id'] ?? null;
    return KEYCRM_TO_MONO_STATUS[$statusId] ?? 'accepted'; // unrecognized status -> safest default
}

// Builds the "Success order get response" shape Мономаркет expects, from
// a KeyCRM order object.
function buildMonoOrderResponse($keycrmOrder) {
    $status = mapKeycrmStatusToMono($keycrmOrder);

    $ttn = $keycrmOrder['shipping']['tracking_code'] ?? null;
    $shipmentType = null;
    $shipment = null;
    if ($ttn) {
        // Real field observed: shipping_preferred_method, e.g. "Новою поштою
        // на Склад" (warehouse) vs "Кур'єром по ..." (courier).
        $preferredMethod = (string)($keycrmOrder['shipping']['shipping_preferred_method'] ?? '');
        $isCourier = stripos($preferredMethod, 'кур') !== false;
        $shipmentType = $isCourier ? 'courier:nova-post' : 'nova-post';
        $shipment = ['ttn' => (string)$ttn];
    }

    // cancelStatus: KeyCRM doesn't have a native concept matching
    // Мономаркет's cancelId/quantity-based partial cancellation model, so
    // this reflects only whether the order's KeyCRM status itself looks
    // like a cancellation -- refine this once you see real KeyCRM
    // cancellation data.
    $cancelStatus = ($status === 'canceled') ? 'canceled' : null;

    return [
        'id' => (string)$keycrmOrder['id'],
        'status' => $status,
        'cancelStatus' => $cancelStatus,
        'shipmentType' => $shipmentType,
        'shipment' => $shipment,
    ];
}

// Builds a KeyCRM CreateNewOrderRequest-shaped body from a Мономаркет
// "Order create request" body.
// Products in KeyCRM are matched by their "Артикул" (SKU) field, which is
// Horoshop's vendorCode -- NOT the numeric offer id we use as "code" in
// the Мономаркет product feed. So before creating a KeyCRM order we look
// up each item's real vendorCode from the same Horoshop source feed our
// price/catalog script reads, keyed by that numeric id.
define('HOROSHOP_FEED_URL_FOR_ORDERS', 'https://101matras.ua/content/export/bf5ada79a4036e96ecc39bc3173ff7a2.xml');

// 2026-12-26: за фактом помилкової відмови в замовленні ("Product with
// code 30007 does not exist" -- хоча товар реально існує й продавався) --
// до цієї правки функція НІЯК не перевіряла, чи взагалі вдалося
// завантажити фід Horoshop (curl_exec без перевірки помилки/HTTP-коду).
// Якщо завантаження зірвалося (мережевий збій, таймаут, Horoshop тимчасово
// недоступний і т.п.) -- $cache лишався порожнім, і КОЖЕН товар у замовленні
// помилково вважався "не існує", хоча насправді ми просто не змогли
// перевірити. Тепер: 1 повторна спроба завантаження при невдачі; якщо й
// вона не вдалась (або фід завантажився, але розпарсився в 0 офферів) --
// повертаємо false (окремий сигнал "не вдалося перевірити", відмінний від
// null -- "перевірили, такого товару дійсно немає"), і findMissingItemCode()
// нижче більше НЕ блокує замовлення в цьому випадку.
function lookupVendorCodeByOfferId($offerId) {
    static $cache = null; // built once per request, reused across all items in one order
    static $fetchFailed = false;
    if ($cache === null) {
        $cache = [];
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $tmp = tempnam(sys_get_temp_dir(), 'hf_');
            $ch = curl_init(HOROSHOP_FEED_URL_FOR_ORDERS);
            $fp = fopen($tmp, 'w');
            curl_setopt($ch, CURLOPT_FILE, $fp);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $ok = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);
            $size = @filesize($tmp);

            if (!$ok || $httpCode >= 400 || $size === false || $size < 1000) {
                error_log(sprintf(
                    '[orders] Horoshop feed fetch failed (attempt %d/2): http=%d curl_err=%s size=%s',
                    $attempt, $httpCode, $curlErr ?: '-', $size === false ? 'n/a' : $size
                ));
                @unlink($tmp);
                if ($attempt < 2) { usleep(500000); continue; }
                $fetchFailed = true;
                break;
            }

            $reader = new XMLReader();
            $reader->open($tmp);
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'offer') {
                    $node = $reader->expand();
                    $dom = new DOMDocument();
                    $imported = $dom->importNode($node, true);
                    $dom->appendChild($imported);
                    $offer = simplexml_import_dom($imported);
                    $id = (string)$offer['id'];
                    $vc = isset($offer->vendorCode) ? (string)$offer->vendorCode : '';
                    if ($id !== '' && $vc !== '') $cache[$id] = $vc;
                    $reader->next();
                }
            }
            $reader->close();
            @unlink($tmp);
            break;
        }

        if (!$fetchFailed && empty($cache)) {
            // Downloaded fine but parsed zero offers -- something's still
            // wrong (empty/malformed feed). Treat the same as a fetch
            // failure rather than silently rejecting every item below.
            error_log('[orders] Horoshop feed downloaded but parsed 0 offers -- treating as fetch failure');
            $fetchFailed = true;
        }
    }

    if ($fetchFailed) {
        return false; // "couldn't check" -- distinct from null ("checked, doesn't exist")
    }
    return $cache[$offerId] ?? null;
}

function buildKeycrmCreateRequest($mono) {
    $first = $mono['client']['name']['first'] ?? '';
    $last = $mono['client']['name']['last'] ?? '';
    $phone = $mono['client']['phone'] ?? '';

    $products = [];
    foreach (($mono['items'] ?? []) as $item) {
        $horoshopId = $item['code'] ?? '';
        $vendorCode = lookupVendorCodeByOfferId($horoshopId);
        $products[] = [
            // Real KeyCRM article when we found it; falls back to the
            // Horoshop id so the order still gets created (as an
            // unmatched line item) rather than silently dropping the
            // product if the lookup fails for some reason.
            // 2026-12-26: $vendorCode can now be `false` (feed fetch
            // failed, see lookupVendorCodeByOfferId), not only `null` --
            // "??" alone doesn't catch false, so check explicitly.
            'sku' => ($vendorCode !== null && $vendorCode !== false) ? $vendorCode : $horoshopId,
            'price' => $item['price'] ?? 0,
            'quantity' => $item['quantity'] ?? 1,
        ];
    }

    $shippingBlock = [];
    $deliveryType = $mono['deliveryType'] ?? '';
    $delivery = $mono['delivery'] ?? [];
    if ($deliveryType === 'nova-post') {
        $shippingBlock = [
            'delivery_service_id' => KEYCRM_NOVAPOST_DELIVERY_SERVICE_ID,
            'shipping_address_city' => $delivery['settlementName'] ?? '',
            'shipping_receive_point' => $delivery['warehouseNumber'] ?? '',
        ];
    } elseif ($deliveryType === 'courier:nova-post') {
        $addr = trim(($delivery['address'] ?? '') . ' ' . ($delivery['house'] ?? ''));
        // Keep flat AND floor in the stored text (parsed back out later by
        // ship.php when creating the actual Nova Poshta ТТН) -- KeyCRM has
        // no dedicated fields for these, so this is the only place they
        // survive past order creation.
        $secondaryLine = $addr;
        if (isset($delivery['flat'])) $secondaryLine .= ', кв. ' . $delivery['flat'];
        if (isset($delivery['floor'])) $secondaryLine .= ', поверх ' . $delivery['floor'];
        $shippingBlock = [
            'delivery_service_id' => KEYCRM_NOVAPOST_DELIVERY_SERVICE_ID,
            'shipping_address_city' => $delivery['settlement'] ?? '',
            'shipping_address_region' => $delivery['area'] ?? '',
            'shipping_secondary_line' => $secondaryLine,
        ];
        // NOTE: Nova Poshta requires "MarketplacePartnerToken" (confirmed
        // real value from Мономаркет: 1ba2a77906a9-a827-46f4-3555-e60089ac)
        // when creating the actual express waybill (ЕН) for this order --
        // that happens at shipment time via Nova Poshta's InternetDocument.save
        // API method, not at this KeyCRM order-creation step, so it isn't
        // set here. As of now this is still done manually in Nova
        // Poshta's own cabinet; TBD whether their manual UI even exposes
        // a field for this token, or whether ТТН creation needs to move
        // to an automated API call (with this token) to get the special
        // marketplace apartment-delivery terms to apply. For large items
        // (>30kg or bulky, warehouse-only), you must additionally set
        // "DeliveryLargeHouseholdAppliances" = the floor number, and use
        // NP's string-based creation method (not the standard one, since
        // it requires a filled "streetId" which marketplace orders won't
        // have). For standard items, set "NumberOfFloorsLifting" = floor.
        // Always set "RecipientFlat" = the delivery.flat value.
    }
    // in-store-pickup: intentionally left minimal; add your pickup point
    // mapping here if/when you support self-pickup orders.

    // Nova Poshta settlementId (needed later by ship.php to actually create
    // the courier ТТН) -- KeyCRM has no field for this, so it's tucked into
    // manager_comment alongside the order number.
    $npSettlementIdNote = '';
    if ($deliveryType === 'courier:nova-post' && !empty($delivery['settlementId'])) {
        $npSettlementIdNote = ' | np_settlement_id=' . $delivery['settlementId'];
    }

    return [
        'source_id' => KEYCRM_SOURCE_ID,
        'buyer' => [
            'full_name' => trim($first . ' ' . $last),
            'phone' => $phone,
        ],
        'shipping' => $shippingBlock,
        'products' => $products,
        'manager_comment' => 'Мономаркет замовлення №' . ($mono['number'] ?? '') . $npSettlementIdNote,
    ];
}

// ---------------- Routing ----------------
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);


// Match: /api/v1/market/orders/{id}/cancel
if ($method === 'PUT' && preg_match('#/api/v1/market/orders/([^/]+)/cancel$#', $uri, $m)) {
    $orderId = $m[1];
    $cancelBody = readJsonBody();

    [$httpCode, $existing] = keycrmRequest('GET', "/order/{$orderId}");
    if ($httpCode === 404 || !$existing) {
        sendJson(404, ['message' => 'Order does not exist', 'code' => 'NOT_FOUND']);
    }

    // We accept the cancellation immediately (cancelStatus "canceled",
    // not "canceling"), so this must actually move the KeyCRM order to a
    // status that KEYCRM_TO_MONO_STATUS maps to 'canceled' -- otherwise a
    // later GetOrder call would show cancelStatus=null again, since that
    // field is derived from the order's current status_id.
    keycrmRequest('PUT', "/order/{$orderId}", [
        'status_id' => KEYCRM_CANCEL_STATUS_ID,
        'manager_comment' => trim(($existing['manager_comment'] ?? '') . "\nСкасування від Мономаркету: cancelId=" . ($cancelBody['cancelId'] ?? '')),
    ]);

    [, $updated] = keycrmRequest('GET', "/order/{$orderId}");
    $response = buildMonoOrderResponse($updated ?: $existing);
    $response['cancelStatus'] = 'canceled'; // guaranteed non-null on a successful cancel response
    sendJson(200, $response);
}

// Match: /api/v1/market/orders/batch
if ($method === 'POST' && preg_match('#/api/v1/market/orders/batch$#', $uri)) {
    $body = readJsonBody();
    $ids = $body['orders'] ?? [];
    $orders = [];
    $errors = [];
    foreach ($ids as $id) {
        [$httpCode, $order] = keycrmRequest('GET', "/order/{$id}");
        if ($httpCode === 200 && $order) {
            $orders[] = buildMonoOrderResponse($order);
        } else {
            $errors[] = ['id' => (string)$id, 'message' => 'Order does not exist', 'code' => 'NOT_FOUND'];
        }
    }
    sendJson(200, ['orders' => $orders, 'errors' => $errors]);
}

// Match: /api/v1/market/orders/{id}
if ($method === 'GET' && preg_match('#/api/v1/market/orders/([^/]+)$#', $uri, $m)) {
    $orderId = $m[1];
    [$httpCode, $order] = keycrmRequest('GET', "/order/{$orderId}");
    if ($httpCode !== 200 || !$order) {
        sendJson(404, ['message' => 'Order does not exist', 'code' => 'NOT_FOUND']);
    }
    sendJson(200, buildMonoOrderResponse($order));
}

// Match: /api/v1/market/orders (create)
if ($method === 'POST' && preg_match('#/api/v1/market/orders/?$#', $uri)) {
    $mono = readJsonBody();
    if (empty($mono['number'])) {
        sendJson(400, [
            'message' => 'Some validation errors happened',
            'code' => 'VALIDATION_ERROR',
            'errors' => ['number' => 'number is required'],
        ]);
    }

    // Dedup: if we've already created a KeyCRM order for this exact
    // Мономаркет order number, return it again (200) instead of creating
    // a duplicate (201 is only for genuinely new orders).
    $existingId = findExistingKeycrmOrderByNumber($mono['number']);
    if ($existingId !== null) {
        sendJson(200, ['id' => (string)$existingId]);
    }

    // Validate every item exists in our catalog before creating anything.
    $missingCode = findMissingItemCode($mono['items'] ?? []);
    if ($missingCode !== null) {
        sendJson(409, [
            'message' => "Product with code {$missingCode} does not exist",
            'code' => 'ITEM_NOT_FOUND',
        ]);
    }

    $keycrmBody = buildKeycrmCreateRequest($mono);
    [$httpCode, $result] = keycrmRequest('POST', '/order', $keycrmBody);

    if ($httpCode >= 200 && $httpCode < 300 && isset($result['id'])) {
        sendJson(201, ['id' => (string)$result['id']]);
    }

    sendJson(500, [
        'message' => 'Failed to create order in KeyCRM: ' . json_encode($result),
        'code' => 'SERVER_ERROR',
    ]);
}

// Nothing matched
sendJson(404, ['message' => 'Not found', 'code' => 'NOT_FOUND']);
