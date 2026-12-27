<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Servers\ProxmoxReseller;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Models\Service;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Paymenter\Extensions\Servers\ProxmoxReseller\Services\ProxmoxResellerApiClient;
use RuntimeException;
use Throwable;

/**
 * Paymenter v1 Server Extension: Proxmox Manager Reseller.
 *
 * Install path inside Paymenter v1:
 *   extensions/Servers/ProxmoxReseller/
 *
 * Product configuration presents a live dropdown menu populated strictly from
 * GET /extensions/proxmox-manager-reseller/api/reseller/v1/plans using the
 * reseller account's scoped `pmr_` API key.
 */
#[ExtensionMeta(
    name: 'Proxmox Manager Reseller',
    description: 'Resell Proxmox VPS plans from PteroVirt with a live reseller-plan dropdown, API-Only & Custom Panel SSO modes, 24–48h manual IP handling, and HMAC vm.ip_assigned webhooks.',
    version: '1.0.5',
    author: 'PteroVirt',
    url: 'https://builtbybit.com/resources/pterovirt.146050/',
)]
class ProxmoxReseller extends Server
{
    public function boot(): void
    {
        $viewsDir = __DIR__.'/resources/views';
        if (is_dir($viewsDir)) {
            View::addNamespace('proxmoxreseller', $viewsDir);
        }
        $routesFile = __DIR__.'/routes/api.php';
        if (is_file($routesFile)) {
            Route::middleware(['api'])->group($routesFile);
        }
    }

