<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Catálogo local de rutas frecuentes por usuario para reutilizar distancias
 * ya calculadas sin volver a consultar servicios externos.
 */
class AllowanceRoute extends Model
{
    protected $fillable = [
        'user_id',
        'origin',
        'origin_key',
        'destination',
        'destination_key',
        'origin_resolved',
        'destination_resolved',
        'one_way_km',
        'duration_minutes',
        'provider',
        'google_maps_url',
        'times_used',
        'last_used_at',
    ];

    protected $casts = [
        'one_way_km'       => 'decimal:2',
        'duration_minutes' => 'integer',
        'times_used'       => 'integer',
        'last_used_at'     => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function normalizeKey(string $value): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        return Str::limit(Str::lower(Str::ascii($clean)), 191, '');
    }

    public static function findForUser(int $userId, string $origin, string $destination): ?self
    {
        $origKey = self::normalizeKey($origin);
        $destKey = self::normalizeKey($destination);

        if ($origKey === '' || $destKey === '') {
            return null;
        }

        return static::where('user_id', $userId)
            ->where('origin_key', $origKey)
            ->where('destination_key', $destKey)
            ->first();
    }

    public static function remember(int $userId, string $origin, string $destination, array $routeData): self
    {
        $origKey = self::normalizeKey($origin);
        $destKey = self::normalizeKey($destination);

        $existing = static::where('user_id', $userId)
            ->where('origin_key', $origKey)
            ->where('destination_key', $destKey)
            ->first();

        if ($existing) {
            $existing->update([
                'origin'               => trim($origin),
                'destination'          => trim($destination),
                'origin_resolved'      => $routeData['origin_resolved'] ?? $existing->origin_resolved,
                'destination_resolved' => $routeData['destination_resolved'] ?? $existing->destination_resolved,
                'one_way_km'           => round((float) ($routeData['one_way_km'] ?? $existing->one_way_km), 2),
                'duration_minutes'     => $routeData['duration_minutes'] ?? $existing->duration_minutes,
                'provider'             => $routeData['provider'] ?? $existing->provider,
                'google_maps_url'      => $routeData['google_maps_url'] ?? $existing->google_maps_url,
                'times_used'           => $existing->times_used + 1,
                'last_used_at'         => now(),
            ]);
            return $existing;
        }

        return static::create([
            'user_id'              => $userId,
            'origin'               => trim($origin),
            'origin_key'           => $origKey,
            'destination'          => trim($destination),
            'destination_key'      => $destKey,
            'origin_resolved'      => $routeData['origin_resolved'] ?? trim($origin),
            'destination_resolved' => $routeData['destination_resolved'] ?? trim($destination),
            'one_way_km'           => round((float) ($routeData['one_way_km'] ?? 0), 2),
            'duration_minutes'     => $routeData['duration_minutes'] ?? null,
            'provider'             => $routeData['provider'] ?? null,
            'google_maps_url'      => $routeData['google_maps_url'] ?? null,
            'times_used'           => 1,
            'last_used_at'         => now(),
        ]);
    }

    public static function recentForUser(?int $userId, int $limit = 30): array
    {
        if (!$userId) {
            return [];
        }

        return static::where('user_id', $userId)
            ->orderByDesc('times_used')
            ->orderByDesc('last_used_at')
            ->limit($limit)
            ->get()
            ->map(fn(self $r) => [
                'id'                   => $r->id,
                'origin'               => $r->origin,
                'destination'          => $r->destination,
                'destination_key'      => $r->destination_key,
                'origin_resolved'      => $r->origin_resolved ?: $r->origin,
                'destination_resolved' => $r->destination_resolved ?: $r->destination,
                'one_way_km'           => (float) $r->one_way_km,
                'duration_minutes'     => $r->duration_minutes,
                'provider'             => 'Base de datos local (ruta guardada)',
                'google_maps_url'      => $r->google_maps_url ?: ('https://www.google.com/maps/dir/?api=1&origin=' . rawurlencode($r->origin) . '&destination=' . rawurlencode($r->destination) . '&travelmode=driving'),
                'times_used'           => (int) $r->times_used,
                'from_database'        => true,
            ])
            ->values()
            ->all();
    }

    public function toRoutePayload(bool $roundTrip = true, int $trips = 1): array
    {
        $trips = max(1, min(60, $trips));
        $oneWayKm = round((float) $this->one_way_km, 2);
        $multiplier = ($roundTrip ? 2 : 1) * $trips;
        $totalKm = round($oneWayKm * $multiplier, 2);

        $formula = number_format($oneWayKm, 2, ',', '.') . ' km';
        if ($roundTrip) {
            $formula .= ' × 2 (ida y vuelta)';
        } else {
            $formula .= ' × 1 (solo ida)';
        }
        if ($trips > 1) {
            $formula .= ' × ' . $trips . ' desplazamientos';
        }
        $formula .= ' = ' . number_format($totalKm, 2, ',', '.') . ' km';

        return [
            'origin_query'         => $this->origin,
            'destination_query'    => $this->destination,
            'origin_resolved'      => $this->origin_resolved ?: $this->origin,
            'destination_resolved' => $this->destination_resolved ?: $this->destination,
            'one_way_km'           => $oneWayKm,
            'duration_minutes'     => $this->duration_minutes,
            'round_trip'           => $roundTrip,
            'trips'                => $trips,
            'multiplier'           => $multiplier,
            'total_km'             => $totalKm,
            'formula'              => $formula,
            'provider'             => 'Base de datos local (ruta guardada)',
            'from_database'        => true,
            'times_used'           => (int) $this->times_used,
            'google_maps_url'      => $this->google_maps_url ?: ('https://www.google.com/maps/dir/?api=1&origin=' . rawurlencode($this->origin) . '&destination=' . rawurlencode($this->destination) . '&travelmode=driving'),
        ];
    }
}
