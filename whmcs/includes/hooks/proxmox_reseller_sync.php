<?php

declare(strict_types=1);

/**
 * Optional WHMCS hook forwarding paid credit top-up invoices to Proxmox Manager's
 * HMAC-SHA256 verified billing webhook (`/extensions/proxmox-manager-reseller/internal/billing-webhook`).
 *
 * Place inside: includes/hooks/proxmox_reseller_sync.php
 */

if (! defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

add_hook('InvoicePaid', 1, function (array $vars): void {
    $panelUrl = rtrim((string) getenv('PM_PANEL_URL'), '/');
    $webhookSecret = (string) getenv('PM_WEBHOOK_SECRET');
    if ($panelUrl === '' || $webhookSecret === '' || stripos($panelUrl, 'https://') !== 0) {
        return;
    }

    $invoice = localAPI('GetInvoice', ['invoiceid' => (int) $vars['invoiceid']]);
    if (($invoice['result'] ?? '') !== 'success') {
        return;
    }

    $totalCents = (int) round(((float) ($invoice['total'] ?? 0)) * 100);
    if ($totalCents <= 0) {
        return;
    }

    $body = (string) json_encode([
        'external_id' => 'whmcs-client-'.($invoice['userid'] ?? ''),
        'tx_type' => 'topup',
        'amount_cents' => $totalCents,
        'provider' => 'whmcs',
        'external_tx_id' => 'whmcs-inv-'.($vars['invoiceid'] ?? ''),
        'description' => 'WHMCS Invoice #'.($vars['invoiceid'] ?? '').' paid',
    ]);
    $ts = (string) time();
    $sig = hash_hmac('sha256', $ts.'.'.$body, $webhookSecret);

    $ch = curl_init("{$panelUrl}/extensions/proxmox-manager-reseller/internal/billing-webhook");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-PM-Billing-Timestamp: '.$ts,
            'X-PM-Billing-Signature: '.$sig,
        ],
    ]);
    curl_exec($ch);
    curl_close($ch);
});
