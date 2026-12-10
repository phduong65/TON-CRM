<?php

namespace App\Jobs;

use App\Models\Penalty;
use App\Services\Integrations\PenaltyWebhookNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Gửi 1 phiếu phạt đã hiệu lực lên n8n. Ném lỗi khi HTTP thất bại để queue thật retry (backoff tăng dần); queue=sync thì không retry. */
class SendPenaltyWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;
    public int $timeout = 30; // > connectTimeout(5) + timeout(10) của HTTP

    public function __construct(public readonly int $penaltyId)
    {
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 120, 600];
    }

    public function handle(PenaltyWebhookNotifier $notifier): void
    {
        try {
            $this->send($notifier);
        } catch (Throwable $e) {
            // Chạy đồng bộ (sync/dispatchAfterResponse): không retry, không được làm hỏng request/callback sau -> chỉ log.
            if ($this->job === null || $this->job instanceof SyncJob) {
                $this->failed($e);

                return;
            }
            // Queue thật: ném lỗi đã làm sạch (không $previous, không body) để retry mà không lộ URL vào log/failed_jobs.
            throw new RuntimeException(sprintf('Penalty webhook HTTP failed: %s status=%s', class_basename($e), $this->statusOf($e) ?? '-'));
        }
    }

    private function send(PenaltyWebhookNotifier $notifier): void
    {
        $url = trim((string) config('services.pcrm_penalty_webhook.url'));
        if ($url === '') {
            return;
        }
        if (trim((string) config('services.pcrm_penalty_webhook.secret')) === '') {
            Log::error('Penalty webhook: INTEGRATION_PENALTY_WEBHOOK_SECRET is empty, not sending', ['penalty_id' => $this->penaltyId]);

            return;
        }

        $penalty = Penalty::find($this->penaltyId);
        if (! $penalty || $penalty->status !== 'approved' || $penalty->revoked_at || $notifier->isFromReviewIntegration($penalty)) {
            return;
        }

        $payload = $notifier->buildPayload($penalty);
        [$body, $headers] = $notifier->sign(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $payload['event_id']);

        $response = Http::withHeaders($headers)->withBody($body, 'application/json')
            ->withoutRedirecting()->connectTimeout(5)->timeout(10)->post($url);

        // Chỉ 2xx là thành công (3xx do withoutRedirecting cũng là lỗi).
        if (! $response->successful()) {
            throw new RequestException($response);
        }
    }

    public function failed(Throwable $e): void
    {
        // Không log message/URL/body (có thể lộ URL webhook).
        Log::error('Penalty webhook: giving up', ['penalty_id' => $this->penaltyId, 'exception' => get_class($e), 'http_status' => $this->statusOf($e)]);
    }

    private function statusOf(Throwable $e): ?int
    {
        return $e instanceof RequestException ? $e->response->status() : null;
    }
}
