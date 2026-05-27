<?php
/**
 * submit.php — Server-side form proxy
 *
 * Receives JSON POST from the browser forms, validates + sanitises input,
 * then forwards to the configured webhook as URL query parameters (GET).
 * Webhook URLs are never exposed to the browser.
 */

// ── Headers ───────────────────────────────────────────────────────────
header('Content-Type: application/json; charset=utf-8');
$allowed_origin = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
header('Access-Control-Allow-Origin: ' . $allowed_origin);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// ── Load secrets ──────────────────────────────────────────────────────
$configPath = __DIR__ . '/_config.php';
if (!file_exists($configPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server configuration missing.']);
    exit;
}
require_once $configPath;

// ── Only accept POST ──────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

// ── Parse body ────────────────────────────────────────────────────────
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid request body.']);
    exit;
}

// ── Honeypot ──────────────────────────────────────────────────────────
if (!empty($input['_hp'])) {
    echo json_encode(['success' => true]); exit;
}

// ── Sanitize helper ───────────────────────────────────────────────────
function clean(string $v, int $max = 500): string {
    return substr(trim(strip_tags($v)), 0, $max);
}

// ── Build payload & pick webhook ──────────────────────────────────────
$form_type = (string)($input['form_type'] ?? '');

if ($form_type === 'quick_connect') {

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
        'service'      => clean($input['service']   ?? ''),
        'location'     => clean($input['location']  ?? ''),
        'message'      => clean($input['message']   ?? '', 1000),
        'submitted_at' => date('d-m-Y H:i:s'),
        'source'       => 'Namma Life Line Website',
    ];
    $webhook_base = WEBHOOK_QUICK_CONNECT;

} elseif ($form_type === 'quote_request') {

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
        'submitted_at'      => date('d-m-Y H:i:s'),
        'source'            => 'Namma Life Line Website',
    ];
    $webhook_base = WEBHOOK_QUOTE_REQUEST;

} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unknown form type.']);
    exit;
}

// ── Build GET URL with query parameters ───────────────────────────────
// All form fields are appended as ?key=value&key=value to the webhook URL
$webhook_url = $webhook_base . '?' . http_build_query($payload);

// ── Fire the GET request via cURL ─────────────────────────────────────
$headers = ['Accept: application/json'];
if (defined('WEBHOOK_SECRET') && WEBHOOK_SECRET !== '') {
    $headers[] = 'X-Webhook-Secret: ' . WEBHOOK_SECRET;
}

$ch = curl_init($webhook_url);
curl_setopt_array($ch, [
    CURLOPT_HTTPGET        => true,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS      => 5,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_USERAGENT      => 'NammaLifeLine/1.0',
]);

$response  = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_err  = curl_error($ch);
curl_close($ch);

// ── Log errors server-side (visible in PHP dev server terminal) ───────
if ($curl_err || $http_code < 200 || $http_code >= 300) {
    $log = '[Namma Life Line] ' . $form_type . ' webhook failed'
         . ' | HTTP: ' . $http_code
         . ' | cURL: ' . ($curl_err ?: 'none')
         . ' | URL: ' . $webhook_base
         . ' | Response: ' . substr($response, 0, 200);
    error_log($log);
}

// ── Return result ─────────────────────────────────────────────────────
if ($curl_err) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error'   => 'Could not connect to webhook: ' . $curl_err,
    ]);
    exit;
}

if ($http_code < 200 || $http_code >= 300) {
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error'   => 'Webhook returned HTTP ' . $http_code . '. Check your n8n workflow is active.',
    ]);
    exit;
}

echo json_encode(['success' => true]);
