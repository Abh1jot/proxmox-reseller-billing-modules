<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <h3 class="text-base font-semibold">VPS Connection Details</h3>
        <span class="rounded border px-2 py-0.5 text-xs font-medium">
            {{ !empty($customPanelEligible) ? 'Custom Panel Tier' : 'Standard Reseller Tier' }}
        </span>
    </div>

    @if(!empty($errorMessage))
        <div class="rounded border border-red-500/40 bg-red-500/10 p-3 text-sm text-red-400">
            {{ $errorMessage }}
        </div>
    @endif

    @if(empty($ipAddress))
        <div class="rounded border border-amber-500/40 bg-amber-500/10 p-3 text-sm text-amber-300">
            <strong>Pending Manual IP Assignment:</strong>
            {{ $ipAllocationNote ?: 'IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team.' }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">Status</div>
            <div class="mt-0.5 font-semibold uppercase">{{ $vmStatus ?: 'provisioned' }}</div>
        </div>
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">IPv4 / IPv6 Address</div>
            <div class="mt-0.5 font-mono text-sm">
                {{ $ipAddress ?: 'Pending (24–48 hours)' }}
            </div>
        </div>
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">SSH Username</div>
            <div class="mt-0.5 font-mono text-sm">{{ $loginUsername ?: 'root' }}</div>
        </div>
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">Root Password</div>
            <div class="mt-0.5 flex items-center gap-2 font-mono text-sm">
                @if($rootPassword !== '')
                    <span id="pmr-root-pw-{{ $service->id }}" data-masked="1" data-value="{{ $rootPassword }}">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                    <button
                        type="button"
                        class="rounded border border-neutral/30 px-2 py-0.5 text-xs hover:bg-neutral/10"
                        onclick="var el=document.getElementById('pmr-root-pw-{{ $service->id }}');if(el.getAttribute('data-masked')==='1'){el.textContent=el.getAttribute('data-value');el.setAttribute('data-masked','0');this.textContent='Hide';}else{el.innerHTML='&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;';el.setAttribute('data-masked','1');this.textContent='Show';}"
                    >Show</button>
                @else
                    <span class="opacity-70">Unavailable</span>
                @endif
            </div>
        </div>
    </div>

    @if(!empty($sshCommand))
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">SSH Command</div>
            <code class="mt-1 block font-mono text-xs">{{ $sshCommand }}</code>
        </div>
    @endif

    @if(!empty($customPanelEligible))
        <div class="rounded border border-primary/30 bg-primary/5 p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h4 class="text-sm font-semibold">Custom VPS Control Panel Login</h4>
                    <p class="text-xs opacity-75">Manage power, console, reinstall, and snapshots on your provider&apos;s white-label VPS panel.</p>
                </div>
                @if(!empty($portalUrl))
                    <a href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer" class="text-xs font-mono underline">
                        {{ $portalUrl }}
                    </a>
                @endif
            </div>

            @if(!empty($portalUrl))
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                    <div class="rounded border border-neutral/20 p-3">
                        <div class="text-xs opacity-70">Panel Login Email</div>
                        <div class="mt-0.5 font-mono text-sm">{{ !empty($panelEmail) ? $panelEmail : 'Click Reset Panel Password to provision' }}</div>
                    </div>
                    <div class="rounded border border-neutral/20 p-3">
                        <div class="text-xs opacity-70">Panel Login Password</div>
                        <div class="mt-0.5 flex items-center gap-2 font-mono text-sm">
                            @if(!empty($panelPassword))
                                <span id="pmr-panel-pw-{{ $service->id }}" data-masked="1" data-value="{{ $panelPassword }}">&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                                <button
                                    type="button"
                                    class="rounded border border-neutral/30 px-2 py-0.5 text-xs hover:bg-neutral/10"
                                    onclick="var el=document.getElementById('pmr-panel-pw-{{ $service->id }}');if(el.getAttribute('data-masked')==='1'){el.textContent=el.getAttribute('data-value');el.setAttribute('data-masked','0');this.textContent='Hide';}else{el.innerHTML='&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;';el.setAttribute('data-masked','1');this.textContent='Show';}"
                                >Show</button>
                            @else
                                <span class="text-xs opacity-75">Not stored yet — click Reset Panel Password</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <button
                        type="button"
                        wire:click="goto('openControlPanel')"
                        class="inline-flex cursor-pointer items-center rounded bg-primary px-4 py-2 text-sm font-medium text-white"
                    >
                        Open Custom Panel (SSO)
                    </button>
                    <a
                        href="{{ $portalUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center rounded border border-neutral/30 px-4 py-2 text-sm font-medium"
                    >
                        Panel Login Page
                    </a>
                    <button
                        type="button"
                        wire:click="goto('resetPanelPassword')"
                        wire:confirm="Generate a new password for your Custom VPS Panel account? Active panel sessions will be signed out."
                        class="inline-flex cursor-pointer items-center rounded border border-amber-500/40 bg-amber-500/10 px-4 py-2 text-sm font-medium text-amber-300"
                    >
                        Reset Panel Password
                    </button>
                </div>
            @else
                <div class="rounded border border-amber-500/40 bg-amber-500/10 p-3 text-xs text-amber-300">
                    Your provider&apos;s custom VPS panel domain is not active yet. Ask your provider to add and verify their custom domain under <strong>Reseller Hub &rarr; Custom Panel &amp; Domains</strong>.
                </div>
            @endif
        </div>
    @endif
</div>
