<?php
/**
 * test.php — Server configuration diagnostic
 *
 * Visit https://yourdomain.com/test.php after uploading to Hostinger.
 * It checks every layer of the form-to-webhook pipeline.
 *
 * ⚠️  DELETE this file once everything is working.
 *     It reveals server details and should not stay online permanently.
 */

$checks = [];

// ── 1. PHP version ────────────────────────────────────────────────────
$phpOk = version_compare(PHP_VERSION, '7.4', '>=');
$checks[] = [
    'label' => 'PHP Version',
    'ok'    => $phpOk,
    'value' => PHP_VERSION,
    'fix'   => 'Hostinger → Hosting → PHP Configuration → set to 7.4 or 8.x',
];

// ── 2. _config.php present ────────────────────────────────────────────
$configPath   = __DIR__ . '/_config.php';
$configExists = file_exists($configPath);
$checks[] = [
    'label' => '_config.php found',
    'ok'    => $configExists,
    'value' => $configExists ? 'Found at ' . $configPath : 'NOT found',
    'fix'   => 'Upload _config.php to public_html/ on Hostinger File Manager',
];

// ── 3. Webhook constants defined & not placeholder ────────────────────
$qcOk = false; $qrOk = false;
$qcHost = ''; $qrHost = '';

if ($configExists) {
    require_once $configPath;

    $qcDefined = defined('WEBHOOK_QUICK_CONNECT');
    $qrDefined = defined('WEBHOOK_QUOTE_REQUEST');

    $qcPlaceholder = $qcDefined && (str_contains(WEBHOOK_QUICK_CONNECT, 'your-webhook') || WEBHOOK_QUICK_CONNECT === '');
    $qrPlaceholder = $qrDefined && (str_contains(WEBHOOK_QUOTE_REQUEST,  'your-webhook') || WEBHOOK_QUOTE_REQUEST  === '');

    $qcOk   = $qcDefined && !$qcPlaceholder;
    $qrOk   = $qrDefined && !$qrPlaceholder;
    $qcHost = $qcOk ? parse_url(WEBHOOK_QUICK_CONNECT, PHP_URL_HOST) : '';
    $qrHost = $qrOk ? parse_url(WEBHOOK_QUOTE_REQUEST,  PHP_URL_HOST) : '';

    $checks[] = [
        'label' => 'WEBHOOK_QUICK_CONNECT configured',
        'ok'    => $qcOk,
        'value' => $qcOk ? 'Set → host: ' . $qcHost : ($qcPlaceholder ? 'Still has placeholder URL' : 'Constant not defined'),
        'fix'   => 'Open _config.php → replace https://your-webhook-url.com/quick-connect with your real URL',
    ];

    $checks[] = [
        'label' => 'WEBHOOK_QUOTE_REQUEST configured',
        'ok'    => $qrOk,
        'value' => $qrOk ? 'Set → host: ' . $qrHost : ($qrPlaceholder ? 'Still has placeholder URL' : 'Constant not defined'),
        'fix'   => 'Open _config.php → replace https://your-webhook-url.com/quote-request with your real URL',
    ];
}

// ── 4. cURL extension ─────────────────────────────────────────────────
$curlOk = function_exists('curl_init');
$checks[] = [
    'label' => 'cURL extension enabled',
    'ok'    => $curlOk,
    'value' => $curlOk ? 'Enabled (v' . curl_version()['version'] . ')' : 'Disabled',
    'fix'   => 'Hostinger → Hosting → PHP Configuration → enable curl. Or contact Hostinger support.',
];

// ── 5. .htaccess blocks _config.php ──────────────────────────────────
// We test this by checking if the file is locally readable (it should be)
// and by inspecting .htaccess content (not a live HTTP test, but useful)
$htaccessPath = __DIR__ . '/.htaccess';
$htaccessOk   = false;
if (file_exists($htaccessPath)) {
    $htContent  = file_get_contents($htaccessPath);
    $htaccessOk = str_contains($htContent, '_config.php') && str_contains($htContent, 'Deny from all');
}
$checks[] = [
    'label' => '.htaccess protects _config.php',
    'ok'    => $htaccessOk,
    'value' => $htaccessOk ? 'Deny from all rule found' : '.htaccess missing or rule not present',
    'fix'   => 'Upload .htaccess to public_html/ (make sure it includes the _config.php deny rule)',
];

// ── 6. Live reachability of webhook hosts via cURL ───────────────────
function checkHost(string $host): array {
    $ch = curl_init("https://{$host}");
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_USERAGENT      => 'NammaLifeLine/1.0',
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return ['code' => $code, 'err' => $err];
}

if ($curlOk && $qrOk) {
    $r = checkHost($qrHost);
    $reachOk = ($r['err'] === '' && $r['code'] > 0);
    $checks[] = [
        'label' => "Can reach webhook host ({$qrHost})",
        'ok'    => $reachOk,
        'value' => $reachOk ? "HTTP {$r['code']} — reachable" : "Failed: {$r['err']} (HTTP {$r['code']})",
        'fix'   => 'Hostinger may be blocking outgoing HTTPS. Contact Hostinger support and ask them to whitelist outgoing cURL to ' . $qrHost,
    ];
}

if ($curlOk && $qcOk && $qcHost !== $qrHost) {
    $r = checkHost($qcHost);
    $reachOk = ($r['err'] === '' && $r['code'] > 0);
    $checks[] = [
        'label' => "Can reach webhook host ({$qcHost})",
        'ok'    => $reachOk,
        'value' => $reachOk ? "HTTP {$r['code']} — reachable" : "Failed: {$r['err']} (HTTP {$r['code']})",
        'fix'   => 'Outgoing connection blocked. Contact Hostinger support.',
    ];
}

