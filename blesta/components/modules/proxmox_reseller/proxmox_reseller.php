<?php

declare(strict_types=1);

/**
 * Blesta Module: Proxmox Manager Reseller
 * Install path: components/modules/proxmox_reseller/
 *
 * Talks exclusively to the scoped `pmr_` Reseller API:
 *   https://<panel-host>/extensions/proxmox-manager-reseller/api/reseller/v1/*
 *
 * NOTE: Does NOT use Pterodactyl v2 `/api/application/servers` or `ptla_` keys.
 * Only admin-approved resell plans created on the host panel can be ordered.
 */
class ProxmoxReseller extends Module
{
    public function __construct()
    {
        $this->loadConfig(__DIR__.DIRECTORY_SEPARATOR.'config.json');
        Loader::loadComponents($this, ['Input']);
        Language::loadLang('proxmox_reseller', null, __DIR__.DIRECTORY_SEPARATOR.'language'.DIRECTORY_SEPARATOR);
    }

    public function getAdminServiceInfo($service, $package): string
    {
        return '';
    }

    public function getClientServiceInfo($service, $package): string
    {
        return '';
    }

    public function getClientTabs($package): array
    {
        return [
            'tabClientManage' => Language::_('ProxmoxReseller.tab_client_manage', true),
            'tabClientActions' => Language::_('ProxmoxReseller.tab_client_actions', true),
        ];
    }

    public function manageModule($module, array &$vars)
    {
        $this->view = new View('manage', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'proxmox_reseller'.DIRECTORY_SEPARATOR);
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        $this->view->set('module', $module);

        return $this->view->fetch();
    }

