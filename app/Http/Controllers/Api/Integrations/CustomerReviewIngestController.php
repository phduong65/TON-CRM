<?php

namespace App\Http\Controllers\Api\Integrations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\StoreCustomerReviewRequest;
use App\Services\Reviews\CustomerReviewScoringService;
use Illuminate\Http\JsonResponse;

/**
 * Nhận đánh giá khách từ n8n. Xác thực máy ở middleware integration.auth:reviews:write;
 * toàn bộ nghiệp vụ (idempotency, quy lỗi, tính điểm) ở CustomerReviewScoringService.
 */
class CustomerReviewIngestController extends Controller
{
    public function store(StoreCustomerReviewRequest $request, CustomerReviewScoringService $service): JsonResponse
    {
        $result = $service->ingest(
            $request->validated(), // chỉ các khoá có rule → mọi trường lạ (kể cả PII lỡ gửi) bị loại
            $request->attributes->get('integration_client'),
        );

        return response()->json(
            $service->toResponse($result['review'], $result['duplicate'], $result['notify'], $result['snapshots'])
        );
    }
}
