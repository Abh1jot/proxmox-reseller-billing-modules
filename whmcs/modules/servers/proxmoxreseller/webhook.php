<?php

declare(strict_types=1);

/**
 * WHMCS Incoming Webhook Receiver for Proxmox Manager Reseller Addon (`vm.ip_assigned`).
 *
 * URL: https://<your-whmcs>/modules/servers/proxmoxreseller/webhook.php
 * Secret: Configure `$pm_reseller_webhook_secret = '...';` in WHMCS `configuration.php`
 *         or set env var `PM_RESELLER_WEBHOOK_SECRET`.
 *
 * Security:
 * - Verifies HMAC-SHA256 signature (`X-PM-Signature`) over `<X-PM-Timestamp>.<rawBody>`.
 * - Rejects timestamps older/newer than 300 seconds (replay protection).
 * - Never logs or expects plaintext root passwords.
 */

use WHMCS\Database\Capsule;

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$whmcsRoot = realpath(__DIR__.'/../../..');
if ($whmcsRoot === false || ! is_file($whmcsRoot.'/init.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'WHMCS init.php not found.']);
    exit;
}

require_once $whmcsRoot.'/init.php';

$secret = trim((string) (getenv('PM_RESELLER_WEBHOOK_SECRET') ?: ($pm_reseller_webhook_secret ?? '')));
if ($secret === '') {
    http_response_code(503);
    echo json_encode(['error' => 'PM_RESELLER_WEBHOOK_SECRET is not configured.']);
    exit;
}

$timestamp = (string) ($_SERVER['HTTP_X_PM_TIMESTAMP'] ?? '');
$signature = strtolower(trim((string) ($_SERVER['HTTP_X_PM_SIGNATURE'] ?? '')));
$rawBody = (string) file_get_contents('php://input');

if ($timestamp === '' || $signature === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid or expired webhook timestamp.']);
    exit;
}

$expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
if (! hash_equals($expected, $signature)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid HMAC webhook signature.']);
    exit;
}

$payload = json_decode($rawBody, true);
if (! is_array($payload)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON payload.']);
    exit;
}

$event = (string) ($payload['event'] ?? '');
if ($event === 'webhook.test') {
    echo json_encode(['ok' => true, 'event' => 'webhook.test', 'message' => 'WHMCS webhook endpoint verified.']);
    exit;
}

if ($event !== 'vm.ip_assigned') {
    echo json_encode(['ok' => true, 'ignored' => true, 'event' => $event]);
    exit;
}

$data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
$ipv4 = trim((string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? ''));
$ipv6 = trim((string) ($data['primary_ipv6'] ?? ''));
$externalId = trim((string) ($data['external_id'] ?? ''));
$vmUuid = trim((string) ($data['vm_uuid'] ?? ''));
$username = trim((string) ($data['login_username'] ?? 'root'));

$ipToSave = $ipv4 !== '' ? $ipv4 : $ipv6;
if ($ipToSave === '' || filter_var($ipToSave, FILTER_VALIDATE_IP) === false) {
    http_response_code(422);
    echo json_encode(['error' => 'Missing or invalid assigned IP address.']);
    exit;
}

$serviceId = 0;
if (preg_match('/^whmcs-(\d+)\z/', $externalId, $m) === 1) {
    $serviceId = (int) $m[1];
}

if ($serviceId < 1 && $vmUuid !== '' && preg_match('/^[a-f0-9-]{36}\z/i', $vmUuid) === 1) {
    $row = Capsule::table('tblcustomfieldsvalues')
        ->join('tblcustomfields', 'tblcustomfields.id', '=', 'tblcustomfieldsvalues.fieldid')
        ->where('tblcustomfields.type', 'product')
        ->where('tblcustomfields.fieldname', 'like', 'vm_uuid%')
        ->where('tblcustomfieldsvalues.value', $vmUuid)
        ->first(['tblcustomfieldsvalues.relid']);
    if ($row && isset($row->relid)) {
        $serviceId = (int) $row->relid;
    }
}

if ($serviceId < 1) {
    http_response_code(404);
    echo json_encode(['error' => 'Matching WHMCS service not found.', 'external_id' => $externalId]);
    exit;
}

$update = [
    'serviceid' => $serviceId,
    'dedicatedip' => $ipToSave,
    'username' => $username !== '' ? $username : 'root',
];
if ($ipv6 !== '' && $ipv4 !== '') {
    $update['assignedips'] = $ipv6;
}

$apiResult = localAPI('UpdateClientProduct', $update);
if (($apiResult['result'] ?? '') !== 'success') {
    http_response_code(500);
    echo json_encode(['error' => (string) ($apiResult['message'] ?? 'Failed to update WHMCS service IP.')]);
    exit;
}

echo json_encode(['ok' => true, 'service_id' => $serviceId, 'dedicatedip' => $ipToSave]);
