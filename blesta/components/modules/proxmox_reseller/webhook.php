<?php

declare(strict_types=1);

/**
 * Blesta Incoming Webhook Receiver for Proxmox Manager Reseller Addon (`vm.ip_assigned`).
 *
 * URL: https://<your-blesta>/components/modules/proxmox_reseller/webhook.php
 * Secret: Configure env var `PM_RESELLER_WEBHOOK_SECRET` on your Blesta web server.
 *
 * Verifies HMAC-SHA256 signature (`X-PM-Signature`) over `<X-PM-Timestamp>.<rawBody>` (±300s)
 * and persists the assigned IP into `pmr_ip` on the matching Blesta service.
 */

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$secret = trim((string) getenv('PM_RESELLER_WEBHOOK_SECRET'));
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

if (! hash_equals(hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret), $signature)) {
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
    echo json_encode(['ok' => true, 'event' => 'webhook.test', 'message' => 'Blesta webhook endpoint verified.']);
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
$ip = $ipv4 !== '' ? $ipv4 : $ipv6;

if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
    http_response_code(422);
    echo json_encode(['error' => 'Missing or invalid IP address.']);
    exit;
}

$blestaRoot = realpath(__DIR__.'/../../..');
if ($blestaRoot === false || ! is_file($blestaRoot.'/lib/init.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'Blesta lib/init.php not found.']);
    exit;
}

require_once $blestaRoot.'/lib/init.php';

Loader::loadComponents(new stdClass, ['Record']);
$record = new Record;

$row = null;
if ($vmUuid !== '' && preg_match('/^[a-f0-9-]{36}\z/i', $vmUuid) === 1) {
    $row = $record->select(['service_id'])->from('service_fields')->where('key', '=', 'pmr_vm_uuid')->where('value', '=', $vmUuid)->fetch();
}
if (! $row && $externalId !== '') {
    $row = $record->select(['service_id'])->from('service_fields')->where('key', '=', 'pmr_external_id')->where('value', '=', $externalId)->fetch();
}

if (! $row || empty($row->service_id)) {
    http_response_code(404);
    echo json_encode(['error' => 'Matching Blesta service not found.', 'external_id' => $externalId]);
    exit;
}

$serviceId = (int) $row->service_id;
$existing = $record->select(['id'])->from('service_fields')->where('service_id', '=', $serviceId)->where('key', '=', 'pmr_ip')->fetch();
if ($existing) {
    $record->where('service_id', '=', $serviceId)->where('key', '=', 'pmr_ip')->update('service_fields', ['value' => $ip, 'encrypted' => 0]);
} else {
    $record->insert('service_fields', ['service_id' => $serviceId, 'key' => 'pmr_ip', 'value' => $ip, 'encrypted' => 0]);
}

echo json_encode(['ok' => true, 'service_id' => $serviceId, 'ip_address' => $ip]);
