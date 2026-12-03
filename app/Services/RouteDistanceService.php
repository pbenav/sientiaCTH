<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
// Copyright (c) 2022-2026 pbenav <info@sientia.com>

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Calcula distancias reales por carretera entre un origen y un destino (Google Maps si hay clave o OpenStreetMap Nominatim + OSRM).
 */
class RouteDistanceService
{
    public function calculate(string $origin, string $destination, bool $roundTrip = true, int $trips = 1): array
    {
        $origin = trim($origin);
        $destination = trim($destination);
        $trips = max(1, min(60, $trips));

        if ($origin === '' || $destination === '') {
            throw new \InvalidArgumentException('Debes indicar tanto el origen como el destino.');
        }

        $cacheKey = 'route_dist_' . md5(mb_strtolower($origin) . '|' . mb_strtolower($destination));
        $baseRoute = Cache::get($cacheKey);

        if (!$baseRoute) {
            $googleKey = config('services.google_maps.key') ?: env('GOOGLE_MAPS_API_KEY');
            if (!empty($googleKey)) {
                $baseRoute = $this->calculateViaGoogleMaps($origin, $destination, (string) $googleKey);
            }

            if (!$baseRoute) {
                $baseRoute = $this->calculateViaOsrm($origin, $destination);
            }

            if (!$baseRoute) {
                throw new \RuntimeException('No se pudo calcular la ruta entre "' . $origin . '" y "' . $destination . '". Prueba añadiendo la provincia o localidad.');
            }

            Cache::put($cacheKey, $baseRoute, now()->addDays(7));
        }

        $oneWayKm = round((float) $baseRoute['one_way_km'], 2);
        $multiplier = ($roundTrip ? 2 : 1) * $trips;
        $totalKm = round($oneWayKm * $multiplier, 2);

        $gmapsUrl = 'https://www.google.com/maps/dir/?api=1'
            . '&origin=' . rawurlencode($baseRoute['origin_resolved'] ?: $origin)
            . '&destination=' . rawurlencode($baseRoute['destination_resolved'] ?: $destination)
            . '&travelmode=driving';

        return [
            'origin_input'         => $origin,
            'destination_input'    => $destination,
            'origin_resolved'      => $baseRoute['origin_resolved'] ?: $origin,
            'destination_resolved' => $baseRoute['destination_resolved'] ?: $destination,
            'one_way_km'           => $oneWayKm,
            'duration_minutes'     => (int) round((float) ($baseRoute['duration_minutes'] ?? 0)),
            'round_trip'           => $roundTrip,
            'trips'                => $trips,
            'multiplier'           => $multiplier,
            'total_km'             => $totalKm,
            'provider'             => $baseRoute['provider'] ?? 'Ruta por carretera (OSRM)',
            'ai_assisted'          => false,
            'google_maps_url'      => $gmapsUrl,
        ];
    }

    protected function calculateViaGoogleMaps(string $origin, string $destination, string $apiKey): ?array
    {
        try {
            $resp = Http::timeout(8)->get('https://maps.googleapis.com/maps/api/distancematrix/json', [
                'origins'      => $origin,
                'destinations' => $destination,
                'mode'         => 'driving',
                'language'     => 'es',
                'region'       => 'es',
                'key'          => $apiKey,
            ]);

            if (!$resp->successful()) return null;

            $json = $resp->json();
            $element = $json['rows'][0]['elements'][0] ?? null;
            if (($element['status'] ?? null) !== 'OK') return null;

            return [
                'origin_resolved'      => $json['origin_addresses'][0] ?? $origin,
                'destination_resolved' => $json['destination_addresses'][0] ?? $destination,
                'one_way_km'           => ((float) $element['distance']['value']) / 1000.0,
                'duration_minutes'     => ((float) ($element['duration']['value'] ?? 0)) / 60.0,
                'provider'             => 'Google Maps',
            ];
        } catch (\Throwable $e) {
            Log::warning('CTH RouteDistanceService Google Maps error: ' . $e->getMessage());
            return null;
        }
    }

    protected function calculateViaOsrm(string $origin, string $destination): ?array
    {
        $oGeo = $this->geocodeNominatim($origin);
        $dGeo = $this->geocodeNominatim($destination);

        if (!$oGeo || !$dGeo) return null;

        try {
            $url = sprintf(
                'https://router.project-osrm.org/route/v1/driving/%s,%s;%s,%s?overview=false',
                $oGeo['lon'],
                $oGeo['lat'],
                $dGeo['lon'],
                $dGeo['lat']
            );

            $resp = Http::timeout(8)
                ->withHeaders(['User-Agent' => 'sientiaCTH-RouteCalculator/1.0'])
                ->get($url);

            if (!$resp->successful()) return null;

            $route = $resp->json('routes.0');
            if (!$route || !isset($route['distance'])) return null;

            return [
                'origin_resolved'      => $oGeo['display_name'],
                'destination_resolved' => $dGeo['display_name'],
                'one_way_km'           => ((float) $route['distance']) / 1000.0,
                'duration_minutes'     => ((float) ($route['duration'] ?? 0)) / 60.0,
                'provider'             => 'Ruta por carretera (OSRM)',
            ];
        } catch (\Throwable $e) {
            Log::warning('CTH RouteDistanceService OSRM error: ' . $e->getMessage());
            return null;
        }
    }

    protected function geocodeNominatim(string $query): ?array
    {
        try {
            foreach (['es', null] as $countryCode) {
                $params = ['format' => 'json', 'limit' => 1, 'q' => $query];
                if ($countryCode) $params['countrycodes'] = $countryCode;

                $resp = Http::timeout(7)
                    ->withHeaders([
                        'User-Agent'      => 'sientiaCTH-RouteCalculator/1.0 (https://sientia.com)',
                        'Accept-Language' => 'es',
                    ])
                    ->get('https://nominatim.openstreetmap.org/search', $params);

                if ($resp->successful()) {
                    $first = $resp->json('0');
                    if ($first && isset($first['lat'], $first['lon'])) {
                        return [
                            'lat'          => $first['lat'],
                            'lon'          => $first['lon'],
                            'display_name' => $first['display_name'] ?? $query,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CTH RouteDistanceService Nominatim error: ' . $e->getMessage());
        }

        return null;
    }
}
