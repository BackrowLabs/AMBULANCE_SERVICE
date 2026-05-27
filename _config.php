<?php
/**
 * _config.php — Server-side secrets
 *
 * ✅  SAFE: This file is blocked from web access via .htaccess.
 * ❌  NEVER put webhook URLs or API keys in index.html or config.js.
 *
 * HOW TO EDIT ON HOSTINGER:
 *   1. Log in → File Manager → public_html → _config.php
 *   2. Change the values below and save.
 */

// ── Webhook URLs ─────────────────────────────────────────────────────
// Paste your actual Make / Zapier / n8n / custom webhook URLs here.

define('WEBHOOK_QUICK_CONNECT', 'https://sagarchakravarthy5.n8n-wsk.com/webhook/nammalifeline');
define('WEBHOOK_QUOTE_REQUEST',  'https://sagarchakravarthy5.n8n-wsk.com/webhook/nammalifelinequote');

// ── Optional shared secret ───────────────────────────────────────────
// If your webhook provider supports a secret header for verification,
// set it here. Leave empty string '' to skip.
define('WEBHOOK_SECRET', '');
