<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Others\ProxmoxResellerBridge\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * HMAC-SHA256 signed credit balance & atomic debit/refund endpoint for Proxmox Manager.
 *
 * Route prefix: /api/extensions/proxmox-reseller-bridge/v1
 * Headers required:
 *   Authorization: Bearer <bridge_api_key>
 *   X-PM-Timestamp: <unix timestamp, ±300s window>
 *   X-PM-Signature: hmac_sha256(timestamp + "." + raw_body, bridge_hmac_secret)
 */
final class CreditBridgeController
{
    public function balance(Request $request): JsonResponse
    {
        if (! $this->verifyAuth($request)) {
            return response()->json(['error' => 'Unauthorized bridge request.'], 401);
        }

        $clientId = $this->resolveUserId($request->query('user_id') ?? $request->query('client_id'), $request->query('email'));
        if ($clientId < 1) {
            return response()->json(['error' => 'A valid user_id, client_id, or email is required.'], 422);
        }

        $currency = strtoupper(trim((string) $request->query('currency', '')));
        $creditQuery = DB::table('credits')->where('user_id', $clientId);
        if ($currency !== '') {
            $creditQuery->whereRaw('UPPER(currency_code) = ?', [$currency]);
        }
        $credit = $creditQuery->orderByDesc('id')->first();
        $amountCents = $credit ? (int) round(((float) $credit->amount) * 100) : 0;

        return response()->json([
            'user_id' => $clientId,
            'client_id' => $clientId,
            'balance_cents' => max(0, $amountCents),
            'currency' => (string) ($credit->currency_code ?? ($currency !== '' ? $currency : 'USD')),
        ]);
    }

    public function transaction(Request $request): JsonResponse
    {
        if (! $this->verifyAuth($request)) {
            return response()->json(['error' => 'Unauthorized bridge request.'], 401);
        }

        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'min:1'],
            'client_id' => ['nullable', 'integer', 'min:1'],
            'email' => ['nullable', 'email', 'max:191'],
            'type' => ['required', 'in:debit,refund,topup'],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'description' => ['required', 'string', 'max:255'],
            'idempotency_key' => ['required', 'string', 'max:191'],
        ]);

        $clientId = $this->resolveUserId($validated['user_id'] ?? $validated['client_id'] ?? null, $validated['email'] ?? null);
        if ($clientId < 1) {
            return response()->json(['error' => 'A valid user_id, client_id, or email is required.'], 422);
        }
        $currency = strtoupper((string) ($validated['currency'] ?? 'USD'));

        $cacheKey = 'pm_bridge_tx:'.hash('sha256', $validated['idempotency_key']);
        $lock = Cache::lock('pm_bridge_lock:'.hash('sha256', $validated['idempotency_key']), 30);

        if (! $lock->block(15)) {
            return response()->json(['error' => 'Transaction with this idempotency key is already processing.'], 409);
        }

        try {
            if ($cached = Cache::get($cacheKey)) {
                return response()->json($cached);
            }

            return DB::transaction(static function () use ($validated, $clientId, $currency, $cacheKey): JsonResponse {
                $credit = DB::table('credits')
                    ->where('user_id', $clientId)
                    ->whereRaw('UPPER(currency_code) = ?', [$currency])
                    ->lockForUpdate()
                    ->first();
                $beforeCents = $credit ? (int) round(((float) $credit->amount) * 100) : 0;
                $deltaCents = (int) $validated['amount_cents'];

                if ($validated['type'] === 'debit' && $beforeCents < $deltaCents) {
                    return response()->json([
                        'error' => 'insufficient_credit',
                        'available_cents' => max(0, $beforeCents),
                        'required_cents' => $deltaCents,
                        'add_credit_url' => url('/account/credits'),
                    ], 402);
                }

                $afterCents = $validated['type'] === 'debit'
                    ? $beforeCents - $deltaCents
                    : $beforeCents + $deltaCents;

                if ($credit) {
                    DB::table('credits')->where('id', $credit->id)->update([
                        'amount' => number_format($afterCents / 100, 2, '.', ''),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('credits')->insert([
                        'user_id' => $clientId,
                        'currency_code' => $currency,
                        'amount' => number_format($afterCents / 100, 2, '.', ''),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $txId = 'paytx_'.bin2hex(random_bytes(8));
                $payload = [
                    'external_tx_id' => $txId,
                    'balance_before_cents' => $beforeCents,
                    'balance_after_cents' => $afterCents,
                    'currency' => $currency,
                    'description' => $validated['description'],
                ];
                Cache::put($cacheKey, $payload, now()->addDays(7));

                return response()->json($payload);
            });
        } finally {
            $lock->release();
        }
    }

    private function resolveUserId(mixed $id, mixed $email): int
    {
        if (is_numeric($id) && (int) $id > 0) {
            return (int) $id;
        }
        if (is_string($email) && trim($email) !== '') {
            $normalized = strtolower(trim($email));

            return (int) (DB::table('users')->whereRaw('LOWER(email) = ?', [$normalized])->value('id') ?? 0);
        }

        return 0;
    }

    private function verifyAuth(Request $request): bool
    {
        $expectedKey = (string) (config('proxmox_reseller_bridge.api_key') ?: env('PM_BRIDGE_API_KEY', ''));
        $hmacSecret = (string) (config('proxmox_reseller_bridge.hmac_secret') ?: env('PM_BRIDGE_HMAC_SECRET', ''));
        if ($expectedKey === '' || $hmacSecret === '') {
            return false;
        }

        $auth = (string) $request->header('Authorization', '');
        $token = str_starts_with($auth, 'Bearer ') ? trim(substr($auth, 7)) : '';
        if (! hash_equals($expectedKey, $token)) {
            return false;
        }

        $ts = (string) $request->header('X-PM-Timestamp', '');
        $sig = (string) $request->header('X-PM-Signature', '');
        if ($ts === '' || $sig === '' || ! ctype_digit($ts) || abs(time() - (int) $ts) > 300) {
            return false;
        }

        $body = (string) $request->getContent();
        $expectedSig = hash_hmac('sha256', $ts.'.'.$body, $hmacSecret);

        return hash_equals($expectedSig, strtolower($sig));
    }
}
