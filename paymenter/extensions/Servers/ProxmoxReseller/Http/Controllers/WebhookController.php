<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\ProxmoxReseller\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receives HMAC-SHA256 signed `vm.ip_assigned` webhooks directly in the Paymenter v1
 * Server extension (no separate Bridge extension required).
 *
 * Route: POST /api/extensions/proxmox-reseller/v1/webhooks/ip-assigned
 */
final class WebhookController
{
    public function ipAssigned(Request $request): JsonResponse
    {
        if (! $this->verifySignature($request)) {
            return response()->json(['error' => 'Unauthorized webhook request.'], 401);
        }

        $payload = $request->json()->all();
        $event = (string) ($payload['event'] ?? '');
        if ($event === 'webhook.test') {
            return response()->json(['ok' => true, 'event' => 'webhook.test', 'message' => 'Paymenter server extension webhook verified.']);
        }
        if ($event !== 'vm.ip_assigned') {
            return response()->json(['ok' => true, 'ignored' => true, 'event' => $event]);
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $ipv4 = trim((string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? ''));
        $ipv6 = trim((string) ($data['primary_ipv6'] ?? ''));
        $externalId = trim((string) ($data['external_id'] ?? ''));
        $vmUuid = trim((string) ($data['vm_uuid'] ?? ''));

        $ip = $ipv4 !== '' ? $ipv4 : $ipv6;
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return response()->json(['error' => 'Missing or invalid IP address.'], 422);
        }

        $serviceId = 0;
        if (preg_match('/^pay-(\d+)\z/', $externalId, $m) === 1) {
            $serviceId = (int) $m[1];
        }

        if (! Schema::hasTable('service_properties') && ! Schema::hasTable('properties')) {
            return response()->json(['ok' => true, 'warning' => 'Service properties table not found; verify Paymenter version.', 'ip' => $ip]);
        }

        $updated = false;
        if (Schema::hasTable('properties')) {
            if ($serviceId <= 0 && $vmUuid !== '') {
                $serviceId = (int) (DB::table('properties')
                    ->where('model_type', 'App\\Models\\Service')
                    ->where('key', 'pmr_vm_uuid')
                    ->where('value', $vmUuid)
                    ->value('model_id') ?? 0);
            }
            if ($serviceId > 0) {
                $this->upsertProperty('properties', 'model_id', $serviceId, 'pmr_ip', 'IP Address', $ip, true);
                $this->upsertProperty('properties', 'model_id', $serviceId, 'pmr_ip_allocation_status', 'IP Status', 'assigned', true);
                $this->upsertProperty('properties', 'model_id', $serviceId, 'pmr_ip_allocation_note', 'IP Allocation Note', '', true);
                $updated = true;
            }
        } elseif (Schema::hasTable('service_properties')) {
            if ($serviceId <= 0 && $vmUuid !== '') {
                $serviceId = (int) (DB::table('service_properties')
                    ->where('key', 'pmr_vm_uuid')
                    ->where('value', $vmUuid)
                    ->value('service_id') ?? 0);
            }
            if ($serviceId > 0) {
                $this->upsertProperty('service_properties', 'service_id', $serviceId, 'pmr_ip', 'IP Address', $ip, false);
                $this->upsertProperty('service_properties', 'service_id', $serviceId, 'pmr_ip_allocation_status', 'IP Status', 'assigned', false);
                $this->upsertProperty('service_properties', 'service_id', $serviceId, 'pmr_ip_allocation_note', 'IP Allocation Note', '', false);
                $updated = true;
            }
        }

        if (! $updated) {
            return response()->json(['error' => 'Matching Paymenter service not found.'], 404);
        }

        return response()->json(['ok' => true, 'service_id' => $serviceId, 'ip' => $ip]);
    }

    private function upsertProperty(string $table, string $fkCol, int $serviceId, string $key, string $name, string $value, bool $isPolymorphic): void
    {
        $query = DB::table($table)->where($fkCol, $serviceId)->where('key', $key);
        if ($isPolymorphic) {
            $query->where('model_type', 'App\\Models\\Service');
        }
        $now = now();
        if ($query->exists()) {
            $query->update(['value' => $value, 'updated_at' => $now]);
        } else {
            $row = [
                $fkCol => $serviceId,
                'key' => $key,
                'name' => $name,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($isPolymorphic) {
                $row['model_type'] = 'App\\Models\\Service';
            }
            DB::table($table)->insert($row);
        }
    }

    private function verifySignature(Request $request): bool
    {
        $secret = trim((string) (getenv('PM_RESELLER_WEBHOOK_SECRET') ?: ''));
        if ($secret === '' && Schema::hasTable('extensions') && Schema::hasTable('settings')) {
            try {
                $extId = DB::table('extensions')->where('extension', 'ProxmoxReseller')->where('type', 'server')->value('id');
                if ($extId) {
                    $stored = (string) (DB::table('settings')
                        ->where('settingable_type', 'App\\Models\\Extension')
                        ->where('settingable_id', $extId)
                        ->where('key', 'webhook_secret')
                        ->value('value') ?? '');
                    if ($stored !== '') {
                        try {
                            $secret = trim(decrypt($stored));
                        } catch (\Throwable) {
                            $secret = trim($stored);
                        }
                    }
                }
            } catch (\Throwable) {
                // Fall through cleanly
            }
        }
        if ($secret === '') {
            return false;
        }

        $timestamp = (string) $request->header('X-PM-Timestamp', '');
        $signature = strtolower(trim((string) $request->header('X-PM-Signature', '')));
        if ($timestamp === '' || $signature === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }
}
