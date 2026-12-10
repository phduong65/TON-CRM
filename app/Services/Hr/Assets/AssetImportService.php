<?php

namespace App\Services\Hr\Assets;

use App\Http\Requests\AssetRequest;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\User;
use App\Services\Hr\HrAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Nhập tài sản từ CSV/XLSX: kiểm toàn bộ file, có lỗi thì không lưu dòng nào và báo lỗi từng dòng. */
class AssetImportService
{
    public const HEADERS = ['code', 'name', 'category', 'branch_code', 'purchase_date', 'original_value', 'useful_life_months', 'status', 'condition', 'serial_no', 'vendor',
        'plan_name', 'seats', 'renewal_date', 'renewal_cycle_months', 'renewal_cost', 'account_ref', 'note'];

    private const DATES = ['purchase_date', 'renewal_date'];

    private const MAX_ROWS = 500;

    private const MAX_ERRORS = 20;

    public function __construct(private readonly HrAccess $access, private readonly AssetAccess $scope) {}

    public function import(User $actor, UploadedFile $file): int
    {
        $sheets = Excel::toArray(new class implements WithCustomValueBinder
        {
            public function bindValue(Cell $cell, $value): bool
            {
                $cell->setValueExplicit($value, DataType::TYPE_STRING);

                return true;
            }
        }, $file);
        $rows = $sheets[0] ?? [];
        $headers = array_map(fn ($v) => trim((string) $v, "\xEF\xBB\xBF \t\n\r"), array_shift($rows) ?? []);
        foreach (['code', 'name', 'category'] as $required) {
            if (! in_array($required, $headers, true)) {
                throw ValidationException::withMessages(['file' => 'Dùng file mẫu có các cột code, name, category.']);
            }
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Mỗi lần nhập tối đa '.self::MAX_ROWS.' tài sản.']);
        }

        $categories = AssetCategory::query()->where('is_active', true)->get()->groupBy(fn ($c) => mb_strtolower(trim($c->name)));
        $branches = Branch::query()->get()->keyBy(fn ($b) => mb_strtolower((string) $b->code));
        $myBranches = $this->scope->branchIds($actor);
        $defaultBranch = is_array($myBranches) && count($myBranches) === 1 ? $myBranches[0] : null;

        $errors = [];
        $valid = [];
        $seen = [];
        foreach ($rows as $index => $row) {
            if (! array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== '')) {
                continue;
            }
            $line = $index + 2;
            $data = array_combine($headers, array_pad(array_slice($row, 0, count($headers)), count($headers), null));
            $data = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : (is_string($v) ? trim($v) : $v), $data);
            foreach (self::DATES as $field) {
                if (isset($data[$field]) && is_numeric($data[$field])) {
                    $data[$field] = ExcelDate::excelToDateTimeObject((float) $data[$field])->format('Y-m-d');
                }
            }
            $data['original_value'] = AssetRequest::normalizeMoney($data['original_value'] ?? null);
            $data['renewal_cost'] = AssetRequest::normalizeMoney($data['renewal_cost'] ?? null);

            $branchCode = mb_strtolower((string) ($data['branch_code'] ?? ''));
            $branchId = $branchCode !== '' ? $branches->get($branchCode)?->id : $defaultBranch;
            if (! $branchId) {
                $errors[] = "Dòng {$line}: ".($branchCode !== '' ? "không có chi nhánh mã “{$data['branch_code']}”." : 'thiếu branch_code.');
                continue;
            }
            if (! $this->access->manages($actor, $branchId, 'create-assets')) {
                $errors[] = "Dòng {$line}: chi nhánh không thuộc phạm vi quản lý.";
                continue;
            }
            $category = $categories->get(mb_strtolower((string) ($data['category'] ?? '')))?->first(fn ($c) => $c->branch_id === null || (int) $c->branch_id === (int) $branchId);
            if (! $category) {
                $errors[] = "Dòng {$line}: không có nhóm “".($data['category'] ?? '')."” cho chi nhánh này.";
                continue;
            }
            $data['asset_category_id'] = $category->id;
            $data['type'] = $category->type;
            $data['branch_id'] = $branchId;
            $data['useful_life_months'] ??= $category->default_useful_life_months;
            $data['status'] = $data['status'] ?? 'stock';

            $validator = Validator::make($data, array_merge(AssetRequest::rulesFor($category->type), ['status' => 'nullable|in:stock,repair,lost,disposed']));
            if ($validator->fails()) {
                $errors[] = "Dòng {$line}: ".$validator->errors()->first();
                continue;
            }
            $code = mb_strtolower($data['code']);
            if (isset($seen[$code])) {
                $errors[] = "Dòng {$line}: mã {$data['code']} trùng với dòng {$seen[$code]} trong file.";
                continue;
            }
            $seen[$code] = $line;
            $valid[] = AssetRequest::cleanPayload($validator->validated()) + ['created_by' => $actor->id];
        }

        if (! $errors && ! $valid) {
            $errors[] = 'File chưa có dòng dữ liệu.';
        }
        if ($errors) {
            $more = count($errors) - self::MAX_ERRORS;
            $errors = array_slice($errors, 0, self::MAX_ERRORS);
            if ($more > 0) {
                $errors[] = "…và {$more} lỗi khác.";
            }
            throw ValidationException::withMessages(['file' => $errors]);
        }

        return DB::transaction(function () use ($valid, $actor) {
            foreach ($valid as $payload) {
                $asset = Asset::create($payload);
                activity()->performedOn($asset)->causedBy($actor)->withProperties(['code' => $asset->code, 'source' => 'import'])->log('created_asset');
            }
            activity()->causedBy($actor)->withProperties(['rows' => count($valid)])->log('imported_assets');

            return count($valid);
        });
    }
}
