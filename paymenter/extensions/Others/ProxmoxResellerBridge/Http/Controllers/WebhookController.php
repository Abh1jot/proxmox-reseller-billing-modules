<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Others\ProxmoxResellerBridge\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Receives HMAC-SHA256 signed `vm.ip_assigned` webhooks from Proxmox Manager Reseller Addon
 * and automatically stores the assigned IPv4/IPv6 onto the matching Paymenter service.
 *
 * Route: POST /api/extensions/proxmox-reseller-bridge/v1/webhooks/ip-assigned
 * Secret: `PM_RESELLER_WEBHOOK_SECRET` (or falls back to `PM_BRIDGE_HMAC_SECRET`).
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
            return response()->json(['ok' => true, 'event' => 'webhook.test', 'message' => 'Paymenter webhook endpoint verified.']);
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

        if (! Schema::hasTable('service_properties')) {
            return response()->json(['ok' => true, 'warning' => 'service_properties table not found; verify Paymenter version.', 'ip' => $ip]);
        }

        if ($serviceId < 1 && $vmUuid !== '') {
            $match = DB::table('service_properties')
                ->where('key', 'vm_uuid')
                ->where('value', $vmUuid)
                ->value('service_id');
            if ($match) {
                $serviceId = (int) $match;
            }
        }

        if ($serviceId < 1) {
            return response()->json(['error' => 'Matching Paymenter service not found.', 'external_id' => $externalId], 404);
        }

        foreach (['ip_address' => $ip, 'ipv4' => $ipv4, 'ipv6' => $ipv6, 'ip_allocation_status' => 'assigned'] as $key => $val) {
            if ($val === '' && $key !== 'ip_address') {
                continue;
            }
            DB::table('service_properties')->updateOrInsert(
                ['service_id' => $serviceId, 'key' => $key],
                ['value' => $val, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return response()->json(['ok' => true, 'service_id' => $serviceId, 'ip_address' => $ip]);
    }

    private function verifySignature(Request $request): bool
    {
        $secret = trim((string) (config('proxmox_reseller_bridge.webhook_secret')
            ?: env('PM_RESELLER_WEBHOOK_SECRET')
            ?: config('proxmox_reseller_bridge.hmac_secret')
            ?: env('PM_BRIDGE_HMAC_SECRET', '')));
        if ($secret === '') {
            return false;
        }

        $ts = (string) $request->header('X-PM-Timestamp', '');
        $sig = strtolower(trim((string) $request->header('X-PM-Signature', '')));
        if ($ts === '' || $sig === '' || ! ctype_digit($ts) || abs(time() - (int) $ts) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $ts.'.'.$request->getContent(), $secret);

        return hash_equals($expected, $sig);
    }
}
