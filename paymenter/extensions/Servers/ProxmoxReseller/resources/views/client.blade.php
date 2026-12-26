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
            <div class="mt-0.5 font-mono text-sm">{{ $rootPassword !== '' ? $rootPassword : 'Unavailable' }}</div>
        </div>
    </div>

    @if(!empty($sshCommand))
        <div class="rounded border border-neutral/20 p-3">
            <div class="text-xs opacity-70">SSH Command</div>
            <code class="mt-1 block font-mono text-xs">{{ $sshCommand }}</code>
        </div>
    @endif

    @if(!empty($customPanelEligible) && !empty($ssoUrl) && str_starts_with($ssoUrl, 'https://'))
        <div class="pt-1">
            <a href="{{ $ssoUrl }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center rounded bg-primary px-4 py-2 text-sm font-medium text-white">
                Open VPS Control Panel (SSO)
            </a>
        </div>
    @endif
</div>