// ── 7. Dry-run POST to Quote webhook ─────────────────────────────────
$dryRunResult = null;
if ($curlOk && $qrOk) {
    $testPayload = json_encode([
        'form_type'     => 'quote_request',
        'name'          => 'TEST — Namma Life Line Diagnostic',
        'phone'         => '+91-0000000000',
        'email'         => 'test@nammalifeline.com',
        'service'       => 'patient-transport',
        'from_location' => 'Bengaluru',
        'to_location'   => 'Chennai',
        'required_date' => date('Y-m-d'),
        'patient_condition' => 'stable',
        'details'       => 'This is an automated test from test.php — ignore.',
        'submitted_at'  => date('c'),
        'source'        => 'Namma Life Line — test.php diagnostic',
        '_is_test'      => true,
    ]);

    $headers = ['Content-Type: application/json'];
    if (defined('WEBHOOK_SECRET') && WEBHOOK_SECRET !== '') {
        $headers[] = 'X-Webhook-Secret: ' . WEBHOOK_SECRET;
    }

    $ch = curl_init(WEBHOOK_QUOTE_REQUEST);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $testPayload,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $resp     = curl_exec($ch);
    $code     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    $dryOk = ($curlErr === '' && $code >= 200 && $code < 300);
    $dryRunResult = [
        'ok'    => $dryOk,
        'code'  => $code,
        'err'   => $curlErr,
        'resp'  => mb_substr($resp, 0, 200),
    ];

    $checks[] = [
        'label' => 'Live test POST to quote webhook',
        'ok'    => $dryOk,
        'value' => $dryOk
            ? "HTTP {$code} — webhook accepted the request ✅"
            : "HTTP {$code} — " . ($curlErr ?: mb_substr($resp, 0, 120)),
        'fix'   => $curlErr
            ? 'cURL/network error — see "Can reach webhook host" check above'
            : "Webhook returned HTTP {$code}. Check your webhook URL and that it accepts POST with JSON body.",
    ];
}

// ── Render ────────────────────────────────────────────────────────────
$allOk = array_reduce($checks, fn($carry, $c) => $carry && $c['ok'], true);
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Namma Life Line — Config Diagnostic</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; padding: 32px 16px; }
    .wrap { max-width: 680px; margin: 0 auto; }
    h1 { font-size: 1.35rem; font-weight: 800; margin-bottom: 6px; }
    .subtitle { font-size: .88rem; color: #64748b; margin-bottom: 24px; }
    .banner { padding: 16px 20px; border-radius: 10px; font-weight: 700; font-size: 1rem; margin-bottom: 24px; }
    .banner.ok   { background: #dcfce7; color: #15803d; border: 1.5px solid #86efac; }
    .banner.fail { background: #fee2e2; color: #b91c1c; border: 1.5px solid #fca5a5; }
    .check { display: flex; gap: 14px; align-items: flex-start; padding: 14px 16px;
             border-radius: 10px; margin-bottom: 10px; }
    .check.ok   { background: #f0fdf4; border: 1.5px solid #bbf7d0; }
    .check.fail { background: #fef2f2; border: 1.5px solid #fecaca; }
    .icon { font-size: 1.1rem; padding-top: 1px; flex-shrink: 0; }
    .label { font-weight: 700; font-size: .9rem; margin-bottom: 3px; }
    .value { font-size: .82rem; color: #475569; font-family: monospace; }
    .fix   { font-size: .8rem; color: #b91c1c; margin-top: 5px; background: #fff; padding: 6px 10px; border-radius: 6px; border: 1px dashed #fca5a5; }
    .fix::before { content: '🔧 Fix: '; font-weight: 700; }
    .warn { background: #fffbeb; border: 1.5px solid #fde68a; padding: 14px 16px; border-radius: 10px;
            font-size: .83rem; color: #92400e; margin-top: 24px; line-height: 1.6; }
    code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: .85em; }
  </style>
</head>
<body>
<div class="wrap">
  <h1>🩺 Namma Life Line — Configuration Diagnostic</h1>
  <p class="subtitle">Run this page once after deploying to Hostinger. Each check verifies one layer of the form → webhook pipeline.</p>

  <div class="banner <?= $allOk ? 'ok' : 'fail' ?>">
    <?= $allOk
        ? '✅ All checks passed — forms should work correctly.'
        : '❌ One or more checks failed. Fix the items marked below, then refresh.' ?>
  </div>

  <?php foreach ($checks as $c): ?>
  <div class="check <?= $c['ok'] ? 'ok' : 'fail' ?>">
    <div class="icon"><?= $c['ok'] ? '✅' : '❌' ?></div>
    <div style="flex:1">
      <div class="label"><?= htmlspecialchars($c['label']) ?></div>
      <div class="value"><?= htmlspecialchars($c['value']) ?></div>
      <?php if (!$c['ok'] && !empty($c['fix'])): ?>
      <div class="fix"><?= htmlspecialchars($c['fix']) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>

  <div class="warn">
    ⚠️ <strong>Security reminder:</strong> Delete <code>test.php</code> from your Hostinger File Manager once all checks pass.
    This page fires a real test POST to your webhook — check your webhook logs to confirm it arrived.
  </div>
</div>
</body>
</html>