    /**
     * Global extension settings in Paymenter Admin -> Extensions -> Servers -> Proxmox Manager Reseller.
     *
     * @param  array<string, mixed>  $values
     * @return list<array<string, mixed>>
     */
    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'host',
                'label' => 'Proxmox Manager Panel Hostname',
                'type' => 'text',
                'required' => true,
                'placeholder' => 'panel.example.com',
                'description' => 'Main Pterodactyl panel domain running the Proxmox Manager Reseller Addon (do not include paths).',
            ],
            [
                'name' => 'api_key',
                'label' => 'Reseller API Key (pmr_...)',
                'type' => 'password',
                'required' => true,
                'description' => 'Scoped API key generated inside your Reseller Hub (NOT a Pterodactyl ptla_ application key).',
            ],
            [
                'name' => 'webhook_secret',
                'label' => 'Webhook Signing Secret (optional)',
                'type' => 'password',
                'required' => false,
                'description' => 'Must match the Outbound Webhook signing secret on your Reseller Hub to verify incoming vm.ip_assigned IP updates. Leave blank if using PM_RESELLER_WEBHOOK_SECRET env var.',
            ],
        ];
    }

    /**
     * Tests API connectivity against GET /me when clicking Save / Test in Paymenter Admin.
     */
    public function testConfig(): bool|string
    {
        try {
            $res = $this->client()->me();
            if (! isset($res['data'])) {
                return 'Unexpected response from Reseller API (/me). Verify your panel hostname and API key.';
            }

            return true;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * Admin product configuration: presents a LIVE dropdown menu containing ONLY
     * the admin-approved resell plans available to this reseller account.
     *
     * @param  array<string, mixed>  $values
     * @return list<array<string, mixed>>
     */
    public function getProductConfig($values = []): array
    {
        $planOptions = [];
        $planHelp = 'Loaded live from your reseller account (/api/reseller/v1/plans). Only approved plans available on your account appear here.';

        try {
            $plans = $this->fetchAvailablePlans();
            foreach ($plans as $plan) {
                if (! is_array($plan)) {
                    continue;
                }
                $uuid = trim((string) ($plan['uuid'] ?? ''));
                if ($uuid === '') {
                    continue;
                }
                $name = (string) ($plan['name'] ?? $plan['slug'] ?? $uuid);
                $cpu = (int) ($plan['cpu_cores'] ?? 0);
                $ramGb = round(((int) ($plan['memory_mb'] ?? 0)) / 1024, 1);
                $diskGb = (int) ($plan['disk_gb'] ?? 0);
                $currency = strtoupper((string) ($plan['currency'] ?? ''));
                $monthlyCents = $plan['your_cycle_prices_cents']['monthly'] ?? null;
                $priceTag = is_numeric($monthlyCents) ? sprintf(' — %s%.2f/mo', $currency !== '' ? $currency.' ' : '', ((int) $monthlyCents) / 100) : '';
                $planOptions[$uuid] = sprintf('%s (%d vCPU / %.1f GB RAM / %d GB Disk)%s', $name, $cpu, $ramGb, $diskGb, $priceTag);
            }
            if ($planOptions === []) {
                $planOptions[''] = 'No approved resell plans found on this reseller account';
                $planHelp = 'Ask the host administrator to activate at least one resell plan, then refresh this page.';
            }
        } catch (Throwable $e) {
            $planOptions[''] = 'Configure valid Panel Host & pmr_ API Key first';
            $planHelp = 'Unable to load reseller plans right now: '.$e->getMessage();
        }

        return [
            [
                'name' => 'plan_uuid',
                'label' => 'Reseller VPS Plan',
                'type' => 'select',
                'options' => $planOptions,
                'required' => true,
                'description' => $planHelp,
            ],
            [
                'name' => 'billing_cycle',
                'label' => 'Billing Cycle',
                'type' => 'select',
                'options' => [
                    'monthly' => 'Monthly',
                    'quarterly' => 'Quarterly',
                    'semiannual' => 'Semi-Annual',
                    'annual' => 'Annual',
                    'biennial' => 'Biennial',
                ],
                'default' => 'monthly',
                'required' => true,
                'description' => 'Cycle billed against your reseller credit balance on the host panel.',
            ],
            [
                'name' => 'mode',
                'label' => 'Integration Mode',
                'type' => 'select',
                'options' => [
                    'auto' => 'Auto (detect from reseller tier)',
                    'api_only' => 'API-Only (direct IP & root password, no custom panel / SSO)',
                    'custom_panel' => 'Custom Panel Tier (auto-create tenant client + SSO button)',
                ],
                'default' => 'auto',
                'required' => true,
                'description' => 'Select api_only if your reseller account does not have a custom white-label domain panel.',
            ],
            [
                'name' => 'auto_renew',
                'label' => 'Enable Auto-Renew on Host Panel',
                'type' => 'checkbox',
                'default' => true,
                'description' => 'Automatically deduct credit renewals on the host panel.',
            ],
        ];
    }

    /**
     * Optional checkout hostname field shown to clients ordering the VPS.
     *
     * @return list<array<string, mixed>>
     */
    public function getCheckoutConfig($product, $values = [], $settings = []): array
    {
        return [
            [
                'name' => 'hostname',
                'label' => 'Server Hostname',
                'type' => 'text',
                'required' => false,
                'placeholder' => 'vps01.example.com',
                'validation' => 'nullable|string|max:253',
            ],
        ];
    }

    /**
     * Provision the selected reseller VPS plan on service activation.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public function createServer(Service $service, $settings, $properties): array
    {
        $planUuid = trim((string) ($settings['plan_uuid'] ?? ''));
        if ($planUuid === '') {
            throw new RuntimeException('No reseller VPS plan selected for this Paymenter product.');
        }

        $cycle = strtolower(trim((string) ($settings['billing_cycle'] ?? 'monthly')));
        $mode = strtolower(trim((string) ($settings['mode'] ?? 'auto')));
        $hostname = trim((string) ($properties['hostname'] ?? ''));
        $vmName = $hostname !== '' ? $hostname : 'vps-'.$service->id;

        $user = $service->user;
        $clientEmail = $user ? trim((string) ($user->email ?? '')) : '';
        $clientName = $user ? trim((string) ($user->name ?? trim(((string) ($user->first_name ?? '')).' '.((string) ($user->last_name ?? ''))))) : '';

        $res = $this->client()->createVm([
            'plan_uuid' => $planUuid,
            'billing_cycle' => $cycle,
            'mode' => $mode,
            'auto_renew' => ! empty($settings['auto_renew']),
            'name' => $vmName,
            'hostname' => $vmName,
            'external_id' => 'pay-'.$service->id,
            'idempotency_key' => 'pay-create-'.$service->id,
            'client_email' => $clientEmail,
            'client_name' => $clientName,
        ]);

        $data = is_array($res['data'] ?? null) ? $res['data'] : [];
        $vmUuid = (string) ($data['uuid'] ?? '');
        $ip = trim((string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? ''));
        $username = (string) ($data['login_username'] ?? 'root');
        $ipStatus = (string) ($data['ip_allocation_status'] ?? ($ip !== '' ? 'assigned' : 'pending_manual'));
        $ipNote = (string) ($data['ip_allocation_note'] ?? ($ip === '' ? 'IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team.' : ''));
        $customPanelEligible = $mode !== 'api_only' && ! empty($data['custom_panel_eligible']);
        $clientObj = is_array($data['client'] ?? null) ? $data['client'] : [];
        $rawPortalUrl = trim((string) ($data['portal_url'] ?? $clientObj['portal_url'] ?? ''));
        $portalUrl = ($customPanelEligible && $this->client()->isCustomPortalUrl($rawPortalUrl)) ? $rawPortalUrl : '';
        $panelEmail = $customPanelEligible ? trim((string) ($clientObj['email'] ?? $data['client_email'] ?? $clientEmail)) : '';
        $panelPassword = $customPanelEligible ? (string) ($clientObj['generated_password'] ?? '') : '';
        $clientUuid = $customPanelEligible ? trim((string) ($clientObj['uuid'] ?? $data['client_uuid'] ?? '')) : '';

        $this->saveProperty($service, 'pmr_vm_uuid', 'VM UUID', $vmUuid);
        $this->saveProperty($service, 'pmr_ip', 'IP Address', $ip);
        $this->saveProperty($service, 'pmr_username', 'SSH Username', $username);
        $this->saveProperty($service, 'pmr_ip_allocation_status', 'IP Status', $ipStatus);
        $this->saveProperty($service, 'pmr_ip_allocation_note', 'IP Allocation Note', $ipNote);
        $this->saveProperty($service, 'pmr_custom_panel_eligible', 'Custom Panel Eligible', $customPanelEligible ? '1' : '0');
        $this->saveProperty($service, 'pmr_portal_url', 'Custom Panel URL', $portalUrl);
        if ($clientUuid !== '') {
            $this->saveProperty($service, 'pmr_client_uuid', 'Panel Client UUID', $clientUuid);
        }
        if ($panelEmail !== '') {
            $this->saveProperty($service, 'pmr_client_email', 'Panel Login Email', $panelEmail);
        }
        if ($panelPassword !== '') {
            $this->saveProperty($service, 'pmr_client_password', 'Panel Login Password', $panelPassword);
        }

        return [
            'vm_uuid' => $vmUuid,
            'ip_address' => $ip,
            'username' => $username,
            'ip_allocation_status' => $ipStatus,
            'ip_allocation_note' => $ipNote,
        ];
    }

    public function suspendServer(Service $service, $settings, $properties): bool
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        if ($vmUuid === '') {
            return false;
        }
        $this->client()->suspend($vmUuid, 'Suspended by Paymenter service #'.$service->id);

        return true;
    }

    public function unsuspendServer(Service $service, $settings, $properties): bool
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        if ($vmUuid === '') {
            return false;
        }
        $this->client()->unsuspend($vmUuid, true);

        return true;
    }

    public function terminateServer(Service $service, $settings, $properties): bool
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        if ($vmUuid === '') {
            return false;
        }
        $this->client()->terminate($vmUuid);

        return true;
    }

    public function upgradeServer(Service $service, $settings, $properties): bool
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        $planUuid = trim((string) ($settings['plan_uuid'] ?? ''));
        if ($vmUuid === '' || $planUuid === '') {
            return false;
        }
        $this->client()->resize($vmUuid, $planUuid);

        return true;
    }

    /**
     * Native Paymenter action button: issues a fresh 60s SSO link strictly on the reseller's custom domain.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $properties
     */
    public function openControlPanel(Service $service, $settings, $properties): string
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        if ($vmUuid === '') {
            throw new RuntimeException('VM UUID is missing for this service.');
        }
        $client = $this->client();
        $sso = $client->issueSsoLink($vmUuid, forClient: true);
        $url = trim((string) ($sso['data']['url'] ?? ''));
        if (! $client->isCustomPortalUrl($url)) {
            throw new RuntimeException('Custom VPS panel domain is not active yet. Ask your provider to verify their custom domain before using SSO.');
        }

        return $url;
    }

    /**
     * Native Paymenter action button: rotates the client's isolated custom-panel password,
     * revokes existing sessions, stores the new password for immediate display, and reloads the service view.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $properties
     */
    public function resetPanelPassword(Service $service, $settings, $properties): string
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        if ($vmUuid === '') {
            throw new RuntimeException('VM UUID is missing for this service.');
        }
        $user = $service->user;
        $fallbackEmail = trim((string) ($properties['pmr_client_email'] ?? ($user ? ($user->email ?? '') : '')));
        $fallbackName = $user ? trim((string) ($user->name ?? trim(((string) ($user->first_name ?? '')).' '.((string) ($user->last_name ?? ''))))) : '';

        $client = $this->client();
        $res = $client->resetClientPassword($vmUuid, 'generate', $fallbackEmail, $fallbackName);
        $data = is_array($res['data'] ?? null) ? $res['data'] : [];

        if (! empty($data['client_uuid'])) {
            $this->saveProperty($service, 'pmr_client_uuid', 'Panel Client UUID', (string) $data['client_uuid']);
        }
        if (! empty($data['email'])) {
            $this->saveProperty($service, 'pmr_client_email', 'Panel Login Email', (string) $data['email']);
        }
        if (! empty($data['generated_password'])) {
            $this->saveProperty($service, 'pmr_client_password', 'Panel Login Password', (string) $data['generated_password']);
        }
        $portalUrl = trim((string) ($data['portal_url'] ?? ''));
        if ($client->isCustomPortalUrl($portalUrl)) {
            $this->saveProperty($service, 'pmr_portal_url', 'Custom Panel URL', $portalUrl);
        }

        return route('services.show', $service->id);
    }

    /**
     * Client area actions: IP readout (with 24–48h pending fallback), SSH user,
     * fresh on-click Custom Panel SSO redirect, and Reset Panel Password button.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $properties
     * @return list<array<string, mixed>>
     */
    public function getActions(Service $service, $settings, $properties): array
    {
        $ip = trim((string) ($properties['pmr_ip'] ?? ''));
        $mode = strtolower(trim((string) ($settings['mode'] ?? 'auto')));
        $eligible = $mode !== 'api_only' && ($properties['pmr_custom_panel_eligible'] ?? '0') === '1';

        $actions = [
            [
                'type' => 'text',
                'label' => 'IP Address',
                'text' => $ip !== '' ? $ip : 'Pending manual assignment (24–48 hours)',
            ],
            [
                'type' => 'text',
                'label' => 'SSH Username',
                'text' => (string) ($properties['pmr_username'] ?? 'root'),
            ],
            [
                'type' => 'view',
                'name' => 'manage',
                'label' => 'VPS Access & Credentials',
            ],
        ];

        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        $portalUrl = trim((string) ($properties['pmr_portal_url'] ?? ''));
        $hasValidPortal = $portalUrl !== '' && $this->client()->isCustomPortalUrl($portalUrl);
        if (
            $mode !== 'api_only'
            && $vmUuid !== ''
            && (! array_key_exists('pmr_custom_panel_eligible', $properties) || ($eligible && ! $hasValidPortal))
        ) {
            try {
                $creds = $this->client()->getCredentials($vmUuid);
                $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
                $eligible = ! empty($data['custom_panel_eligible']);
                $this->saveProperty($service, 'pmr_custom_panel_eligible', 'Custom Panel Eligible', $eligible ? '1' : '0');
                $apiPortalUrl = trim((string) ($data['portal_url'] ?? ''));
                $portalUrl = ($eligible && $this->client()->isCustomPortalUrl($apiPortalUrl)) ? $apiPortalUrl : '';
                $hasValidPortal = $portalUrl !== '';
                $this->saveProperty($service, 'pmr_portal_url', 'Custom Panel URL', $portalUrl);
                if ($eligible && ! empty($data['client_email'])) {
                    $this->saveProperty($service, 'pmr_client_email', 'Panel Login Email', (string) $data['client_email']);
                }
                if ($eligible && ! empty($data['client_uuid'])) {
                    $this->saveProperty($service, 'pmr_client_uuid', 'Panel Client UUID', (string) $data['client_uuid']);
                }
            } catch (Throwable) {
                // Keep page functional even if credentials sync fails temporarily
            }
        }

        if ($eligible && $vmUuid !== '') {
            if ($hasValidPortal) {
                $actions[] = [
                    'type' => 'button',
                    'name' => 'control_panel',
                    'label' => 'Open Custom Panel (SSO)',
                    'function' => 'openControlPanel',
                ];
            }
            $actions[] = [
                'type' => 'button',
                'name' => 'reset_panel_password',
                'label' => 'Reset Panel Password',
                'function' => 'resetPanelPassword',
            ];
        }

        return $actions;
    }

    /**
     * Renders the client-area VPS details tab with live IP/root-password credentials,
     * 24–48h pending banner, and Custom Panel login details (strictly custom domain, never main panel).
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $properties
     * @return mixed
     */
    public function getView(Service $service, $settings, $properties, $view = null)
    {
        $vmUuid = trim((string) ($properties['pmr_vm_uuid'] ?? ''));
        $mode = strtolower(trim((string) ($settings['mode'] ?? 'auto')));
        $ipAddress = trim((string) ($properties['pmr_ip'] ?? ''));
        $loginUsername = (string) ($properties['pmr_username'] ?? 'root');
        $rootPassword = '';
        $sshCommand = $ipAddress !== '' ? sprintf('ssh %s@%s', $loginUsername, $ipAddress) : '';
        $vmStatus = '';
        $ipAllocationNote = (string) ($properties['pmr_ip_allocation_note'] ?? '');
        $customPanelEligible = $mode !== 'api_only' && ($properties['pmr_custom_panel_eligible'] ?? '0') === '1';
        $client = $this->client();
        $storedPortalUrl = trim((string) ($properties['pmr_portal_url'] ?? ''));
        $portalUrl = ($customPanelEligible && $client->isCustomPortalUrl($storedPortalUrl)) ? $storedPortalUrl : '';
        $panelEmail = trim((string) ($properties['pmr_client_email'] ?? ''));
        $panelPassword = (string) ($properties['pmr_client_password'] ?? '');
        $errorMessage = '';

        if ($vmUuid !== '') {
            try {
                $creds = $client->getCredentials($vmUuid);
                $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
                $freshIp = trim((string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? $data['primary_ipv6'] ?? ''));
                if ($freshIp !== '') {
                    $ipAddress = $freshIp;
                    $this->saveProperty($service, 'pmr_ip', 'IP Address', $freshIp);
                    $this->saveProperty($service, 'pmr_ip_allocation_status', 'IP Status', 'assigned');
                    $this->saveProperty($service, 'pmr_ip_allocation_note', 'IP Allocation Note', '');
                }
                $loginUsername = (string) ($data['login_username'] ?? $loginUsername);
                $rootPassword = (string) ($data['root_password'] ?? '');
                $sshCommand = (string) ($data['ssh_command'] ?? ($ipAddress !== '' ? sprintf('ssh %s@%s', $loginUsername, $ipAddress) : ''));
                $vmStatus = (string) ($data['status'] ?? '');
                $ipAllocationNote = (string) ($data['ip_allocation_note'] ?? $ipAllocationNote);
                $customPanelEligible = $mode !== 'api_only' && ! empty($data['custom_panel_eligible']);
                $this->saveProperty($service, 'pmr_custom_panel_eligible', 'Custom Panel Eligible', $customPanelEligible ? '1' : '0');

                if ($customPanelEligible) {
                    $apiPortalUrl = trim((string) ($data['portal_url'] ?? ''));
                    $portalUrl = $client->isCustomPortalUrl($apiPortalUrl) ? $apiPortalUrl : '';
                    $this->saveProperty($service, 'pmr_portal_url', 'Custom Panel URL', $portalUrl);
                    if (! empty($data['client_email'])) {
                        $panelEmail = (string) $data['client_email'];
                        $this->saveProperty($service, 'pmr_client_email', 'Panel Login Email', $panelEmail);
                    }
                    if (! empty($data['client_uuid'])) {
                        $this->saveProperty($service, 'pmr_client_uuid', 'Panel Client UUID', (string) $data['client_uuid']);
                    }
                } else {
                    $portalUrl = '';
                }
            } catch (Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }

        return view('proxmoxreseller::client', [
            'service' => $service,
            'ipAddress' => $ipAddress,
            'loginUsername' => $loginUsername,
            'rootPassword' => $rootPassword,
            'sshCommand' => $sshCommand,
            'vmStatus' => $vmStatus,
            'ipAllocationNote' => $ipAllocationNote,
            'customPanelEligible' => $customPanelEligible,
            'portalUrl' => $portalUrl,
            'panelEmail' => $panelEmail,
            'panelPassword' => $panelPassword,
            'errorMessage' => $errorMessage,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function fetchAvailablePlans(): array
    {
        $host = trim((string) ($this->config('host') ?? ''));
        $apiKey = trim((string) ($this->config('api_key') ?? ''));
        if ($host === '' || $apiKey === '') {
            throw new RuntimeException('Panel hostname and pmr_ API key are required.');
        }

        $cacheKey = 'pmr_server_plans_'.sha1($host.'|'.$apiKey);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $res = $this->client()->listPlans();
        $plans = is_array($res['data'] ?? null) ? array_values($res['data']) : [];
        Cache::put($cacheKey, $plans, 60);

        return $plans;
    }

    private function client(): ProxmoxResellerApiClient
    {
        return new ProxmoxResellerApiClient(
            (string) ($this->config('host') ?? ''),
            (string) ($this->config('api_key') ?? ''),
        );
    }

    private function saveProperty(Service $service, string $key, string $name, string $value): void
    {
        try {
            $service->properties()->updateOrCreate(
                ['key' => $key],
                ['name' => $name, 'value' => $value],
            );
        } catch (Throwable) {
            // Keep provisioning resilient across Paymenter minor schema variants
        }
    }
}
