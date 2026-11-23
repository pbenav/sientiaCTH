<div wire:poll.5s>
    <x-action-section>
        <x-slot name="title">
            {{ __('IPs Bloqueadas') }}
        </x-slot>

        <x-slot name="description">
            {{ __('Aquí puedes ver y gestionar las IPs que han sido bloqueadas debido a demasiados intentos fallidos de inicio de sesión.') }}
        </x-slot>

        <x-slot name="content">
            <div class="space-y-6">
                @if (session()->has('message'))
                    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative" role="alert">
                        <span class="block sm:inline">{{ session('message') }}</span>
                    </div>
                @endif
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ __('IP') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ __('Fecha del Bloqueo') }}
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                {{ __('Tiempo Restante') }}
                            </th>
                            <th scope="col" class="relative px-6 py-3">
                                <span class="sr-only">{{ __('Acciones') }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        @forelse ($blockedIps as $ip)
                            @php
                                $expiresAt = \Carbon\Carbon::parse($ip->timestamp)->addSeconds($ip->lockout_time);
                                $remainingSec = now()->diffInSeconds($expiresAt, false);
                            @endphp
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-800">
                                    {{ $ip->ip_address }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    {{ $ip->timestamp->format('d/m/Y H:i:s') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-red-600 font-medium">
                                    @if($remainingSec > 0)
                                        {{ gmdate('H:i:s', (int)$remainingSec) }} ({{ (int)$remainingSec }}s)
                                    @else
                                        {{ __('Expirado') }}
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <button wire:click.prevent="unblock({{ $ip->id }})" class="inline-flex items-center px-3 py-1.5 border border-transparent text-xs font-medium rounded-md text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition">
                                        {{ __('Desbloquear IP') }}
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 text-center">
                                    {{ __('No hay IPs bloqueadas activamente en este momento.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="mt-4">
                    {{ $blockedIps->links() }}
                </div>
            </div>
        </x-slot>
    </x-action-section>
</div>
