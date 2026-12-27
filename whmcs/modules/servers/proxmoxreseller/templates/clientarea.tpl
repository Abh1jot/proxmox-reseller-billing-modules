<div class="panel panel-default">
    <div class="panel-heading" style="display:flex;justify-content:space-between;align-items:center;">
        <strong>VPS Management</strong>
        {if !$error && $status}
            <div style="display:flex;gap:6px;align-items:center;">
                <span class="label label-{if $custom_panel_eligible}primary{else}default{/if}">
                    {if $custom_panel_eligible}Custom Panel Tier{else}Standard Reseller Tier{/if}
                </span>
                <span class="label label-{if $status == 'running'}success{elseif $status == 'suspended'}danger{else}default{/if}" style="text-transform:uppercase;">
                    {$status|escape:'html'}
                </span>
            </div>
        {/if}
    </div>
    <div class="panel-body">
        {if $error}
            <div class="alert alert-danger">{$error|escape:'html'}</div>
        {else}
            {if !$ip_address}
                <div class="alert alert-warning">
                    <strong>IP Allocation Pending:</strong>
                    {if $ip_allocation_note}
                        {$ip_allocation_note|escape:'html'}
                    {else}
                        IP address is pending manual assignment and will be assigned within <strong>24–48 hours</strong>. If it is not assigned after 48 hours, please contact the support team.
                    {/if}
                    <div style="margin-top:4px;font-size:12px;">Click <em>Sync Assigned IP</em> below or reopen this page later — automatic webhook updates are also supported.</div>
                </div>
            {/if}

            <table class="table table-bordered table-striped" style="margin-bottom:14px;">
                <tbody>
                    <tr>
                        <th style="width:180px;">Hostname</th>
                        <td><code>{$hostname|escape:'html'}</code></td>
                    </tr>
                    <tr>
                        <th>Primary IPv4</th>
                        <td>
                            {if $ip_address}
                                <code>{$ip_address|escape:'html'}</code>
                            {else}
                                <span class="text-warning">Pending (up to 24 to 48 hours)</span>
                            {/if}
                        </td>
                    </tr>
                    {if $ipv6_address}
                        <tr>
                            <th>Primary IPv6</th>
                            <td><code>{$ipv6_address|escape:'html'}</code></td>
                        </tr>
                    {/if}
                    <tr>
                        <th>Username</th>
                        <td><code>{$login_username|escape:'html'}</code></td>
                    </tr>
                    <tr>
                        <th>Root Password</th>
                        <td>
                            {if $root_password}
                                <code id="pmr-pw-{$service_id|escape:'html'}" data-masked="1" data-value="{$root_password|escape:'html'}">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</code>
                                <button
                                    type="button"
                                    class="btn btn-default btn-xs"
                                    style="margin-left:8px;"
                                    onclick="var el=document.getElementById('pmr-pw-{$service_id|escape:'html'}'); if(el.getAttribute('data-masked')==='1'){el.textContent=el.getAttribute('data-value');el.setAttribute('data-masked','0');this.textContent='Hide';}else{el.innerHTML='&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;';el.setAttribute('data-masked','1');this.textContent='Show';}"
                                >Show</button>
                            {else}
                                <span class="text-muted">Not available yet</span>
                            {/if}
                        </td>
                    </tr>
                    {if $ssh_command}
                        <tr>
                            <th>SSH Command</th>
                            <td><code>{$ssh_command|escape:'html'}</code></td>
                        </tr>
                    {/if}
                    {if $cpu_cores && $memory_mb && $disk_gb}
                        <tr>
                            <th>Specs</th>
                            <td>{$cpu_cores|escape:'html'} vCPU &middot; {$memory_mb|escape:'html'} MB RAM &middot; {$disk_gb|escape:'html'} GB Disk</td>
                        </tr>
                    {/if}
                </tbody>
            </table>

            {if $custom_panel_eligible}
                <div class="panel panel-info" style="margin-top:14px;">
                    <div class="panel-heading"><strong>Custom VPS Control Panel Login</strong></div>
                    <div class="panel-body">
                        {if $portal_url}
                            <table class="table table-bordered" style="margin-bottom:12px;">
                                <tbody>
                                    <tr>
                                        <th style="width:180px;">Panel URL</th>
                                        <td><a href="{$portal_url|escape:'html'}" target="_blank" rel="noopener noreferrer"><code>{$portal_url|escape:'html'}</code></a></td>
                                    </tr>
                                    <tr>
                                        <th>Login Email</th>
                                        <td><code>{if $panel_email}{$panel_email|escape:'html'}{else}Click Reset Panel Password to provision{/if}</code></td>
                                    </tr>
                                    <tr>
                                        <th>Login Password</th>
                                        <td>
                                            {if $panel_password}
                                                <code id="pmr-panel-pw-{$service_id|escape:'html'}" data-masked="1" data-value="{$panel_password|escape:'html'}">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</code>
                                                <button
                                                    type="button"
                                                    class="btn btn-default btn-xs"
                                                    style="margin-left:8px;"
                                                    onclick="var el=document.getElementById('pmr-panel-pw-{$service_id|escape:'html'}'); if(el.getAttribute('data-masked')==='1'){el.textContent=el.getAttribute('data-value');el.setAttribute('data-masked','0');this.textContent='Hide';}else{el.innerHTML='&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;';el.setAttribute('data-masked','1');this.textContent='Show';}"
                                                >Show</button>
                                            {else}
                                                <span class="text-muted">Not stored yet — click <em>Reset Panel Password</em> below</span>
                                            {/if}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                                {if $sso_url && $sso_url|substr:0:8 == 'https://'}
                                    <a href="{$sso_url|escape:'html'}" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                                        Open Custom Panel (SSO)
                                    </a>
                                {/if}
                                <a href="{$portal_url|escape:'html'}" target="_blank" rel="noopener noreferrer" class="btn btn-default btn-sm">
                                    Panel Login Page
                                </a>
                                <a
                                    href="clientarea.php?action=productdetails&amp;id={$service_id|escape:'url'}&amp;modop=custom&amp;a=ResetPanelPassword"
                                    class="btn btn-warning btn-sm"
                                    onclick="return confirm('Generate a new password for your Custom VPS Panel account? Active panel sessions will be signed out.');"
                                >Reset Panel Password</a>
                            </div>
                        {else}
                            <div class="alert alert-warning" style="margin-bottom:0;">
                                Your provider&apos;s custom VPS panel domain is not active yet. Ask your provider to add and verify their custom domain under <strong>Reseller Hub &rarr; Custom Panel &amp; Domains</strong>.
                            </div>
                        {/if}
                    </div>
                </div>
            {/if}

            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape:'url'}&amp;modop=custom&amp;a=StartVm" class="btn btn-success btn-sm">Start</a>
                <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape:'url'}&amp;modop=custom&amp;a=RebootVm" class="btn btn-warning btn-sm">Reboot</a>
                <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape:'url'}&amp;modop=custom&amp;a=ShutdownVm" class="btn btn-default btn-sm">Shutdown</a>
                <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape:'url'}&amp;modop=custom&amp;a=SyncIp" class="btn btn-info btn-sm">Sync Assigned IP</a>
            </div>
        {/if}
    </div>
</div>
