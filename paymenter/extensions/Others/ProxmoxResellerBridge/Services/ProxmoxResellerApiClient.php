<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Others\ProxmoxResellerBridge\Services;

use RuntimeException;

/**
 * Reusable Paymenter v1 server/provisioning client for the Proxmox Manager Reseller API.
 *
 * Calls: https://<panel-host>/extensions/proxmox-manager-reseller/api/reseller/v1/*
 * Auth:  Authorization: Bearer pmr_<prefix>_<secret>
 *
 * NOTE: Do NOT use Pterodactyl v2 `/api/application/servers` or `ptla_` keys for reselling.
 * Only admin-approved resell plans returned by `listPlans()` can be ordered.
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
            throw new RuntimeException('Invalid Proxmox Manager panel hostname.');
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
     * Order & provision a VPS from an admin-approved resell plan.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createVm(array $params): array
    {
        $payload = [
            'billing_cycle' => (string) ($params['billing_cycle'] ?? 'monthly'),
            'name' => (string) ($params['name'] ?? 'vps-'.($params['external_id'] ?? 'new')),
            'hostname' => (string) ($params['hostname'] ?? $params['name'] ?? 'vps'),
            'client_email' => (string) ($params['client_email'] ?? ''),
            'client_name' => (string) ($params['client_name'] ?? ''),
            'auto_create_client' => ! empty($params['client_email']),
            'send_welcome_email' => ! empty($params['client_email']),
            'notify_client' => true,
            'external_id' => (string) ($params['external_id'] ?? ''),
            'idempotency_key' => (string) ($params['idempotency_key'] ?? ''),
        ];

        if (! empty($params['plan_uuid'])) {
            $payload['plan_uuid'] = (string) $params['plan_uuid'];
        } elseif (! empty($params['plan_slug'])) {
            $payload['plan_slug'] = (string) $params['plan_slug'];
        } elseif (! empty($params['paymenter_product_id'])) {
            $payload['paymenter_product_id'] = (string) $params['paymenter_product_id'];
        } else {
            throw new RuntimeException('Specify an admin-approved plan_uuid, plan_slug, or paymenter_product_id.');
        }

        return $this->request('POST', '/vms', $payload);
    }

    /** @return array<string, mixed> */
    public function getVm(string $vmUuid): array
    {
        return $this->request('GET', '/vms/'.rawurlencode($vmUuid));
    }

    /**
     * Returns IPv4/IPv6, login_username, decrypted root_password, ssh_command,
     * ip_allocation_status, ip_allocation_note (24-48h when pending), and custom_panel_eligible.
     *
     * @return array<string, mixed>
     */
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
    public function resize(string $vmUuid, array $planSelector): array
    {
        return $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/resize', $planSelector);
    }

    /** @return array<string, mixed> */
    public function terminate(string $vmUuid): array
    {
        return $this->request('DELETE', '/vms/'.rawurlencode($vmUuid));
    }

    /**
     * Issues a single-use SSO URL ONLY if the reseller is eligible for the custom-panel tier.
     * Returns null on normal reseller tiers (clients use IP + root password on their billing page instead).
     */
    public function getSsoUrlIfEligible(string $vmUuid): ?string
    {
        $creds = $this->getCredentials($vmUuid);
        $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
        if (empty($data['custom_panel_eligible'])) {
            return null;
        }
        try {
            $sso = $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/sso-link');
            $url = (string) ($sso['data']['url'] ?? '');

            return stripos($url, 'https://') === 0 ? $url : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * Formats the client service view data cleanly for both normal and custom-panel tiers.
     *
     * @return array<string, mixed>
     */
    public function buildServiceView(string $vmUuid): array
    {
        $data = [];
        try {
            $creds = $this->getCredentials($vmUuid);
            $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
        } catch (RuntimeException) {
            $vm = $this->getVm($vmUuid);
            $data = is_array($vm['data'] ?? null) ? $vm['data'] : [];
        }
        $ip = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
        $eligible = ! empty($data['custom_panel_eligible']);

        $ssoUrl = null;
        if ($eligible) {
            try {
                $sso = $this->request('POST', '/vms/'.rawurlencode($vmUuid).'/sso-link');
                $url = (string) ($sso['data']['url'] ?? '');
                $ssoUrl = stripos($url, 'https://') === 0 ? $url : null;
            } catch (RuntimeException) {
                $ssoUrl = null;
            }
        }

        return [
            'vm_uuid' => $vmUuid,
            'status' => (string) ($data['status'] ?? 'unknown'),
            'ip_address' => $ip !== '' ? $ip : null,
            'ipv6_address' => $data['primary_ipv6'] ?? null,
            'ip_pending' => $ip === '',
            'ip_allocation_status' => (string) ($data['ip_allocation_status'] ?? ($ip !== '' ? 'assigned' : 'pending_manual')),
            'ip_pending_notice' => $ip === '' ? 'IP allocation could take up to 24 to 48 hours.' : null,
            'login_username' => (string) ($data['login_username'] ?? 'root'),
            'root_password' => $data['root_password'] ?? null,
            'ssh_command' => $data['ssh_command'] ?? ($ip !== '' ? 'ssh '.($data['login_username'] ?? 'root').'@'.$ip : null),
            'custom_panel_eligible' => $eligible,
            'tier_label' => $eligible ? 'Custom Panel Tier' : 'Standard Reseller Tier',
            'portal_url' => $eligible ? ($data['portal_url'] ?? null) : null,
            'sso_url' => $ssoUrl,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->baseUrl.$path);
        $headers = [
            'Accept: application/json',
            'Authorization: Bearer '.trim($this->apiKey),
            'Content-Type: application/json',
        ];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            throw new RuntimeException('Proxmox Reseller API connection failed: '.$err);
        }

        $json = json_decode($resp, true);
        if ($code === 402) {
            $addUrl = is_array($json) ? (string) ($json['add_credit_url'] ?? '') : '';
            $msg = is_array($json) ? (string) ($json['message'] ?? 'Insufficient credit balance.') : 'Insufficient credit balance.';
            throw new RuntimeException($msg.($addUrl !== '' ? " Add credits: {$addUrl}" : ''));
        }
        if ($code < 200 || $code >= 300) {
            $msg = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? "HTTP {$code}") : "HTTP {$code}";
            throw new RuntimeException($msg);
        }

        return is_array($json) ? $json : [];
    }
}
