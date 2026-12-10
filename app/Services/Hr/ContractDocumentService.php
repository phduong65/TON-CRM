<?php

namespace App\Services\Hr;

use App\Models\ContractCompanySetting;
use App\Models\ContractTemplate;
use App\Models\EmployeeContract;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class ContractDocumentService
{
    public const TOKENS = ['contract_type', 'contract_number', 'company_name', 'company_address', 'company_tax_number', 'representative', 'representative_title', 'employee_name', 'employee_code', 'date_of_birth', 'identity_number', 'employee_address', 'position_title', 'department', 'drafted_on', 'signed_on', 'starts_on', 'ends_on', 'base_salary', 'performance_salary', 'allowances', 'monthly_total', 'insurance_salary'];

    public function readWord(UploadedFile $file): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true) {
            throw ValidationException::withMessages(['file' => 'Không đọc được file Word.']);
        }
        try {
            $info = $zip->statName('word/document.xml');
            if (! $info || $info['size'] > 2000000) {
                throw ValidationException::withMessages(['file' => 'Nội dung Word trống hoặc quá lớn.']);
            }
            $xml = @simplexml_load_string($zip->getFromName('word/document.xml'), \SimpleXMLElement::class, LIBXML_NONET);
            if ($xml === false) {
                throw ValidationException::withMessages(['file' => 'Cấu trúc Word không hợp lệ.']);
            }
            $xml->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $lines = [];
            foreach ($xml->xpath('//w:p') as $paragraph) {
                $paragraph->registerXPathNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $lines[] = implode('', array_map('strval', $paragraph->xpath('.//w:t')));
            }
            $content = trim(implode("\n", $lines));
            if (! $content || mb_strlen($content) > 100000) {
                throw ValidationException::withMessages(['file' => 'Nội dung Word phải từ 1 đến 100.000 ký tự.']);
            }

            return $content;
        } finally {
            $zip->close();
        }
    }

    public function snapshot(EmployeeContract $contract, ?ContractTemplate $template, User $actor, bool $asHtml = false): void
    {
        $employee = $contract->employee()->with(['hrProfile', 'branch', 'position', 'team'])->firstOrFail();
        $company = ContractCompanySetting::where('branch_id', $employee->branch_id)->first();
        $contract->company_snapshot = $company?->only(['company_name', 'address', 'tax_number', 'representative', 'representative_title']) ?? ['company_name' => $employee->branch?->name];
        $contract->position_title ??= $employee->position?->name;
        $contract->department ??= $employee->team?->name;
        if ($template?->content_format === 'html') {
            $values = app(ContractFieldValues::class)->for($contract, $employee, $company);
            if (! app(HrAccess::class)->sensitive($actor, $employee)) {
                foreach (array_keys($values) as $key) {
                    if (ContractFieldCatalog::isSensitive($key)) {
                        $values[$key] = null;
                    }
                }
            }
            $html = app(ContractRenderer::class)->render((string) $template->content, $values, $asHtml ? ContractRenderer::STORAGE : ContractRenderer::PRINT);
            // $asHtml: lưu nguyên HTML đã điền để hiển thị đúng thể thức và sửa được; mặc định vẫn là text cho luồng xem nhanh/tải Word.
            $contract->document_content = $asHtml ? $html : app(ContractHtmlToText::class)->convert($html);
            $contract->document_format = $asHtml ? 'html' : 'text';

            return;
        }
        $money = fn ($value) => number_format((float) $value, 0, ',', '.');
        $values = [
            'contract_type' => $contract->typeLabel(), 'contract_number' => $contract->number,
            'company_name' => $contract->company_snapshot['company_name'] ?? '',
            'company_address' => $company?->address, 'company_tax_number' => $company?->tax_number,
            'representative' => $company?->representative, 'representative_title' => $company?->representative_title,
            'employee_name' => $employee->name, 'employee_code' => $employee->code,
            'date_of_birth' => $employee->hrProfile?->date_of_birth?->format('d/m/Y'),
            'identity_number' => app(HrAccess::class)->sensitive($actor, $employee) ? $employee->hrProfile?->identity_number : '',
            'employee_address' => $employee->hrProfile?->address, 'position_title' => $contract->position_title,
            'department' => $contract->department, 'drafted_on' => $contract->drafted_on?->format('d/m/Y'),
            'signed_on' => $contract->signed_on?->format('d/m/Y'), 'starts_on' => $contract->starts_on?->format('d/m/Y'),
            'ends_on' => $contract->ends_on?->format('d/m/Y') ?? 'Không thời hạn',
            'base_salary' => $money($contract->base_salary), 'performance_salary' => $money($contract->performance_salary),
            'monthly_total' => $money($contract->monthlyTotal()), 'insurance_salary' => $money($contract->insuranceSalary()),
            'allowances' => collect($contract->allowances ?? [])->map(fn ($item) => $item['name'].': '.$money($item['amount']).' đồng/'.($item['unit'] === 'monthly' ? 'tháng' : 'ngày làm việc').(! empty($item['insured']) ? ' · chọn đóng BHXH' : ''))->implode("\n"),
        ];
        $content = $template?->content ?? "{{contract_type}}\nSố: {{contract_number}}\n{{company_name}}\nNhân viên: {{employee_name}} · {{employee_code}}\nChức danh: {{position_title}} · {{department}}\nHiệu lực: {{starts_on}} → {{ends_on}}\nLương hợp đồng: {{base_salary}} đồng/tháng\n{{allowances}}\nLương hiệu suất mục tiêu: {{performance_salary}} đồng/tháng";
        $contract->document_content = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($match) => array_key_exists($match[1], $values) ? (string) ($values[$match[1]] ?? '…………') : $match[0], $content);
    }

    /**
     * Làm mới văn bản khi lập/sửa hợp đồng. Bản đã tuỳ chỉnh riêng được giữ nguyên; bản theo mẫu được dựng lại
     * nhưng giữ các thông tin đã điền tay cho những trường mà hệ thống không tự cung cấp được.
     */
    public function refreshDocument(EmployeeContract $contract, ?ContractTemplate $template, User $actor): void
    {
        if ($contract->document_custom && $contract->document_content) {
            return;
        }
        $old = $contract->document_format === 'html' && str_contains((string) $contract->document_content, 'data-field=') ? $contract->document_content : null;
        $this->snapshot($contract, $template, $actor, true);
        if ($old === null || $contract->document_format !== 'html') {
            return;
        }
        $renderer = app(ContractRenderer::class);
        $filled = collect($renderer->fields($old))->where('missing', false)->pluck('value', 'key');
        $carry = $filled->only(collect($renderer->fields($contract->document_content))->where('missing', true)->pluck('key')->all());
        if ($carry->isNotEmpty()) {
            $contract->document_content = $renderer->fill($contract->document_content, $carry->all());
        }
    }

    /** Văn bản gốc (chưa che) của hợp đồng: bản đã lưu nếu dùng được, nếu không thì dựng từ mẫu (không ghi DB). */
    private function baseHtml(EmployeeContract $contract, User $actor): array
    {
        if ($contract->document_format === 'html' && $contract->document_content
            && ($contract->document_custom || str_contains($contract->document_content, 'data-field='))) {
            return ['html' => $contract->document_content, 'generated' => false];
        }
        $generated = $this->generatedHtml($contract, $actor);
        if ($generated !== null) {
            return ['html' => $generated, 'generated' => true];
        }
        $employee = $contract->employee;
        $text = $contract->document_content ?: $contract->typeLabel().' · '.$contract->number."\n".$employee->name."\nHiệu lực: ".$contract->starts_on->format('d/m/Y').' → '.($contract->ends_on?->format('d/m/Y') ?? 'Không thời hạn');

        return ['html' => app(ContractTextToHtml::class)->convert(self::displayContent($text)), 'generated' => true, 'plain' => true];
    }

    /** Dựng văn bản HTML (giữ thẻ trường) từ mẫu đã gán hoặc mẫu phù hợp nhất trong kho; null nếu không có mẫu HTML. */
    public function generatedHtml(EmployeeContract $contract, User $actor): ?string
    {
        try {
            $employee = $contract->employee;
            $template = $contract->template_id ? ContractTemplate::find($contract->template_id) : null;
            $template ??= app(ContractTemplateService::class)->choose($actor, $employee, (string) $contract->type, null);
            if ($template?->content_format !== 'html') {
                return null;
            }
            $copy = $contract->replicate();
            $copy->setRelation('employee', $employee);
            $this->snapshot($copy, $template, $actor, true);

            return (string) $copy->document_content;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Văn bản để xem/điền/sửa dạng HTML (đã lọc, đã che trường nhạy cảm nếu người xem không có quyền).
     *
     * @return array{html: string, editable: bool, generated: bool, custom: bool, fields: list<array<string,mixed>>}
     */
    public function documentView(EmployeeContract $contract, User $actor): array
    {
        $reveal = app(HrAccess::class)->sensitive($actor, $contract->employee);
        $renderer = app(ContractRenderer::class);
        $base = $this->baseHtml($contract, $actor);
        $html = $renderer->mask($base['html'], $reveal);

        return [
            'html' => $html,
            'editable' => $reveal && empty($base['plain']),
            'generated' => $base['generated'],
            'custom' => (bool) $contract->document_custom,
            'fields' => empty($base['plain']) ? $renderer->fields($html) : [],
        ];
    }

    /**
     * Điền thông tin cho các trường của văn bản (không đổi nội dung). Gọi trong transaction với hợp đồng đã khoá.
     *
     * @param  array<string,string>  $values
     */
    public function fillFields(EmployeeContract $contract, User $actor, array $values): void
    {
        $base = $this->baseHtml($contract, $actor);
        abort_if(! empty($base['plain']), 422, 'Hợp đồng này chưa có mẫu văn bản HTML để điền trường.');
        $contract->document_content = app(ContractRenderer::class)->fill($base['html'], $values);
        $contract->document_format = 'html';
        $contract->save();
    }

    /** Bỏ bản tuỳ chỉnh/đã điền, dựng lại từ mẫu hiện hành. */
    public function resetToTemplate(EmployeeContract $contract, User $actor): void
    {
        $html = $this->generatedHtml($contract, $actor);
        abort_if($html === null, 422, 'Chưa có mẫu văn bản phù hợp trong kho hợp đồng mẫu.');
        $contract->document_content = $html;
        $contract->document_format = 'html';
        $contract->document_custom = false;
        $contract->save();
    }

    /** Văn bản thuần (đã che nếu cần) để tải Word. */
    public function plainText(EmployeeContract $contract, User $actor): string
    {
        return app(ContractHtmlToText::class)->convert($this->documentView($contract, $actor)['html']);
    }

    /** Replace unfilled known fields in previously generated documents without changing the snapshot. */
    public static function displayContent(string $content): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn ($match) => in_array($match[1], self::TOKENS, true) ? '…………' : $match[0], $content);
    }

    public function word(string $content, string $name)
    {
        $paragraphs = collect(preg_split('/\R/u', $content))->map(fn ($line) => '<w:p><w:r><w:t xml:space="preserve">'.htmlspecialchars($line, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r></w:p>')->implode('');

        return $this->package($paragraphs, $name);
    }

    /** Word giữ căn lề và định dạng của văn bản HTML (quốc hiệu, tiêu đề, đoạn căn đều, bảng chữ ký...). */
    public function wordFromHtml(string $html, string $name)
    {
        return $this->package(app(ContractHtmlToDocx::class)->body($html), $name);
    }

    private function package(string $bodyXml, string $name)
    {
        $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
        $path = tempnam(sys_get_temp_dir(), 'contract-');
        $zip = new ZipArchive;
        throw_unless($zip->open($path, ZipArchive::OVERWRITE) === true, \RuntimeException::class, 'Không tạo được văn bản.');
        try {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
            $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            // Mặc định theo bản xem trước: Times New Roman 13pt, giãn dòng 1,25, cách đoạn 5pt.
            $zip->addFromString('word/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><w:styles '.$ns.'><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Times New Roman" w:hAnsi="Times New Roman" w:eastAsia="Times New Roman" w:cs="Times New Roman"/><w:sz w:val="26"/><w:szCs w:val="26"/><w:lang w:val="vi-VN" w:eastAsia="vi-VN" w:bidi="ar-SA"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="100" w:line="300" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style></w:styles>');
            $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document '.$ns.'><w:body>'.$bodyXml.'<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1701" w:header="709" w:footer="709" w:gutter="0"/></w:sectPr></w:body></w:document>');
        } finally {
            $zip->close();
        }

        return response()->download($path, (Str::slug($name) ?: 'hop-dong').'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true);
    }
}