    public function manageAddRow(array &$vars)
    {
        $this->view = new View('add_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'proxmox_reseller'.DIRECTORY_SEPARATOR);
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        $this->view->set('vars', (object) $vars);

        return $this->view->fetch();
    }

    public function manageEditRow($module_row, array &$vars)
    {
        $this->view = new View('edit_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'proxmox_reseller'.DIRECTORY_SEPARATOR);
        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        if (empty($vars)) {
            $vars = $this->formatRowMeta($module_row->meta ?? null);
        }
        $this->view->set('vars', (object) $vars);

        return $this->view->fetch();
    }

    public function addModuleRow(array &$vars): array
    {
        $metaFields = ['name', 'host', 'api_key', 'verify_ssl'];
        $encryptedFields = ['api_key'];

        $vars['host'] = $this->tryNormalizeHost((string) ($vars['host'] ?? ''));
        $vars['verify_ssl'] = ! empty($vars['verify_ssl']) ? '1' : '0';

        $this->Input->setRules($this->getRowRules($vars));
        if ($this->Input->validates($vars)) {
            $this->verifyConnection($vars['host'], (string) $vars['api_key'], $vars['verify_ssl'] === '1');
            $meta = [];
            foreach ($vars as $key => $value) {
                if (in_array($key, $metaFields, true)) {
                    $meta[] = [
                        'key' => $key,
                        'value' => $value,
                        'encrypted' => in_array($key, $encryptedFields, true) ? 1 : 0,
                    ];
                }
            }

            return $meta;
        }

        return [];
    }

    public function editModuleRow($module_row, array &$vars): array
    {
        $metaFields = ['name', 'host', 'api_key', 'verify_ssl'];
        $encryptedFields = ['api_key'];

        $vars['host'] = $this->tryNormalizeHost((string) ($vars['host'] ?? ''));
        $vars['verify_ssl'] = ! empty($vars['verify_ssl']) ? '1' : '0';

        if (empty($vars['api_key']) && isset($module_row->meta->api_key)) {
            $vars['api_key'] = (string) $module_row->meta->api_key;
        }

        $this->Input->setRules($this->getRowRules($vars));
        if ($this->Input->validates($vars)) {
            $this->verifyConnection($vars['host'], (string) $vars['api_key'], $vars['verify_ssl'] === '1');
            $meta = [];
            foreach ($vars as $key => $value) {
                if (in_array($key, $metaFields, true)) {
                    $meta[] = [
                        'key' => $key,
                        'value' => $value,
                        'encrypted' => in_array($key, $encryptedFields, true) ? 1 : 0,
                    ];
                }
            }

            return $meta;
        }

        return [];
    }

    public function deleteModuleRow($module_row): void
    {
        // Nothing external to delete
    }

    public function getPackageFields($vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields;

        $planLabel = $fields->label(Language::_('ProxmoxReseller.package_fields.plan', true), 'pmr_plan');
        $planLabel->attach(
            $fields->fieldText(
                'meta[plan]',
                $this->Html->ifSet($vars->meta['plan']),
                ['id' => 'pmr_plan']
            )
        );
        $fields->setField($planLabel);

        $cycleLabel = $fields->label(Language::_('ProxmoxReseller.package_fields.billing_cycle', true), 'pmr_billing_cycle');
        $cycleLabel->attach(
            $fields->fieldSelect(
                'meta[billing_cycle]',
                [
                    'monthly' => 'Monthly',
                    'quarterly' => 'Quarterly',
                    'semiannual' => 'Semiannual',
                    'annual' => 'Annual',
                    'biennial' => 'Biennial',
                ],
                $this->Html->ifSet($vars->meta['billing_cycle'], 'monthly'),
                ['id' => 'pmr_billing_cycle']
            )
        );
        $fields->setField($cycleLabel);

        $modeLabel = $fields->label(Language::_('ProxmoxReseller.package_fields.mode', true), 'pmr_mode');
        $modeLabel->attach(
            $fields->fieldSelect(
                'meta[mode]',
                [
                    'auto' => 'Auto (detect from reseller tier)',
                    'api_only' => 'API-Only (no custom panel / SSO)',
                    'custom_panel' => 'Custom Panel Tier (client auto-create + SSO)',
                ],
                $this->Html->ifSet($vars->meta['mode'], 'auto'),
                ['id' => 'pmr_mode']
            )
        );
        $fields->setField($modeLabel);

        return $fields;
    }

    public function addPackage(?array $vars = null): array
    {
        $meta = [];
        $this->Input->setRules($this->getPackageRules($vars));
        if ($this->Input->validates($vars)) {
            $meta[] = ['key' => 'plan', 'value' => trim((string) ($vars['meta']['plan'] ?? '')), 'encrypted' => 0];
            $meta[] = ['key' => 'billing_cycle', 'value' => (string) ($vars['meta']['billing_cycle'] ?? 'monthly'), 'encrypted' => 0];
            $meta[] = ['key' => 'mode', 'value' => (string) ($vars['meta']['mode'] ?? 'auto'), 'encrypted' => 0];
        }

        return $meta;
    }

    public function editPackage($package, ?array $vars = null): array
    {
        return $this->addPackage($vars);
    }

    public function getAdminAddFields($package, $vars = null): ModuleFields
    {
        return $this->getServiceFields($vars);
    }

    public function getClientAddFields($package, $vars = null): ModuleFields
    {
        return $this->getServiceFields($vars);
    }

    public function getAdminEditFields($package, $vars = null): ModuleFields
    {
        return $this->getServiceFields($vars);
    }

    private function getServiceFields($vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields;

        $hostnameLabel = $fields->label(Language::_('ProxmoxReseller.service_field.hostname', true), 'pmr_hostname');
        $hostnameLabel->attach(
            $fields->fieldText(
                'pmr_hostname',
                $this->Html->ifSet($vars->pmr_hostname),
                ['id' => 'pmr_hostname']
            )
        );
        $fields->setField($hostnameLabel);

        return $fields;
    }

    public function addService(
        $package,
        ?array $vars = null,
        $parent_package = null,
        $parent_service = null,
        $status = 'pending'
    ): array {
        $row = $this->getModuleRow();
        if (! $row) {
            $this->Input->setErrors(['module_row' => ['missing' => Language::_('ProxmoxReseller.error.host.empty', true)]]);

            return [];
        }

        $hostname = trim((string) ($vars['pmr_hostname'] ?? ''));
        if ($hostname === '') {
            $hostname = 'vps-'.bin2hex(random_bytes(3));
        }

        $plan = trim((string) ($package->meta->plan ?? ''));
        $cycle = (string) ($package->meta->billing_cycle ?? 'monthly');
        $externalId = 'blesta-'.($vars['client_id'] ?? '0').'-'.time().'-'.bin2hex(random_bytes(3));
        $idempotencyKey = 'blesta-create-'.($vars['client_id'] ?? '0').'-'.md5($hostname.$plan.($vars['invoice_id'] ?? ''));

        $clientEmail = '';
        $clientName = '';
        if (! empty($vars['client_id']) && class_exists('Clients')) {
            Loader::loadModels($this, ['Clients']);
            $client = $this->Clients->get((int) $vars['client_id']);
            if ($client) {
                $clientEmail = (string) ($client->email ?? '');
                $clientName = trim(((string) ($client->first_name ?? '')).' '.((string) ($client->last_name ?? '')));
            }
        }

        $mode = strtolower(trim((string) ($package->meta->mode ?? 'auto')));
        $isApiOnly = $mode === 'api_only';

        $payload = [
            'billing_cycle' => $cycle,
            'name' => $hostname,
            'hostname' => $hostname,
            'external_id' => $externalId,
            'idempotency_key' => $idempotencyKey,
        ];
        if (! $isApiOnly) {
            $payload['client_email'] = $clientEmail;
            $payload['client_name'] = $clientName;
            $payload['auto_create_client'] = $clientEmail !== '';
            $payload['send_welcome_email'] = $clientEmail !== '';
            $payload['notify_client'] = true;
        }
        if (preg_match('/^[a-f0-9-]{36}\z/i', $plan) === 1) {
            $payload['plan_uuid'] = $plan;
        } else {
            $payload['plan_slug'] = $plan;
        }

        if (($vars['use_module'] ?? 'true') === 'true') {
            try {
                $res = $this->apiCall($row, 'POST', '/vms', $payload);
                $data = is_array($res['data'] ?? null) ? $res['data'] : [];
                $vmUuid = (string) ($data['uuid'] ?? '');
                $ipv4 = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
                $username = (string) ($data['login_username'] ?? 'root');
                $rootPassword = (string) ($data['root_password'] ?? '');
                $customPanelEligible = $mode !== 'api_only' && ! empty($data['custom_panel_eligible']);
                $clientObj = is_array($data['client'] ?? null) ? $data['client'] : [];
                $panelHost = $this->tryNormalizeHost((string) ($row->meta->host ?? ''));
                $rawPortalUrl = trim((string) ($data['portal_url'] ?? $clientObj['portal_url'] ?? ''));
                $portalUrl = ($customPanelEligible && $this->isCustomPortalUrl($panelHost, $rawPortalUrl)) ? $rawPortalUrl : '';
                $panelClientUuid = $customPanelEligible ? (string) ($clientObj['uuid'] ?? $data['client_uuid'] ?? '') : '';
                $panelClientEmail = $customPanelEligible ? (string) ($clientObj['email'] ?? $data['client_email'] ?? $clientEmail) : '';
                $panelClientPassword = $customPanelEligible ? (string) ($clientObj['generated_password'] ?? '') : '';

                return [
                    ['key' => 'pmr_vm_uuid', 'value' => $vmUuid, 'encrypted' => 0],
                    ['key' => 'pmr_hostname', 'value' => $hostname, 'encrypted' => 0],
                    ['key' => 'pmr_external_id', 'value' => $externalId, 'encrypted' => 0],
                    ['key' => 'pmr_ip', 'value' => $ipv4, 'encrypted' => 0],
                    ['key' => 'pmr_username', 'value' => $username, 'encrypted' => 0],
                    ['key' => 'pmr_password', 'value' => $rootPassword, 'encrypted' => 1],
                    ['key' => 'pmr_custom_panel_eligible', 'value' => $customPanelEligible ? '1' : '0', 'encrypted' => 0],
                    ['key' => 'pmr_portal_url', 'value' => $portalUrl, 'encrypted' => 0],
                    ['key' => 'pmr_client_uuid', 'value' => $panelClientUuid, 'encrypted' => 0],
                    ['key' => 'pmr_client_email', 'value' => $panelClientEmail, 'encrypted' => 0],
                    ['key' => 'pmr_client_password', 'value' => $panelClientPassword, 'encrypted' => 1],
                ];
            } catch (Throwable $e) {
                $this->Input->setErrors(['api' => ['error' => $e->getMessage()]]);

                return [];
            }
        }

        return [
            ['key' => 'pmr_hostname', 'value' => $hostname, 'encrypted' => 0],
        ];
    }

    public function editService($package, $service, ?array $vars = null, $parent_package = null, $parent_service = null): array
    {
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $hostname = trim((string) ($vars['pmr_hostname'] ?? ($fields->pmr_hostname ?? '')));

        return [
            ['key' => 'pmr_vm_uuid', 'value' => (string) ($fields->pmr_vm_uuid ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_hostname', 'value' => $hostname, 'encrypted' => 0],
            ['key' => 'pmr_external_id', 'value' => (string) ($fields->pmr_external_id ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_ip', 'value' => (string) ($fields->pmr_ip ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_username', 'value' => (string) ($fields->pmr_username ?? 'root'), 'encrypted' => 0],
            ['key' => 'pmr_password', 'value' => (string) ($fields->pmr_password ?? ''), 'encrypted' => 1],
            ['key' => 'pmr_custom_panel_eligible', 'value' => (string) ($fields->pmr_custom_panel_eligible ?? '0'), 'encrypted' => 0],
            ['key' => 'pmr_portal_url', 'value' => (string) ($fields->pmr_portal_url ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_client_uuid', 'value' => (string) ($fields->pmr_client_uuid ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_client_email', 'value' => (string) ($fields->pmr_client_email ?? ''), 'encrypted' => 0],
            ['key' => 'pmr_client_password', 'value' => (string) ($fields->pmr_client_password ?? ''), 'encrypted' => 1],
        ];
    }

    public function changeServicePackage($package_from, $package_to, $service, $parent_package = null, $parent_service = null): ?array
    {
        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        $plan = trim((string) ($package_to->meta->plan ?? ''));
        if ($row && $uuid !== '' && $plan !== '') {
            try {
                $body = preg_match('/^[a-f0-9-]{36}\z/i', $plan) === 1
                    ? ['plan_uuid' => $plan]
                    : ['plan_slug' => $plan];
                $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/resize', $body);
            } catch (Throwable $e) {
                $this->Input->setErrors(['api' => ['error' => $e->getMessage()]]);
            }
        }

        return null;
    }

    public function suspendService($package, $service, $parent_package = null, $parent_service = null): ?array
    {
        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        if ($row && $uuid !== '') {
            try {
                $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/suspend', ['reason' => 'Suspended by Blesta']);
            } catch (Throwable $e) {
                $this->Input->setErrors(['api' => ['error' => $e->getMessage()]]);
            }
        }

        return null;
    }

    public function unsuspendService($package, $service, $parent_package = null, $parent_service = null): ?array
    {
        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        if ($row && $uuid !== '') {
            try {
                $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/unsuspend', ['start_vm' => true]);
            } catch (Throwable $e) {
                $this->Input->setErrors(['api' => ['error' => $e->getMessage()]]);
            }
        }

        return null;
    }

    public function cancelService($package, $service, $parent_package = null, $parent_service = null): ?array
    {
        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        if ($row && $uuid !== '') {
            try {
                $this->apiCall($row, 'DELETE', '/vms/'.rawurlencode($uuid));
            } catch (Throwable $e) {
                $this->Input->setErrors(['api' => ['error' => $e->getMessage()]]);
            }
        }

        return null;
    }

    public function renewService($package, $service, $parent_package = null, $parent_service = null): ?array
    {
        return null;
    }

    public function tabClientManage($package, $service, ?array $get = null, ?array $post = null, ?array $files = null): string
    {
        $this->view = new View('tab_client_manage', 'default');
        $this->view->setDefaultView('components'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'proxmox_reseller'.DIRECTORY_SEPARATOR);
        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        $error = null;
        $resetMessage = null;
        $panelHost = $row ? $this->tryNormalizeHost((string) ($row->meta->host ?? '')) : '';
        $storedPortalUrl = trim((string) ($fields->pmr_portal_url ?? ''));
        $info = [
            'status' => 'unknown',
            'hostname' => (string) ($fields->pmr_hostname ?? ''),
            'ip_address' => (string) ($fields->pmr_ip ?? ''),
            'ipv6_address' => '',
            'login_username' => (string) ($fields->pmr_username ?? 'root'),
            'root_password' => (string) ($fields->pmr_password ?? ''),
            'ssh_command' => '',
            'custom_panel_eligible' => false,
            'portal_url' => ($panelHost !== '' && $this->isCustomPortalUrl($panelHost, $storedPortalUrl)) ? $storedPortalUrl : '',
            'panel_email' => (string) ($fields->pmr_client_email ?? ''),
            'panel_password' => (string) ($fields->pmr_client_password ?? ''),
            'sso_url' => '',
        ];

        // Inline Reset Panel Password action on the Manage tab
        if (! empty($post['action']) && $post['action'] === 'reset_panel_password' && $row && $uuid !== '') {
            try {
                $fallbackEmail = $info['panel_email'];
                $fallbackName = '';
                if ($fallbackEmail === '' && ! empty($service->client_id) && class_exists('Clients')) {
                    Loader::loadModels($this, ['Clients']);
                    $cl = $this->Clients->get((int) $service->client_id);
                    if ($cl) {
                        $fallbackEmail = (string) ($cl->email ?? '');
                        $fallbackName = trim(((string) ($cl->first_name ?? '')).' '.((string) ($cl->last_name ?? '')));
                    }
                }
                $rst = $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/client-password/reset', [
                    'mode' => 'generate',
                    'send_email' => true,
                    'client_email' => $fallbackEmail,
                    'client_name' => $fallbackName,
                ]);
                $rd = is_array($rst['data'] ?? null) ? $rst['data'] : [];
                if (! empty($rd['email'])) {
                    $info['panel_email'] = (string) $rd['email'];
                }
                if (! empty($rd['generated_password'])) {
                    $info['panel_password'] = (string) $rd['generated_password'];
                }
                $rawResetPortal = trim((string) ($rd['portal_url'] ?? ''));
                if ($this->isCustomPortalUrl($panelHost, $rawResetPortal)) {
                    $info['portal_url'] = $rawResetPortal;
                }
                $this->persistServicePortalFields($service, $fields, [
                    'pmr_portal_url' => $info['portal_url'],
                    'pmr_client_uuid' => (string) ($rd['client_uuid'] ?? ($fields->pmr_client_uuid ?? '')),
                    'pmr_client_email' => $info['panel_email'],
                    'pmr_client_password' => $info['panel_password'],
                ]);
                $resetMessage = 'A new Custom VPS Panel password has been generated and active panel sessions were signed out.';
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if ($row && $uuid !== '') {
            try {
                try {
                    $creds = $this->apiCall($row, 'GET', '/vms/'.rawurlencode($uuid).'/credentials');
                    $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
                } catch (Throwable) {
                    $vm = $this->apiCall($row, 'GET', '/vms/'.rawurlencode($uuid));
                    $data = is_array($vm['data'] ?? null) ? $vm['data'] : [];
                }
                $info['status'] = (string) ($data['status'] ?? 'unknown');
                $info['hostname'] = (string) ($data['hostname'] ?? $info['hostname']);
                $info['ip_address'] = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
                $info['ipv6_address'] = (string) ($data['primary_ipv6'] ?? '');
                $info['login_username'] = (string) ($data['login_username'] ?? 'root');
                $info['root_password'] = (string) ($data['root_password'] ?? $info['root_password']);
                $info['ssh_command'] = (string) ($data['ssh_command'] ?? ($info['ip_address'] !== '' ? 'ssh '.$info['login_username'].'@'.$info['ip_address'] : ''));
                $info['ip_allocation_note'] = (string) ($data['ip_allocation_note'] ?? ($info['ip_address'] === '' ? Language::_('ProxmoxReseller.error.ip_pending', true) : ''));
                $mode = strtolower(trim((string) ($package->meta->mode ?? 'auto')));
                $info['custom_panel_eligible'] = $mode !== 'api_only' && ! empty($data['custom_panel_eligible']);

                if ($info['custom_panel_eligible']) {
                    $rawPortal = trim((string) ($data['portal_url'] ?? ''));
                    $info['portal_url'] = $this->isCustomPortalUrl($panelHost, $rawPortal) ? $rawPortal : '';
                    if (! empty($data['client_email'])) {
                        $info['panel_email'] = (string) $data['client_email'];
                    }
                    if ($info['portal_url'] !== '') {
                        try {
                            $sso = $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/sso-link', ['for_client' => true]);
                            $url = (string) ($sso['data']['url'] ?? '');
                            if ($this->isCustomPortalUrl($panelHost, $url)) {
                                $info['sso_url'] = $url;
                            }
                        } catch (Throwable) {
                            $info['sso_url'] = '';
                        }
                    }
                } else {
                    $info['portal_url'] = '';
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $this->view->set('service_id', (int) ($service->id ?? 0));
        $this->view->set('info', (object) $info);
        $this->view->set('reset_message', $resetMessage);
        $this->view->set('error', $error);

        return $this->view->fetch();
    }

    public function tabClientActions($package, $service, ?array $get = null, ?array $post = null, ?array $files = null): string
    {
        $this->view = new View('tab_client_actions', 'default');
        $this->view->setDefaultView('components'.DIRECTORY_SEPARATOR.'modules'.DIRECTORY_SEPARATOR.'proxmox_reseller'.DIRECTORY_SEPARATOR);
        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow();
        $fields = $this->serviceFieldsToObject($service->fields ?? []);
        $uuid = (string) ($fields->pmr_vm_uuid ?? '');
        $message = null;
        $error = null;

        if (! empty($post['action']) && $row && $uuid !== '') {
            $action = (string) $post['action'];
            try {
                if (in_array($action, ['start', 'reboot', 'shutdown', 'stop'], true)) {
                    $this->apiCall($row, 'POST', '/vms/'.rawurlencode($uuid).'/power', ['action' => $action]);
                    $message = 'Power action "'.$action.'" sent successfully.';
                } elseif ($action === 'sync_ip') {
                    $creds = $this->apiCall($row, 'GET', '/vms/'.rawurlencode($uuid).'/credentials');
                    $data = is_array($creds['data'] ?? null) ? $creds['data'] : [];
                    $ip = (string) ($data['primary_ipv4'] ?? $data['ip_address'] ?? '');
                    if ($ip === '') {
                        $message = Language::_('ProxmoxReseller.error.ip_pending', true);
                    } else {
                        $message = 'Assigned IP address: '.$ip;
                        if (class_exists('Services') && ! empty($service->id)) {
                            try {
                                Loader::loadModels($this, ['Services']);
                                $this->Services->edit((int) $service->id, [
                                    'use_module' => 'false',
                                    'pmr_ip' => $ip,
                                    'pmr_username' => (string) ($data['login_username'] ?? ($fields->pmr_username ?? 'root')),
                                    'pmr_password' => (string) ($data['root_password'] ?? ($fields->pmr_password ?? '')),
                                    'pmr_custom_panel_eligible' => ! empty($data['custom_panel_eligible']) ? '1' : '0',
                                ], true);
                            } catch (Throwable) {
                                // Non-fatal: live credentials are still displayed on Manage tab.
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $this->view->set('service_id', (int) ($service->id ?? 0));
        $this->view->set('message', $message);
        $this->view->set('error', $error);

        return $this->view->fetch();
    }

    /** @return array<string, mixed> */
    private function getRowRules(array &$vars): array
    {
        return [
            'name' => ['valid' => ['rule' => 'isEmpty', 'negate' => true, 'message' => 'Enter a label for this panel server.']],
            'host' => ['valid' => ['rule' => [[$this, 'validateHost']], 'message' => Language::_('ProxmoxReseller.error.host.empty', true)]],
            'api_key' => ['valid' => ['rule' => 'isEmpty', 'negate' => true, 'message' => Language::_('ProxmoxReseller.error.api_key.empty', true)]],
        ];
    }

    /** @return array<string, mixed> */
    private function getPackageRules(?array $vars): array
    {
        return [
            'meta[plan]' => ['empty' => ['rule' => 'isEmpty', 'negate' => true, 'message' => Language::_('ProxmoxReseller.error.plan.empty', true)]],
        ];
    }

    public function validateHost(string $host): bool
    {
        return preg_match('/^[a-zA-Z0-9.-]+(?::[0-9]{1,5})?\z/', $host) === 1;
    }

    private function isCustomPortalUrl(string $panelHost, string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || stripos($trimmed, 'https://') !== 0) {
            return false;
        }
        $normalizedMain = strtolower((string) preg_replace('/:\d+\z/', '', $panelHost));
        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        $path = (string) parse_url($trimmed, PHP_URL_PATH);
        if ($host === '' || ($normalizedMain !== '' && $host === $normalizedMain)) {
            return false;
        }

        return ! str_starts_with($path, '/extensions/proxmox-manager-reseller/portal/preview');
    }

    /** @param array<string, string> $updates */
    private function persistServicePortalFields($service, object $fields, array $updates): void
    {
        if (! class_exists('Services') || empty($service->id)) {
            return;
        }
        try {
            Loader::loadModels($this, ['Services']);
            $payload = array_merge([
                'use_module' => 'false',
                'pmr_vm_uuid' => (string) ($fields->pmr_vm_uuid ?? ''),
                'pmr_hostname' => (string) ($fields->pmr_hostname ?? ''),
                'pmr_external_id' => (string) ($fields->pmr_external_id ?? ''),
                'pmr_ip' => (string) ($fields->pmr_ip ?? ''),
                'pmr_username' => (string) ($fields->pmr_username ?? 'root'),
                'pmr_password' => (string) ($fields->pmr_password ?? ''),
                'pmr_custom_panel_eligible' => (string) ($fields->pmr_custom_panel_eligible ?? '1'),
            ], $updates);
            $this->Services->edit((int) $service->id, $payload, true);
        } catch (Throwable) {
            // Non-fatal: updated credentials remain visible in the current response.
        }
    }

    private function tryNormalizeHost(string $raw): string
    {
        $host = trim($raw);
        $host = (string) preg_replace('#^https?://#i', '', $host);

        return rtrim(explode('/', $host)[0] ?? '', '/');
    }

    /** @return array<string, string> */
    private function formatRowMeta($meta): array
    {
        $result = [];
        if (is_object($meta)) {
            foreach (get_object_vars($meta) as $k => $v) {
                $result[$k] = (string) $v;
            }
        }

        return $result;
    }

    private function verifyConnection(string $host, string $apiKey, bool $verifySsl): void
    {
        try {
            $this->rawRequest($host, $apiKey, $verifySsl, 'GET', '/me');
        } catch (Throwable $e) {
            $this->Input->setErrors(['api_key' => ['connection' => $e->getMessage()]]);
        }
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function apiCall($row, string $method, string $path, ?array $body = null): array
    {
        $host = $this->tryNormalizeHost((string) ($row->meta->host ?? ''));
        $apiKey = (string) ($row->meta->api_key ?? '');
        $verifySsl = ((string) ($row->meta->verify_ssl ?? '1')) !== '0';

        return $this->rawRequest($host, $apiKey, $verifySsl, $method, $path, $body);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function rawRequest(string $host, string $apiKey, bool $verifySsl, string $method, string $path, ?array $body = null): array
    {
        if (! $this->validateHost($host)) {
            throw new RuntimeException(Language::_('ProxmoxReseller.error.host.empty', true));
        }
        $url = "https://{$host}/extensions/proxmox-manager-reseller/api/reseller/v1{$path}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer '.trim($apiKey),
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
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
            throw new RuntimeException($msg.($addUrl !== '' ? " Add credits: {$addUrl}" : ''));
        }
        if ($code < 200 || $code >= 300) {
            $msg = is_array($json) ? (string) ($json['message'] ?? $json['error'] ?? "API HTTP {$code}") : "API HTTP {$code}";
            throw new RuntimeException($msg);
        }

        return is_array($json) ? $json : [];
    }
}
