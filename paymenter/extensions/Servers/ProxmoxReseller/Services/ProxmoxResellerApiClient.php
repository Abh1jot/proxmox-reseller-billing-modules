<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\ProxmoxReseller\Services;

use RuntimeException;

/**
 * Standalone API client for Paymenter v1 Server Extension -> Proxmox Manager Reseller API.
 *
 * Endpoints: https://<panel-host>/extensions/proxmox-manager-reseller/api/reseller/v1/*
 * Auth:      Authorization: Bearer pmr_<prefix>_<secret>
 */
final class ProxmoxResellerApiClient
{
    private readonly string $baseUrl;

    public function __construct(
        string $panelHostOrUrl,
        private readonly string $apiKey,
    ) {
        $host = trim($panelHostOrUrl);
        $host = (string) preg_replace('#^https?://#i', '', $host);
        $host = rtrim(explode('/', $host)[0] ?? '', '/');
        if ($host === '' || preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z/', $host) !== 1) {
            throw new RuntimeException('Invalid Proxmox Manager panel hostname. Enter only the domain (e.g. panel.example.com).');
        }
        $this->baseUrl = "https://{$host}/extensions/proxmox-manager-reseller/api/reseller/v1";
    }

    /** @return array<string, mixed> */
    public function me(): array
    {
        return $this->request('GET', '/me');
    }

    /** @return array<string, mixed> */
    public function listPlans(): array
    {
        return $this->request('GET', '/plans');
    }

    /**
     * Provision a VPS from an admin-approved resell plan available on the reseller account.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createVm(array $params): array
    {
        $mode = strtolower(trim((string) ($params['mode'] ?? 'auto')));
        $isApiOnly = $mode === 'api_only';

        $payload = [
            'billing_cycle' => (string) ($params['billing_cycle'] ?? 'monthly'),
            'name' => (string) ($params['name'] ?? 'vps-'.($params['external_id'] ?? 'new')),
            'hostname' => (string) ($params['hostname'] ?? $params['name'] ?? 'vps'),
            'external_id' => (string) ($params['external_id'] ?? ''),
            'idempotency_key' => (string) ($params['idempotency_key'] ?? ''),
            'auto_renew' => (bool) ($params['auto_renew'] ?? true),
        ];

        if (! $isApiOnly) {
            $clientEmail = trim((string) ($params['client_email'] ?? ''));
            if ($clientEmail !== '') {
                $payload['client_email'] = $clientEmail;
                $payload['client_name'] = trim((string) ($params['client_name'] ?? ''));
                $payload['auto_create_client'] = true;
                $payload['send_welcome_email'] = true;
                $payload['notify_client'] = true;
            }
        }

        if (! empty($params['plan_uuid'])) {
            $payload['plan_uuid'] = (string) $params['plan_uuid'];
        } elseif (! empty($params['plan_slug'])) {
            $payload['plan_slug'] = (string) $params['plan_slug'];
        } elseif (! empty($params['paymenter_product_id'])) {
            $payload['paymenter_product_id'] = (string) $params['paymenter_product_id'];
        } else {
            throw new RuntimeException('Select an approved reseller VPS plan in the product configuration.');
        }

        return $this->request('POST', '/vms', $payload);
    }

    /** @return array<string, mixed> */
    public function getVm(string $vmUuid): array
    {
        return $this->request('GET', '/vms/'.rawurlencode($vmUuid));
    }

    /** @return array<string, mixed> */
    public function getCredentials(string $vmUuid): array
    {
        return $this->request('GET', '/vms/'.rawurlencode($vmUuid).'/credentials');
    }

    /** @return array<string, mixed> */
    public function power(string $vmUuid, string $action): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/power', ['action' => $action]);
    }

    /** @return array<string, mixed> */
    public function suspend(string $vmUuid, string $reason = 'Suspended by Paymenter'): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/suspend', ['reason' => $reason]);
    }

    /** @return array<string, mixed> */
    public function unsuspend(string $vmUuid, bool $startVm = true): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/unsuspend', ['start_vm' => $startVm]);
    }

    /** @return array<string, mixed> */
    public function resize(string $vmUuid, string $planUuid): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/resize', ['plan_uuid' => $planUuid]);
    }

    /** @return array<string, mixed> */
    public function terminate(string $vmUuid): array
    {
        return $this->request('DELETE', '/vms/'.rawurlencode($vmUuid));
    }

    /** @return array<string, mixed> */
    public function issueSsoLink(string $vmUuid): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/sso-link');
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        if (trim($this->apiKey) === '') {
            throw new RuntimeException('Missing Reseller API Key (pmr_...) in ProxmoxReseller server extension settings.');
        }

        $ch = curl_init($this->baseUrl.$path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer '.trim($this->apiKey),
                'Content-Type: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Proxmox Reseller API connection failed: '.$err);
        }

        $json = json_decode($raw, true);
        if ($code === 402) {
            $addUrl = is_array($json) ? (string) ($json['add_credit_url'] ?? '') : '';
            $msg = is_array($json) ? (string) ($json['message'] ?? 'Insufficient credit balance.') : 'Insufficient credit balance.';
            throw new RuntimeException($msg.($addUrl !== '' ? " Add funds: {$addUrl}" : ''));
        }
        if ($code < 200 || $code >= 300) {
            $msg = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? "API HTTP {$code}") : "API HTTP {$code}";
            throw new RuntimeException($msg);
        }

        return is_array($json) ? $json : [];
    }
}
