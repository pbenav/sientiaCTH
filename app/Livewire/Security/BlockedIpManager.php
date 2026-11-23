<?php

namespace App\Livewire\Security;

use Livewire\Component;
use App\Models\FailedLoginAttempt;

/**
 * A Livewire component for managing blocked IP addresses.
 *
 * This component provides a list of currently blocked IP addresses and allows
 * administrators to unblock them.
 */
class BlockedIpManager extends Component
{
    /**
     * Render the component.
     *
     * @return \Illuminate\View\View
     */
    public function render()
    {
        // Obtener intentos de login fallidos con lockout activo
        // El bloqueo está activo si timestamp + lockout_time > now()
        $blockedIps = FailedLoginAttempt::where('lockout_time', '>', 0)
            ->whereRaw('DATE_ADD(timestamp, INTERVAL lockout_time SECOND) > NOW()')
            ->latest('timestamp')
            ->paginate(10);

        return view('livewire.security.blocked-ip-manager', [
            'blockedIps' => $blockedIps,
            'recentAttempts' => FailedLoginAttempt::latest('timestamp')->take(10)->get(),
        ]);
    }

    /**
     * Unblock an IP address.
     *
     * @param int $id
     * @return void
     */
    public function unblock(int $id): void
    {
        $attempt = FailedLoginAttempt::findOrFail($id);
        $ip = $attempt->ip_address;
        
        $loginSecurityService = app(\App\Services\LoginSecurityService::class);
        $loginSecurityService->unblockIp($ip);
        
        session()->flash('message', __('sweetalert.unblocked_ip_message') . " ($ip)");
    }

    /**
     * Unblock by direct IP address string.
     *
     * @param string $ip
     * @return void
     */
    public function unblockDirectIp(string $ip): void
    {
        $loginSecurityService = app(\App\Services\LoginSecurityService::class);
        $loginSecurityService->unblockIp($ip);

        session()->flash('message', __('sweetalert.unblocked_ip_message') . " ($ip)");
    }
}
