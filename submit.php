<?php
/**
 * submit.php — Server-side form proxy
 *
 * Receives JSON POST from the browser forms, validates the input,
 * then forwards it to the correct webhook URL defined in _config.php.
 * Webhook URLs are never sent to the browser.
 */

// ── CORS / headers ───────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');

// Only accept requests from the same origin (same domain on Hostinger).
// Remove or loosen this if you ever move the form to a sub-domain.
$allowed_origin = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
header('Access-Control-Allow-Origin: ' . $allowed_origin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── Load secrets ──────────────────────────────────────────────────────
$config_path = __DIR__ . '/_config.php';
if (!file_exists($config_path)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server configuration missing.']);
    exit;
}
require_once $config_path;

// ── Only accept POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

// ── Parse JSON body ───────────────────────────────────────────────────
$raw   = file_get_contents('php://input');
$input = json_decode($raw, true);

if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid request body.']);
    exit;
}

// ── Honeypot check (bots fill hidden fields, humans don't) ───────────
if (!empty($input['_hp'])) {
    // Silent reject — bot detected
    http_response_code(200);
    echo json_encode(['success' => true]);
    exit;
}

// ── Sanitize helper ───────────────────────────────────────────────────
function clean(string $value, int $maxLen = 500): string {
    return substr(trim(strip_tags($value)), 0, $maxLen);
}

// ── Route by form_type ────────────────────────────────────────────────
$form_type = isset($input['form_type']) ? (string)$input['form_type'] : '';

if ($form_type === 'quick_connect') {

    // Required fields
    $name  = clean($input['name']  ?? '');
    $phone = clean($input['phone'] ?? '');
    if ($name === '' || $phone === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Name and phone are required.']);
        exit;
    }

    $payload = [
        'form_type'    => 'quick_connect',
        'name'         => $name,
        'phone'        => $phone,
        'service'      => clean($input['service']  ?? ''),
        'location'     => clean($input['location'] ?? ''),
        'message'      => clean($input['message']  ?? '', 1000),
        'submitted_at' => date('c'),
        'source'       => 'Namma Life Line Website',
    ];

    $webhook_url = WEBHOOK_QUICK_CONNECT;

} elseif ($form_type === 'quote_request') {

    // Required fields
    $name  = clean($input['name']  ?? '');
    $phone = clean($input['phone'] ?? '');
    $from  = clean($input['from_location'] ?? '');
    if ($name === '' || $phone === '' || $from === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Name, phone and pickup location are required.']);
        exit;
    }

    $payload = [
        'form_type'         => 'quote_request',
        'name'              => $name,
        'phone'             => $phone,
        'email'             => clean($input['email']             ?? ''),
        'service'           => clean($input['service']           ?? ''),
        'from_location'     => $from,
        'to_location'       => clean($input['to_location']       ?? ''),
        'required_date'     => clean($input['required_date']     ?? ''),
        'patient_condition' => clean($input['patient_condition'] ?? ''),
        'details'           => clean($input['details']           ?? '', 2000),
        'submitted_at'      => date('c'),
        'source'            => 'Namma Life Line Website',
    ];

    $webhook_url = WEBHOOK_QUOTE_REQUEST;

} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unknown form type.']);
    exit;
}

// ── Forward to webhook via cURL ───────────────────────────────────────
$headers = ['Content-Type: application/json'];
if (defined('WEBHOOK_SECRET') && WEBHOOK_SECRET !== '') {
    $headers[] = 'X-Webhook-Secret: ' . WEBHOOK_SECRET;
}

$ch = curl_init($webhook_url);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload),
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 3,
    CURLOPT_SSL_VERIFYPEER => true,
]);

$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_err  = curl_error($ch);
curl_close($ch);

if ($curl_err) {
    error_log('[Namma Life Line] cURL error for ' . $form_type . ': ' . $curl_err);
    http_response_code(502);
    echo json_encode(['success' => false, 'error' => 'Could not reach notification service. Please call us directly.']);
    exit;
}

if ($http_code < 200 || $http_code >= 300) {
    error_log('[Namma Life Line] Webhook returned HTTP ' . $http_code . ' for ' . $form_type);
    http_response_code(502);
    echo json_encode(['success' => false, 'error' => 'Notification service error. Please call us directly.']);
    exit;
}

echo json_encode(['success' => true]);
