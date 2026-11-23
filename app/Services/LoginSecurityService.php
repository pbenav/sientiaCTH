<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use App\Models\FailedLoginAttempt;
use Carbon\Carbon;

class LoginSecurityService
{
    /**
     * Check if the current IP is blocked.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function check(Request $request)
    {
        $ip = $request->ip();
        $code = (string) ($request->input('user_code') ?? '');

        $lastAttempt = FailedLoginAttempt::where('ip_address', $ip)->latest('timestamp')->first();

        if ($lastAttempt && $lastAttempt->lockout_time > 0 && Carbon::now()->lessThan(Carbon::parse($lastAttempt->timestamp)->addSeconds($lastAttempt->lockout_time))) {
            $remaining = Carbon::parse($lastAttempt->timestamp)->addSeconds($lastAttempt->lockout_time)->diffInSeconds(Carbon::now());
            throw ValidationException::withMessages([
                'email' => [trans('auth.throttle', ['seconds' => $remaining])],
            ])->status(429);
        }

        // Simple per-code throttle key to slow enumeration of codes
        if ($code !== '') {
            $codeKey = 'login-code-attempts:' . sha1($code);
            $codeAttempts = Cache::get($codeKey, 0);
            if ($codeAttempts > 10) {
                throw ValidationException::withMessages([
                    'user_code' => [__('Too many attempts for this code. Try again later.')],
                ])->status(429);
            }
        }
    }

    /**
     * Log a failed login attempt.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    public function logFailedAttempt(Request $request)
    {
        $ip = $request->ip();
        $code = (string) ($request->input('user_code') ?? '');
        $cacheKey = 'login-attempts:' . $ip;

        $attempts = Cache::get($cacheKey, 0);
        $attempts++;

        Cache::put($cacheKey, $attempts, config('security.login_delay.base') * config('security.login_delay.factor') * $attempts);

        if ($code !== '') {
            $codeKey = 'login-code-attempts:' . sha1($code);
            $codeAttempts = Cache::get($codeKey, 0) + 1;
            Cache::put($codeKey, $codeAttempts, 15 * 60); // 15 minutes window
        }

        if ($attempts > config('security.login_delay.max_attempts_before_hard_lock')) {
            $lockoutTime = config('security.login_delay.hard_lock_duration_in_hours') * 3600;
        } elseif ($attempts <= 3) {
            $lockoutTime = 0; // Permitir hasta 3 intentos sin bloqueo
        } else {
            $lockoutTime = config('security.login_delay.base') * (config('security.login_delay.factor') ** ($attempts - 4));
        }

        FailedLoginAttempt::create([
            'ip_address' => $ip,
            'timestamp' => Carbon::now(),
            'lockout_time' => $lockoutTime,
        ]);
    }

    /**
     * Clear per-code attempts on successful login.
     */
    public function clearAttemptsOnSuccess(Request $request): void
    {
        $ip = $request->ip();
        $code = (string) ($request->input('user_code') ?? '');
        Cache::forget('login-attempts:' . $ip);
        if ($code !== '') {
            Cache::forget('login-code-attempts:' . sha1($code));
        }
    }

    /**
     * Unblock an IP address completely.
     *
     * @param string $ip
     * @return void
     */
    public function unblockIp(string $ip): void
    {
        FailedLoginAttempt::where('ip_address', $ip)->delete();
        Cache::forget('login-attempts:' . $ip);
    }

    /**
     * Unblock a specific user by email and user_code.
     * Clears Fortify rate limiters, user code attempts and any lockout on user's known recent IPs.
     *
     * @param \App\Models\User $user
     * @return array Summary of unblocked elements
     */
    public function unblockUser(\App\Models\User $user): array
    {
        $cleared = [
            'email' => $user->email,
            'code_cleared' => false,
            'fortify_keys_cleared' => 0,
            'ips_unblocked' => [],
        ];

        // 1. Clear per-code throttling
        if (!empty($user->user_code)) {
            Cache::forget('login-code-attempts:' . sha1($user->user_code));
            $cleared['code_cleared'] = true;
        }

        // 2. Clear Fortify rate limiters for this user's email
        $limiter = app(\Illuminate\Cache\RateLimiter::class);
        $email = (string) $user->email;
        $limiter->clear('login:' . $email);

        // Find recent IP addresses associated with this user from their work events
        $userIps = \App\Models\Event::where('user_id', $user->id)
            ->whereNotNull('ip_address')
            ->distinct()
            ->latest('created_at')
            ->take(5)
            ->pluck('ip_address')
            ->toArray();

        // Also check if current request IP should be included
        $currentIp = request()->ip();
        if ($currentIp && !in_array($currentIp, $userIps)) {
            $userIps[] = $currentIp;
        }

        foreach ($userIps as $ip) {
            // Clear Fortify standard keys: email.ip and email|ip
            $limiter->clear('login:' . $email . $ip);
            $limiter->clear($email . '|' . $ip);
            $limiter->clear($email . $ip);
            $cleared['fortify_keys_cleared']++;

            // Clear IP-based lockout if active for this user's IP
            if ($this->isIpBlocked($ip)) {
                $this->unblockIp($ip);
                $cleared['ips_unblocked'][] = $ip;
            }
        }

        return $cleared;
    }

    /**
     * Check if an IP address is currently blocked.
     *
     * @param string $ip
     * @return bool
     */
    public function isIpBlocked(string $ip): bool
    {
        $lastAttempt = FailedLoginAttempt::where('ip_address', $ip)->latest('timestamp')->first();

        return (bool) ($lastAttempt && $lastAttempt->lockout_time > 0 && Carbon::now()->lessThan(Carbon::parse($lastAttempt->timestamp)->addSeconds($lastAttempt->lockout_time)));
    }

    /**
     * Get remaining lockout seconds for an IP address.
     *
     * @param string $ip
     * @return int
     */
    public function getIpRemainingSeconds(string $ip): int
    {
        $lastAttempt = FailedLoginAttempt::where('ip_address', $ip)->latest('timestamp')->first();
        if ($lastAttempt && $lastAttempt->lockout_time > 0) {
            $expiresAt = Carbon::parse($lastAttempt->timestamp)->addSeconds($lastAttempt->lockout_time);
            if (Carbon::now()->lessThan($expiresAt)) {
                return Carbon::now()->diffInSeconds($expiresAt);
            }
        }
        return 0;
    }

    /**
     * Check if a user's code is throttled.
     *
     * @param string|null $code
     * @return bool
     */
    public function isCodeThrottled(?string $code): bool
    {
        if (empty($code)) {
            return false;
        }
        return Cache::get('login-code-attempts:' . sha1($code), 0) > 10;
    }
}
