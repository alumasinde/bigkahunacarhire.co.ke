<?php
declare(strict_types=1);

/**
 * bin/whatsapp-templates.php — Check WhatsApp templates before switching on.
 *
 * Lists the templates in the WhatsApp Business Account, then checks every
 * template name in Admin -> Settings -> Notifications: that it exists, is
 * approved, is in the configured language, and takes the number of values
 * this site sends. Read-only: it never creates or changes anything.
 *
 * Needs WHATSAPP_CLOUD_ACCESS_TOKEN and WHATSAPP_CLOUD_BUSINESS_ACCOUNT_ID.
 *
 * Usage: php bin/whatsapp-templates.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/Services/WhatsAppService.php';

if (WHATSAPP_CLOUD_ACCESS_TOKEN === '' || WHATSAPP_CLOUD_BUSINESS_ACCOUNT_ID === '') {
    fwrite(STDERR, "Set WHATSAPP_CLOUD_ACCESS_TOKEN and WHATSAPP_CLOUD_BUSINESS_ACCOUNT_ID in .env first.\n");
    exit(1);
}

// Setting key => number of values this site fills in ({{1}}, {{2}}, ...).
$expected = [
    'whatsapp_template_booking_received'      => 5,
    'whatsapp_template_booking_confirmed'     => 4,
    'whatsapp_template_payment_received'      => 4,
    'whatsapp_template_pickup_reminder'       => 5,
    'whatsapp_template_payment_due'           => 4,
    'whatsapp_template_return_reminder'       => 5,
    'whatsapp_template_rental_completed'      => 3,
    'whatsapp_template_review_request'        => 3,
    'whatsapp_template_quote_ready'           => 4,
    'whatsapp_template_unfinished_booking'    => 4,
    'whatsapp_template_admin_new_booking'     => 4,
    'whatsapp_template_admin_payment_due'     => 3,
    'whatsapp_template_admin_payment_received' => 4,
    'whatsapp_template_admin_status_changed'  => 4,
];

$templates = [];
$url = 'https://graph.facebook.com/' . rawurlencode(WHATSAPP_CLOUD_API_VERSION) . '/' . rawurlencode(WHATSAPP_CLOUD_BUSINESS_ACCOUNT_ID)
    . '/message_templates?fields=name,language,status,category,components&limit=100';
while ($url !== null) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . WHATSAPP_CLOUD_ACCESS_TOKEN],
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($response === false) {
        fwrite(STDERR, "Could not reach Meta: {$error}\n");
        exit(1);
    }
    $data = json_decode((string) $response, true);
    if ($httpCode !== 200 || !is_array($data)) {
        fwrite(STDERR, "Meta returned HTTP {$httpCode}: " . ($data['error']['message'] ?? $response) . "\n");
        exit(1);
    }
    foreach ($data['data'] ?? [] as $template) {
        $body = '';
        foreach ($template['components'] ?? [] as $component) {
            if (($component['type'] ?? '') === 'BODY') $body = (string) ($component['text'] ?? '');
        }
        preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $body, $m);
        $templates[$template['name']][$template['language']] = [
            'status' => (string) ($template['status'] ?? '?'),
            'category' => (string) ($template['category'] ?? '?'),
            'values' => $m[1] ? max(array_map('intval', $m[1])) : 0,
        ];
    }
    $url = $data['paging']['next'] ?? null;
}

echo "Templates in this WhatsApp Business Account:\n";
foreach ($templates as $name => $languages) {
    foreach ($languages as $language => $t) {
        echo "  {$name}  [{$t['status']}]  lang={$language}  {$t['category']}  values={$t['values']}\n";
    }
}

$language = WhatsAppService::templateLanguage();
$problems = 0;
echo "\nChecking this site's templates (language {$language}):\n";
foreach ($expected as $key => $count) {
    $name = trim((string) setting('notifications', $key, ''));
    $label = str_replace('whatsapp_template_', '', $key);
    if ($name === '') {
        echo "  --    {$label}: no template set (this message is not sent)\n";
        continue;
    }
    $t = $templates[$name][$language] ?? null;
    if ($t === null) {
        $other = isset($templates[$name]) ? ' (it exists in: ' . implode(', ', array_keys($templates[$name])) . ')' : '';
        echo "  FAIL  {$label}: \"{$name}\" not found in language {$language}{$other}\n";
        $problems++;
    } elseif ($t['status'] !== 'APPROVED') {
        echo "  FAIL  {$label}: \"{$name}\" is {$t['status']}, not APPROVED\n";
        $problems++;
    } elseif ($t['values'] !== $count) {
        echo "  FAIL  {$label}: \"{$name}\" takes {$t['values']} values, this site sends {$count}\n";
        $problems++;
    } else {
        echo "  OK    {$label}: \"{$name}\"\n";
    }
}
echo $problems === 0 ? "\nAll configured templates are ready.\n" : "\n{$problems} template problem(s). Fix them in Meta or in Admin -> Settings before enabling WhatsApp.\n";
exit($problems === 0 ? 0 : 1);
