<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoginWeatherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->travelTo('2026-12-30 14:10:00');
    }

    private function slot(int $hoursAhead, string $symbol, float $cloud, float $mm): array
    {
        return ['time' => now()->startOfHour()->addHours($hoursAhead)->utc()->format('Y-m-d\TH:i:s\Z'), 'data' => [
            'instant' => ['details' => ['cloud_area_fraction' => $cloud, 'air_temperature' => 31.6]],
            'next_1_hours' => ['summary' => ['symbol_code' => $symbol], 'details' => ['precipitation_amount' => $mm]],
        ]];
    }

    private function forecast(array ...$slots): void
    {
        Http::fake(['api.met.no/*' => Http::response(['properties' => ['timeseries' => $slots]])]);
    }

    public function test_reads_the_slot_closest_to_now_and_caches_it(): void
    {
        $this->forecast($this->slot(-3, 'clearsky_day', 5, 0), $this->slot(0, 'heavyrainandthunder', 90, 4), $this->slot(2, 'cloudy', 90, 0));

        $expected = ['weather' => ['kind' => 'storm', 'cloud' => 0.9, 'rain' => 0.85, 'temp' => 32]];
        $this->getJson(route('login.weather'))->assertOk()->assertExactJson($expected);
        $this->getJson(route('login.weather'))->assertExactJson($expected);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->hasHeader('User-Agent', 'hr.toncapital.net') && $r->data() == ['lat' => 10.7769, 'lon' => 106.7009]);
    }

    public function test_tells_clear_cloudy_and_rain_apart(): void
    {
        foreach ([['fair_day', 20, 0, 'clear'], ['cloudy', 95, 0, 'cloudy'], ['lightrain', 60, 0.4, 'rain']] as [$symbol, $cloud, $mm, $kind]) {
            Cache::flush();
            Http::swap(new \Illuminate\Http\Client\Factory());
            $this->forecast($this->slot(0, $symbol, $cloud, $mm));
            $this->getJson(route('login.weather'))->assertJsonPath('weather.kind', $kind);
        }
    }

    public function test_service_failure_returns_null_and_is_not_retried_at_once(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('timeout');
        });

        $this->getJson(route('login.weather'))->assertOk()->assertExactJson(['weather' => null]);
        $this->getJson(route('login.weather'))->assertExactJson(['weather' => null]);
        $this->assertSame(1, $calls);
    }

    public function test_unexpected_data_does_not_break_the_page(): void
    {
        Http::fake(['api.met.no/*' => Http::response(['properties' => []])]);

        $this->getJson(route('login.weather'))->assertOk()->assertExactJson(['weather' => null]);
    }
}
