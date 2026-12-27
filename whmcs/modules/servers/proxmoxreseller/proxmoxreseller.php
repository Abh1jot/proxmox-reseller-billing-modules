<?php

declare(strict_types=1);

/**
 * WHMCS Server Module: Proxmox Manager Reseller
 * Place inside: modules/servers/proxmoxreseller/proxmoxreseller.php
 *
 * Calls Proxmox Manager's scoped `pmr_` Reseller API (`/extensions/proxmox-manager-reseller/api/reseller/v1`).
 * NOTE: Does NOT use Pterodactyl v2 `/api/application/servers` or `ptla_` keys.
 * Only admin-approved resell plans created on the host panel can be ordered.
 */

use WHMCS\Database\Capsule;

if (! defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

function proxmoxreseller_MetaData(): array
{
    return [
        'DisplayName' => 'Proxmox Manager Reseller',
        'APIVersion' => '1.1',
        'RequiresServer' => true,
        'DefaultSSLPort' => '443',
    ];
}

function proxmoxreseller_ConfigOptions(): array
{
    return [
        'Plan Slug or UUID' => [
            'Type' => 'text',
            'Size' => '40',
            'Description' => 'Admin-approved Proxmox Manager resell plan slug or UUID (leave blank to match WHMCS Product ID)',
        ],
        'Billing Cycle' => [
            'Type' => 'dropdown',
            'Options' => 'monthly,quarterly,semiannual,annual,biennial',
            'Default' => 'monthly',
        ],
        'Auto Renew' => [
            'Type' => 'yesno',
            'Description' => 'Enable automatic renewal against WHMCS credit balance',
        ],
        'Integration Mode' => [
            'Type' => 'dropdown',
            'Options' => 'auto,api_only,custom_panel',
            'Default' => 'auto',
            'Description' => 'api_only = direct WHMCS IP/root-password reselling (no custom panel). custom_panel = auto-create tenant client + SSO link. auto = detect from reseller tier.',
        ],
    ];
}

function proxmoxreseller_normalizeHost(string $rawHost): string
{
    $host = trim($rawHost);
    $host = (string) preg_replace('#^https?://#i', '', $host);
    $host = rtrim(explode('/', $host)[0] ?? '', '/');

    if ($host === '' || preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z/', $host) !== 1) {
        throw new RuntimeException('Invalid server hostname configured. Enter only the domain (e.g. panel.example.com).');
    }

    return $host;
}

function proxmoxreseller_apiCall(array $params, string $method, string $path, ?array $body = null): array
{
    $host = proxmoxreseller_normalizeHost((string) ($params['serverhostname'] ?? ''));
    $apiKey = trim((string) ($params['serverpassword'] ?? ''));
    if ($apiKey === '') {
        throw new RuntimeException('Missing Reseller API key (`pmr_...`) in the WHMCS server password field.');
    }

    $url = "https://{$host}/extensions/proxmox-manager-reseller/api/reseller/v1{$path}";

    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Authorization: Bearer '.$apiKey,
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
        throw new RuntimeException('API connection failed: '.$err);
    }

    $json = json_decode($resp, true);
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

function proxmoxreseller_TestConnection(array $params): array
{
    try {
        proxmoxreseller_apiCall($params, 'GET', '/me');

        return ['success' => true, 'error' => ''];
    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function proxmoxreseller_buildPlanSelector(array $params): array
{
    $plan = trim((string) ($params['configoption1'] ?? ''));
    if ($plan === '') {
        return ['whmcs_product_id' => (string) ($params['pid'] ?? '')];
    }
    if (preg_match('/^[a-f0-9-]{36}\z/i', $plan) === 1) {
        return ['plan_uuid' => $plan];
    }

    return [
        'plan_slug' => $plan,
        'whmcs_product_id' => (string) ($params['pid'] ?? ''),
    ];
}

function proxmoxreseller_saveVmUuidCustomField(int $productId, int $serviceId, string $vmUuid): void
{
    if ($vmUuid === '' || ! class_exists(Capsule::class)) {
        return;
    }
    try {
        $fieldId = Capsule::table('tblcustomfields')
            ->where('type', 'product')
            ->where('relid', $productId)
            ->where('fieldname', 'like', 'vm_uuid%')
            ->value('id');

        if ($fieldId) {
            $exists = Capsule::table('tblcustomfieldsvalues')
                ->where('fieldid', (int) $fieldId)
                ->where('relid', $serviceId)
                ->exists();
            if ($exists) {
                Capsule::table('tblcustomfieldsvalues')
                    ->where('fieldid', (int) $fieldId)
                    ->where('relid', $serviceId)
                    ->update(['value' => $vmUuid]);
            } else {
                Capsule::table('tblcustomfieldsvalues')->insert([
                    'fieldid' => (int) $fieldId,
                    'relid' => $serviceId,
                    'value' => $vmUuid,
                ]);
            }
        }
    } catch (Throwable) {
        // Fallback lookup by external_id handles services without a vm_uuid custom field.
    }
}

function proxmoxreseller_isCustomPortalUrl(array $params, string $url): bool
{
    $trimmed = trim($url);
    if ($trimmed === '' || stripos($trimmed, 'https://') !== 0) {
        return false;
    }
    $panelHost = '';
    try {
        $normalized = proxmoxreseller_normalizeHost((string) ($params['serverhostname'] ?? ''));
        $panelHost = strtolower((string) preg_replace('/:\d+\z/', '', $normalized));
    } catch (Throwable) {
        $panelHost = '';
    }
    $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
    $path = (string) parse_url($trimmed, PHP_URL_PATH);
    if ($host === '' || ($panelHost !== '' && $host === $panelHost)) {
        return false;
    }

    return ! str_starts_with($path, '/extensions/proxmox-manager-reseller/portal/preview');
}

function proxmoxreseller_ensurePortalCredsTable(): void
{
    if (! class_exists(Capsule::class)) {
        return;
    }
    if (! Capsule::schema()->hasTable('mod_pmr_portal_creds')) {
        Capsule::schema()->create('mod_pmr_portal_creds', function ($table): void {
            $table->integer('service_id')->primary();
            $table->string('portal_url', 512)->nullable();
            $table->string('client_uuid', 64)->nullable();
            $table->string('client_email', 191)->nullable();
            $table->text('client_password_enc')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }
}

/** @param array<string, mixed> $data */
function proxmoxreseller_savePortalCreds(int $serviceId, array $data): void
{
    if ($serviceId <= 0 || ! class_exists(Capsule::class)) {
        return;
    }
    try {
        proxmoxreseller_ensurePortalCredsTable();
        $row = ['updated_at' => date('Y-m-d H:i:s')];
        if (array_key_exists('portal_url', $data)) {
            $row['portal_url'] = $data['portal_url'] !== '' ? (string) $data['portal_url'] : null;
        }
        if (array_key_exists('client_uuid', $data) && $data['client_uuid'] !== '') {
            $row['client_uuid'] = (string) $data['client_uuid'];
        }
        if (array_key_exists('client_email', $data) && $data['client_email'] !== '') {
            $row['client_email'] = (string) $data['client_email'];
        }
        if (array_key_exists('client_password', $data) && $data['client_password'] !== '') {
            $pw = (string) $data['client_password'];
            $row['client_password_enc'] = function_exists('encrypt') ? encrypt($pw) : base64_encode($pw);
        }
        $exists = Capsule::table('mod_pmr_portal_creds')->where('service_id', $serviceId)->exists();
        if ($exists) {
            Capsule::table('mod_pmr_portal_creds')->where('service_id', $serviceId)->update($row);
        } else {
            $row['service_id'] = $serviceId;
            Capsule::table('mod_pmr_portal_creds')->insert($row);
        }
    } catch (Throwable) {
        // Non-fatal if DB permissions disallow creating auxiliary module table
    }
}

/** @return array{portal_url: string, client_uuid: string, client_email: string, client_password: string} */
function proxmoxreseller_loadPortalCreds(int $serviceId): array
{
    $empty = ['portal_url' => '', 'client_uuid' => '', 'client_email' => '', 'client_password' => ''];
    if ($serviceId <= 0 || ! class_exists(Capsule::class)) {
        return $empty;
    }
    try {
        if (! Capsule::schema()->hasTable('mod_pmr_portal_creds')) {
            return $empty;
        }
        $row = Capsule::table('mod_pmr_portal_creds')->where('service_id', $serviceId)->first();
        if (! $row) {
            return $empty;
        }
        $rawEnc = (string) ($row->client_password_enc ?? '');
        $plain = '';
        if ($rawEnc !== '') {
            $plain = function_exists('decrypt') ? (string) decrypt($rawEnc) : (string) base64_decode($rawEnc, true);
        }

        return [
            'portal_url' => (string) ($row->portal_url ?? ''),
            'client_uuid' => (string) ($row->client_uuid ?? ''),
            'client_email' => (string) ($row->client_email ?? ''),
            'client_password' => $plain,
        ];
    } catch (Throwable) {
        return $empty;
    }
}

function proxmoxreseller_CreateAccount(array $params): string
{
    try {
        $cycle = strtolower(trim((string) ($params['configoption2'] ?: 'monthly')));
        $autoRenew = ! empty($params['configoption3']);
        $mode = strtolower(trim((string) ($params['configoption4'] ?? 'auto')));
        $isApiOnly = $mode === 'api_only';
        $serviceId = (int) ($params['serviceid'] ?? 0);
        $productId = (int) ($params['pid'] ?? 0);
        $domain = trim((string) ($params['domain'] ?? ''));
        $vmName = $domain !== '' ? $domain : 'vps-'.$serviceId;

        $payload = array_merge(proxmoxreseller_buildPlanSelector($params), [
            'billing_cycle' => $cycle,
            'name' => $vmName,
            'hostname' => $vmName,
            'external_id' => 'whmcs-'.$serviceId,
            'idempotency_key' => 'whmcs-create-'.$serviceId,
            'auto_renew' => $autoRenew,
        ]);
        if (! $isApiOnly) {
            $clientEmail = (string) ($params['clientsdetails']['email'] ?? '');
            $payload['client_email'] = $clientEmail;
            $payload['client_name'] = trim(((string) ($params['clientsdetails']['firstname'] ?? '')).' '.((string) ($params['clientsdetails']['lastname'] ?? '')));
            $payload['auto_create_client'] = $clientEmail !== '';
            $payload['send_welcome_email'] = $clientEmail !== '';
            $payload['notify_client'] = true;
        }

        $res = proxmoxreseller_apiCall($params, 'POST', '/vms', $payload);
        $data = is_array($res['data'] ?? null) ? $res['data'] : [];

        $vmUuid = (string) ($data['uuid'] ?? '');
        $ipv4 = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
        $username = (string) ($data['login_username'] ?? 'root');
        $rootPassword = (string) ($data['root_password'] ?? '');

        if ($ipv4 !== '') {
            $update = [
                'serviceid' => $serviceId,
                'dedicatedip' => $ipv4,
                'username' => $username,
            ];
            if ($rootPassword !== '' && function_exists('encrypt')) {
                $update['password'] = encrypt($rootPassword);
            }
            if (function_exists('localAPI')) {
                localAPI('UpdateClientProduct', $update);
            }
        } elseif ($vmUuid !== '' && function_exists('localAPI')) {
            $update = [
                'serviceid' => $serviceId,
                'username' => $username,
            ];
            if ($rootPassword !== '' && function_exists('encrypt')) {
                $update['password'] = encrypt($rootPassword);
            }
            localAPI('UpdateClientProduct', $update);
        }
        if ($vmUuid !== '') {
            proxmoxreseller_saveVmUuidCustomField($productId, $serviceId, $vmUuid);
        }

        // Persist custom-panel login credentials strictly on the reseller's custom domain
        $clientObj = is_array($data['client'] ?? null) ? $data['client'] : [];
        $rawPortalUrl = trim((string) ($data['portal_url'] ?? $clientObj['portal_url'] ?? ''));
        $customPortalUrl = proxmoxreseller_isCustomPortalUrl($params, $rawPortalUrl) ? $rawPortalUrl : '';
        if (! $isApiOnly && ! empty($data['custom_panel_eligible'])) {
            proxmoxreseller_savePortalCreds($serviceId, [
                'portal_url' => $customPortalUrl,
                'client_uuid' => (string) ($clientObj['uuid'] ?? $data['client_uuid'] ?? ''),
                'client_email' => (string) ($clientObj['email'] ?? $data['client_email'] ?? ($params['clientsdetails']['email'] ?? '')),
                'client_password' => (string) ($clientObj['generated_password'] ?? ''),
            ]);
        }

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_ChangePackage(array $params): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        $plan = trim((string) ($params['configoption1'] ?? ''));
        if ($plan === '') {
            return 'Set Plan Slug or UUID on the target product before upgrading/downgrading.';
        }
        $body = preg_match('/^[a-f0-9-]{36}\z/i', $plan) === 1
            ? ['plan_uuid' => $plan]
            : ['plan_slug' => $plan];

        proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/resize", $body);

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_SuspendAccount(array $params): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/suspend", ['reason' => 'Suspended by WHMCS']);

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_UnsuspendAccount(array $params): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/unsuspend", ['start_vm' => true]);

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_TerminateAccount(array $params): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        proxmoxreseller_apiCall($params, 'DELETE', "/vms/{$uuid}");

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_AdminCustomButtonArray(): array
{
    return ['Sync Assigned IP' => 'SyncIp'];
}

function proxmoxreseller_ClientAreaCustomButtonArray(): array
{
    return [
        'Start VPS' => 'StartVm',
        'Reboot VPS' => 'RebootVm',
        'Shutdown VPS' => 'ShutdownVm',
        'Sync Assigned IP' => 'SyncIp',
        'Reset Panel Password' => 'ResetPanelPassword',
    ];
}

function proxmoxreseller_ResetPanelPassword(array $params): string
{
    try {
        $mode = strtolower(trim((string) ($params['configoption4'] ?? 'auto')));
        if ($mode === 'api_only') {
            return 'Custom VPS panel password reset is disabled in API-Only mode.';
        }
        $uuid = proxmoxreseller_getVmUuid($params);
        $serviceId = (int) ($params['serviceid'] ?? 0);
        $stored = proxmoxreseller_loadPortalCreds($serviceId);
        $clientEmail = $stored['client_email'] !== '' ? $stored['client_email'] : trim((string) ($params['clientsdetails']['email'] ?? ''));
        $clientName = trim(((string) ($params['clientsdetails']['firstname'] ?? '')).' '.((string) ($params['clientsdetails']['lastname'] ?? '')));

        $res = proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/client-password/reset", [
            'mode' => 'generate',
            'send_email' => true,
            'client_email' => $clientEmail,
            'client_name' => $clientName,
        ]);
        $data = is_array($res['data'] ?? null) ? $res['data'] : [];
        $rawPortalUrl = trim((string) ($data['portal_url'] ?? ''));
        proxmoxreseller_savePortalCreds($serviceId, [
            'portal_url' => proxmoxreseller_isCustomPortalUrl($params, $rawPortalUrl) ? $rawPortalUrl : '',
            'client_uuid' => (string) ($data['client_uuid'] ?? ''),
            'client_email' => (string) ($data['email'] ?? $clientEmail),
            'client_password' => (string) ($data['generated_password'] ?? ''),
        ]);

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_StartVm(array $params): string
{
    return proxmoxreseller_powerAction($params, 'start');
}

function proxmoxreseller_RebootVm(array $params): string
{
    return proxmoxreseller_powerAction($params, 'reboot');
}

function proxmoxreseller_ShutdownVm(array $params): string
{
    return proxmoxreseller_powerAction($params, 'shutdown');
}

function proxmoxreseller_powerAction(array $params, string $action): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/power", ['action' => $action]);

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_SyncIp(array $params): string
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        $creds = proxmoxreseller_apiCall($params, 'GET', "/vms/{$uuid}/credentials");
        $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
        $ipv4 = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
        $username = (string) ($data['login_username'] ?? 'root');
        $rootPassword = (string) ($data['root_password'] ?? '');

        if ($ipv4 === '') {
            $note = trim((string) ($data['ip_allocation_note'] ?? ''));

            return $note !== ''
                ? $note
                : 'IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team.';
        }

        $update = [
            'serviceid' => $params['serviceid'],
            'dedicatedip' => $ipv4,
            'username' => $username,
        ];
        if ($rootPassword !== '' && function_exists('encrypt')) {
            $update['password'] = encrypt($rootPassword);
        }
        if (function_exists('localAPI')) {
            localAPI('UpdateClientProduct', $update);
        }

        return 'success';
    } catch (Throwable $e) {
        return $e->getMessage();
    }
}

function proxmoxreseller_ClientArea(array $params): array
{
    try {
        $uuid = proxmoxreseller_getVmUuid($params);
        $vm = proxmoxreseller_apiCall($params, 'GET', "/vms/{$uuid}");
        $vmData = is_array($vm['data'] ?? null) ? $vm['data'] : [];

        // Fetch decrypted root credentials + IPv4/IPv6 + custom panel eligibility
        $credData = [];
        try {
            $creds = proxmoxreseller_apiCall($params, 'GET', "/vms/{$uuid}/credentials");
            $credData = is_array($creds['data'] ?? null) ? $creds['data'] : [];
        } catch (Throwable) {
            $credData = [];
        }

        $ipv4 = (string) ($credData['primary_ipv4'] ?? $credData['ip_address'] ?? $vmData['primary_ipv4'] ?? $vmData['ip_address'] ?? '');
        $ipv6 = (string) ($credData['primary_ipv6'] ?? $vmData['primary_ipv6'] ?? '');
        $ipStatus = (string) ($credData['ip_allocation_status'] ?? $vmData['ip_allocation_status'] ?? ($ipv4 !== '' ? 'assigned' : 'pending_manual'));
        $waitHours = $credData['ip_allocation_wait_hours'] ?? $vmData['ip_allocation_wait_hours'] ?? 48;
        $ipNote = (string) ($credData['ip_allocation_note'] ?? $vmData['ip_allocation_note'] ?? ($ipv4 === '' ? 'IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team.' : ''));
        $username = (string) ($credData['login_username'] ?? $vmData['login_username'] ?? 'root');
        $rootPassword = (string) ($credData['root_password'] ?? ($params['password'] ?? ''));
        $sshCommand = (string) ($credData['ssh_command'] ?? ($ipv4 !== '' ? "ssh {$username}@{$ipv4}" : ''));
        $mode = strtolower(trim((string) ($params['configoption4'] ?? 'auto')));
        $customPanelEligible = $mode !== 'api_only' && (bool) ($credData['custom_panel_eligible'] ?? $vmData['custom_panel_eligible'] ?? false);

        // Auto-populate WHMCS dedicatedip & encrypted password once available
        $existingIp = trim((string) ($params['model']->dedicatedIp ?? $params['dedicatedip'] ?? ''));
        if ($ipv4 !== '' && $existingIp === '' && function_exists('localAPI')) {
            $update = [
                'serviceid' => $params['serviceid'],
                'dedicatedip' => $ipv4,
                'username' => $username,
            ];
            if ($rootPassword !== '' && function_exists('encrypt')) {
                $update['password'] = encrypt($rootPassword);
            }
            localAPI('UpdateClientProduct', $update);
        }

        // Only issue a Control Panel SSO link strictly on the reseller's custom domain (never main panel)
        $serviceId = (int) ($params['serviceid'] ?? 0);
        $storedPortal = proxmoxreseller_loadPortalCreds($serviceId);
        $rawPortalUrl = trim((string) ($credData['portal_url'] ?? $vmData['portal_url'] ?? $storedPortal['portal_url'] ?? ''));
        $portalUrl = ($customPanelEligible && proxmoxreseller_isCustomPortalUrl($params, $rawPortalUrl)) ? $rawPortalUrl : '';
        $panelEmail = $customPanelEligible ? trim((string) ($credData['client_email'] ?? $vmData['client_email'] ?? $storedPortal['client_email'] ?? '')) : '';
        $panelPassword = $customPanelEligible ? (string) ($storedPortal['client_password'] ?? '') : '';

        if ($customPanelEligible) {
            proxmoxreseller_savePortalCreds($serviceId, [
                'portal_url' => $portalUrl,
                'client_uuid' => (string) ($credData['client_uuid'] ?? $vmData['client_uuid'] ?? ''),
                'client_email' => $panelEmail,
            ]);
        }

        $ssoUrl = '';
        if ($customPanelEligible && $portalUrl !== '') {
            try {
                $sso = proxmoxreseller_apiCall($params, 'POST', "/vms/{$uuid}/sso-link", ['for_client' => true]);
                $candidate = (string) ($sso['data']['url'] ?? '');
                if (proxmoxreseller_isCustomPortalUrl($params, $candidate)) {
                    $ssoUrl = $candidate;
                }
            } catch (Throwable) {
                $ssoUrl = '';
            }
        }

        return [
            'templatefile' => 'templates/clientarea',
            'vars' => [
                'vm_uuid' => $uuid,
                'vm_name' => (string) ($vmData['name'] ?? ($params['domain'] ?? '')),
                'hostname' => (string) ($vmData['hostname'] ?? ($params['domain'] ?? '')),
                'status' => (string) ($vmData['status'] ?? 'unknown'),
                'cpu_cores' => $vmData['cpu_cores'] ?? null,
                'memory_mb' => $vmData['memory_mb'] ?? null,
                'disk_gb' => $vmData['disk_gb'] ?? null,
                'ip_address' => $ipv4,
                'ipv6_address' => $ipv6,
                'ip_allocation_status' => $ipStatus,
                'ip_allocation_wait_hours' => $waitHours,
                'ip_allocation_note' => $ipNote,
                'login_username' => $username,
                'root_password' => $rootPassword,
                'ssh_command' => $sshCommand,
                'custom_panel_eligible' => $customPanelEligible,
                'portal_url' => $portalUrl,
                'panel_email' => $panelEmail,
                'panel_password' => $panelPassword,
                'sso_url' => $ssoUrl,
                'service_id' => $serviceId,
                'error' => '',
            ],
        ];
    } catch (Throwable $e) {
        return [
            'templatefile' => 'templates/clientarea',
            'vars' => ['error' => $e->getMessage()],
        ];
    }
}

function proxmoxreseller_getVmUuid(array $params): string
{
    $uuid = trim((string) ($params['customfields']['vm_uuid'] ?? ''));
    if ($uuid === '') {
        $list = proxmoxreseller_apiCall($params, 'GET', '/vms?external_id='.rawurlencode('whmcs-'.$params['serviceid']));
        $uuid = trim((string) ($list['data'][0]['uuid'] ?? ''));
    }
    if (preg_match('/^[a-f0-9-]{36}\z/i', $uuid) !== 1) {
        throw new RuntimeException('Valid VM UUID not found for WHMCS service #'.$params['serviceid']);
    }

    return rawurlencode($uuid);
}
