<?php

namespace App\Http\Requests\Integrations;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Hợp đồng payload schema_version 1 (xem docs/features/tich-hop-danh-gia-khach-pss.md mục 1.1).
 * authorize() = true vì xác thực máy đã làm ở middleware integration.auth.
 * Tag lạ trong issue_tags KHÔNG bị chặn (PSS có thể thêm tag mới).
 */
class StoreCustomerReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schema_version'                 => ['required', 'in:1'],
            'event_id'                       => ['required', 'string', 'max:64'],
            'event_type'                     => ['required', 'in:customer_review.submitted,customer_review.no_scan'],
            'source_system'                  => ['required', 'in:pss'],
            // Giới hạn năm: cột timestamp MySQL chỉ chứa 1970–2038; ngoài khoảng sẽ gây 500 và n8n thử lại mãi.
            'occurred_at'                    => ['required', 'date', 'after:2020-01-01', 'before:2037-12-31'],
            'business_date'                  => ['nullable', 'date_format:Y-m-d'],

            'branch'                         => ['required', 'array'],
            'branch.code'                    => ['required', 'string', 'max:50'],
            'branch.name'                    => ['nullable', 'string', 'max:255'],

            'table_session'                  => ['required', 'array'],
            'table_session.id'               => ['required', 'string', 'max:64'],
            'table_session.table_label'      => ['nullable', 'string', 'max:255'],
            'table_session.guest_count'      => ['nullable', 'integer', 'min:0'],

            'review'                         => ['required', 'array'],
            'review.source'                  => ['required', 'in:call_qr,payment_qr,no_scan'],
            'review.rating'                  => ['nullable', 'integer', 'between:1,5', 'required_unless:review.source,no_scan'],
            'review.reason_category'         => ['nullable', 'in:food,drink,service,ambience,other'],
            'review.issue_tags'              => ['nullable', 'array', 'max:10'],
            'review.issue_tags.*'            => ['string', 'max:50'],
            'review.category_ratings'        => ['nullable', 'array'],
            'review.category_ratings.*'      => ['nullable', 'integer', 'between:1,5'],
            'review.no_scan_reason'          => ['nullable', 'in:declined,expired'],
            'review.comment'                 => ['nullable', 'string', 'max:1000'],

            'served_by'                      => ['nullable', 'array', 'max:10'],
            'served_by.*.employee_code'      => ['nullable', 'string', 'max:50'],
            'served_by.*.role'               => ['nullable', 'in:call_ack,most_served,closed_by,paid_by'],

            'integrity'                      => ['nullable', 'array'],
            'integrity.seconds_after_close'  => ['nullable', 'integer'],
            'integrity.submitted_from_staff_session' => ['nullable', 'boolean'],
        ];
    }

    /**
     * business_date do client gửi nên bị giới hạn so với ngày của occurred_at (giờ Asia/Ho_Chi_Minh) ≤ 3 ngày,
     * nếu không có thể đổi ngày để lách trần/ngày. (no_scan của PSS lệch ~1 ngày vẫn hợp lệ.)
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($v->errors()->has('business_date') || $v->errors()->has('occurred_at')) {
                return;
            }
            $businessDate = $this->input('business_date');
            $occurredAt = $this->input('occurred_at');
            if (! $businessDate || ! $occurredAt) {
                return;
            }
            // So theo NGÀY lịch (chuỗi Y-m-d) trong giờ VN: occurred_at quy về Asia/Ho_Chi_Minh rồi lấy ngày, không so datetime thô.
            $tz = 'Asia/Ho_Chi_Minh';
            $occurredDay = \Illuminate\Support\Carbon::parse($occurredAt)->setTimezone($tz)->format('Y-m-d');
            $diff = abs((int) round((strtotime($businessDate . ' UTC') - strtotime($occurredDay . ' UTC')) / 86400));
            if ($diff > 3) {
                $v->errors()->add('business_date', 'business_date lệch quá 3 ngày so với occurred_at.');
            }
        });
    }

    /** API máy-với-máy: lỗi validate luôn là 422 JSON, không bao giờ redirect. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'ok'     => false,
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }
}
