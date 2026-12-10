<?php

namespace App\Http\Requests;

use App\Models\ContractTemplate;
use App\Models\EmployeeContract;
use App\Services\Hr\ContractHtmlSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ContractTemplateRequest extends FormRequest
{
    /** Giới hạn ký tự HTML lưu trữ (thẻ + chữ). */
    public const MAX_HTML = 500000;

    /** Giới hạn ký tự chữ hiển thị (cũng là giới hạn của mẫu text cũ). */
    public const MAX_TEXT = 100000;

    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return ['name' => 'required|string|max:255', 'branch_id' => 'nullable|integer|exists:branches,id,deleted_at,NULL',
            'content' => 'required|string|max:'.self::MAX_HTML, 'content_format' => 'nullable|in:text,html',
            'employment_group' => 'required|in:all,office,operations',
            'type_codes' => 'required|array|min:1', 'type_codes.*' => 'required|in:'.implode(',', array_keys(EmployeeContract::TYPES)),
            'team_ids' => 'nullable|array', 'team_ids.*' => 'integer|exists:teams,id,deleted_at,NULL',
            'position_ids' => 'nullable|array', 'position_ids.*' => 'integer|exists:positions,id',
            'file' => 'nullable|file|mimes:docx,pdf|max:10240', 'read_word_content' => 'nullable|boolean'];
    }

    public function messages(): array
    {
        return ['content.required' => 'Nội dung mẫu đang trống.', 'content.max' => 'Nội dung mẫu quá dài (tối đa 500.000 ký tự HTML).'];
    }

    /** Kiểm tra độ dài theo định dạng: text ≤ 100.000 ký tự; html ≤ 100.000 ký tự chữ sau khi lọc và không được trống. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('content') || $this->readsWord()) {
                return;
            }
            $content = (string) $this->input('content');
            if ($this->contentFormat() === 'text') {
                if (mb_strlen($content) > self::MAX_TEXT) {
                    $validator->errors()->add('content', 'Nội dung mẫu tối đa 100.000 ký tự.');
                }

                return;
            }
            $length = mb_strlen(self::plainText((new ContractHtmlSanitizer)->clean($content)));
            if ($length === 0) {
                $validator->errors()->add('content', 'Nội dung mẫu đang trống.');
            } elseif ($length > self::MAX_TEXT) {
                $validator->errors()->add('content', 'Nội dung mẫu tối đa 100.000 ký tự chữ.');
            }
        }];
    }

    /** Có đọc nội dung từ file Word tải lên hay không (khi đó nội dung luôn là text). */
    public function readsWord(): bool
    {
        return $this->boolean('read_word_content') && $this->hasFile('file')
            && strtolower($this->file('file')->getClientOriginalExtension()) === 'docx';
    }

    /**
     * Định dạng nội dung sẽ lưu: đọc Word → text; gửi content_format rõ ràng → theo đó;
     * không gửi → giữ định dạng hiện có của mẫu đang sửa; mẫu mới → text (tương thích form cũ).
     */
    public function contentFormat(): string
    {
        if ($this->readsWord()) {
            return 'text';
        }
        $format = $this->input('content_format');
        if (in_array($format, ['text', 'html'], true)) {
            return $format;
        }
        $template = $this->route('template');

        return $template instanceof ContractTemplate && $template->content_format === 'html' ? 'html' : 'text';
    }

    /** Chữ hiển thị của một đoạn HTML (đã lọc): bỏ thẻ, giải mã thực thể, gộp khoảng trắng. */
    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
