<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Thời tiết TP.HCM cho nền trang đăng nhập, lấy từ MET Norway (dữ liệu CC BY 4.0, phải ghi nguồn). */
class LoginWeatherService
{
    private const CACHE_KEY = 'login_weather_v1';

    /** @return array{kind: string, cloud: float, rain: float, temp: int}|null null khi không lấy được, trang tự mô phỏng. */
    public function current(): ?array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if ($cached === null) {
            $weather = $this->fetch();
            $cached = ['weather' => $weather];
            // Lỗi cũng nhớ một lúc để không gọi dồn dập khi dịch vụ hỏng.
            Cache::put(self::CACHE_KEY, $cached, now()->addMinutes($weather ? 30 : 10));
        }

        return $cached['weather'];
    }

    private function fetch(): ?array
    {
        try {
            $config = config('services.login_weather');
            $series = Http::withUserAgent($config['user_agent'])->connectTimeout(3)->timeout(5)
                ->get($config['url'], ['lat' => $config['lat'], 'lon' => $config['lon']])
                ->throw()->json('properties.timeseries');

            // Dự báo theo từng giờ: lấy mốc gần hiện tại nhất.
            $slot = collect($series)->sortBy(fn ($s) => abs(strtotime($s['time']) - now()->timestamp))->first();
            $details = $slot['data']['instant']['details'];
            $hour = $slot['data']['next_1_hours'] ?? $slot['data']['next_6_hours'] ?? [];
            $symbol = $hour['summary']['symbol_code'] ?? '';
            $mm = (float) ($hour['details']['precipitation_amount'] ?? 0);
            $cloud = round(min(1, max(0, $details['cloud_area_fraction'] / 100)), 2);
            $storm = str_contains($symbol, 'thunder');
            $wet = $storm || str_contains($symbol, 'rain') || str_contains($symbol, 'sleet');

            return [
                'kind' => $storm ? 'storm' : ($wet ? 'rain' : ($cloud > 0.6 ? 'cloudy' : 'clear')),
                'cloud' => $wet ? max(0.8, $cloud) : $cloud,
                'rain' => $wet ? round(min(1, 0.35 + $mm / 8), 2) : 0.0,
                'temp' => (int) round($details['air_temperature']),
            ];
        } catch (\Throwable $e) {
            Log::warning('Không lấy được thời tiết cho trang đăng nhập: ' . $e->getMessage());

            return null;
        }
    }
}
