<?php

namespace Tests\Feature\Reviews;

use App\Jobs\SendPenaltyWebhook;
use App\Models\Penalty;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

/** Phiếu phạt do tích hợp đánh giá khách tạo ra KHÔNG được báo qua webhook phiếu phạt P-CRM (đã báo Zalo qua n8n riêng). */
class ReviewPenaltyWebhookExclusionTest extends ReviewTestCase
{
    public function test_review_integration_penalties_are_not_sent_to_the_penalty_webhook(): void
    {
        config(['services.pcrm_penalty_webhook.url' => 'https://n8n.example.test/hook', 'services.pcrm_penalty_webhook.secret' => 's']);
        Bus::fake();
        Http::fake();
        $this->mapReason('food');
        $this->putOnShift($this->cook);

        $this->signedPost($this->payload(['review' => ['reason_category' => 'food', 'issue_tags' => []]]))->assertOk();

        $this->assertSame(1, Penalty::count());
        Bus::assertNotDispatched(SendPenaltyWebhook::class);
        Http::assertNothingSent();
    }
}
