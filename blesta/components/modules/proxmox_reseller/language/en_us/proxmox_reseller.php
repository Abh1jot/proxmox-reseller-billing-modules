<?php

$lang['ProxmoxReseller.name'] = 'Proxmox Manager Reseller';
$lang['ProxmoxReseller.description'] = 'Provision and manage approved Proxmox VPS plans via the scoped pmr_ Reseller API.';
$lang['ProxmoxReseller.module_row'] = 'Panel Server';
$lang['ProxmoxReseller.module_row_plural'] = 'Panel Servers';
$lang['ProxmoxReseller.module_group'] = 'Panel Server Group';

$lang['ProxmoxReseller.add_module_row'] = 'Add Panel Server';
$lang['ProxmoxReseller.manage.module_rows_title'] = 'Panel Servers';
$lang['ProxmoxReseller.manage.module_rows_heading.name'] = 'Label';
$lang['ProxmoxReseller.manage.module_rows_heading.host'] = 'Panel Hostname';
$lang['ProxmoxReseller.manage.module_rows_heading.options'] = 'Options';
$lang['ProxmoxReseller.manage.module_rows.edit'] = 'Edit';
$lang['ProxmoxReseller.manage.module_rows.delete'] = 'Delete';
$lang['ProxmoxReseller.manage.module_rows.confirm_delete'] = 'Remove this panel server?';
$lang['ProxmoxReseller.manage.module_rows_no_results'] = 'No panel servers configured yet.';

$lang['ProxmoxReseller.add_row.box_title'] = 'Add Proxmox Manager Reseller Panel';
$lang['ProxmoxReseller.edit_row.box_title'] = 'Edit Proxmox Manager Reseller Panel';
$lang['ProxmoxReseller.row_meta.name'] = 'Label';
$lang['ProxmoxReseller.row_meta.host'] = 'Panel Hostname (e.g. panel.example.com)';
$lang['ProxmoxReseller.row_meta.api_key'] = 'Reseller API Key (pmr_...)';
$lang['ProxmoxReseller.row_meta.verify_ssl'] = 'Verify TLS Certificate';
$lang['ProxmoxReseller.add_row.add_btn'] = 'Save Panel Server';
$lang['ProxmoxReseller.edit_row.edit_btn'] = 'Update Panel Server';

$lang['ProxmoxReseller.package_fields.plan'] = 'Approved Plan Slug or UUID';
$lang['ProxmoxReseller.package_fields.billing_cycle'] = 'Billing Cycle';
$lang['ProxmoxReseller.package_fields.mode'] = 'Integration Mode';

$lang['ProxmoxReseller.service_field.hostname'] = 'Hostname / Server Name';

$lang['ProxmoxReseller.tab_client_manage'] = 'VPS Credentials';
$lang['ProxmoxReseller.tab_client_actions'] = 'Power & Sync IP';

$lang['ProxmoxReseller.error.host.empty'] = 'Enter a valid panel hostname (e.g. panel.example.com).';
$lang['ProxmoxReseller.error.api_key.empty'] = 'Enter a valid scoped pmr_ reseller API key.';
$lang['ProxmoxReseller.error.plan.empty'] = 'Specify an admin-approved resell plan slug or UUID.';
$lang['ProxmoxReseller.error.api'] = 'Proxmox Manager Reseller API error.';
$lang['ProxmoxReseller.error.ip_pending'] = 'IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team.';
