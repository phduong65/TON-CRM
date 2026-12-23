<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Team;
use App\Services\HolidayApplicationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HolidaysController extends Controller
{
    public function index(Request $request)
    {
        $query = Holiday::with(['teams.branch', 'employees:id,team_id'])->withCount('teams');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where('name', 'like', "%$s%");
        }

        if ($request->filled('year')) {
            $query->whereYear('date', $request->year);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === '1');
        }

        \App\Support\TableSort::apply($query, $request, [
            'date' => 'holidays.date',
            'name' => 'holidays.name',
            'is_paid' => 'holidays.is_paid',
            'bonus' => 'holidays.bonus_amount',
            'status' => 'holidays.is_active',
        ], 'date', 'desc');

        $holidays = $query->paginate(15)->withQueryString();

        // Danh sách bộ phận (team) gom theo chi nhánh cho modal chọn phạm vi; kèm id các team văn
        // phòng để mặc định tick sẵn khi tạo lễ mới (khối văn phòng nghỉ lễ).
        $branches = Branch::with(['teams' => fn($q) => $q->where('is_active', true)->orderBy('name')])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $officeTeamIds = Team::where('is_active', true)->where('is_office', true)->pluck('id')->all();

        // Nhân viên đang hoạt động gom theo bộ phận — cho phần "chỉ một số nhân viên trong bộ phận".
        $employeesByTeam = Employee::where('is_active', true)
            ->whereNotNull('team_id')
            ->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'team_id'])
            ->groupBy('team_id');

        return view('holidays.index', compact('holidays', 'branches', 'officeTeamIds', 'employeesByTeam'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateHoliday($request, null, true);

        // Khoảng ngày: "date_to" bỏ trống / bằng "date" -> 1 ngày; ngược lại mỗi ngày trong khoảng
        // là 1 bản ghi riêng (mỗi ngày độc lập để sửa/tắt/áp dụng lại riêng được).
        $start = Carbon::parse($validated['date'])->startOfDay();
        $end   = !empty($validated['date_to']) ? Carbon::parse($validated['date_to'])->startOfDay() : $start->copy();
        $dates = collect();
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $dates->push($d->toDateString());
        }
        $total = $dates->count();

        $taken = Holiday::whereIn('date', $dates->all())->pluck('date')
            ->map(fn ($d) => $d->format('d/m/Y'))->all();
        if ($taken) {
            throw ValidationException::withMessages([
                'date' => 'Các ngày đã có trong danh sách nghỉ lễ: ' . implode(', ', $taken) . '.',
            ]);
        }

        $holidays = DB::transaction(function () use ($request, $validated, $dates, $total) {
            return $dates->values()->map(function (string $date, int $i) use ($request, $validated, $total) {
                $holiday = Holiday::create([
                    'date'           => $date,
                    'name'           => $total > 1 ? $validated['name'] . ' (ngày ' . ($i + 1) . '/' . $total . ')' : $validated['name'],
                    'applies_to_all' => $validated['applies_to_all'],
                    'is_paid'        => $request->boolean('is_paid', true),
                    'bonus_amount'   => $validated['bonus_amount'] ?? null,
                    'is_active'      => $request->boolean('is_active', true),
                    'created_by'     => auth()->id(),
                ]);

                if (!$validated['applies_to_all']) {
                    $holiday->teams()->sync($validated['team_ids']);
                    $holiday->employees()->sync($validated['employee_ids']);
                }

                return $holiday;
            });
        });

        // Tự huỷ ca + tạo bản ghi chấm công nghỉ lễ cho khối được nghỉ.
        $service = app(HolidayApplicationService::class);
        foreach ($holidays as $holiday) {
            $service->apply($holiday);

            activity()->causedBy(auth()->user())->performedOn($holiday)->inLog('holiday')
                ->withProperties(['name' => $holiday->name, 'date' => $holiday->date->toDateString()])
                ->log("Thêm ngày nghỉ lễ {$holiday->name}");
        }

        $msg = $total > 1
            ? "Đã thêm {$total} ngày nghỉ lễ và áp dụng cho khối được nghỉ!"
            : 'Đã thêm ngày nghỉ lễ và áp dụng cho khối được nghỉ!';

        return redirect()->route('holidays.index')->with('success', $msg);
    }

    public function update(Request $request, Holiday $holiday)
    {
        $validated = $this->validateHoliday($request, $holiday->id);

        DB::transaction(function () use ($request, $validated, $holiday) {
            $holiday->update([
                'date'           => $validated['date'],
                'name'           => $validated['name'],
                'applies_to_all' => $validated['applies_to_all'],
                'is_paid'        => $request->boolean('is_paid'),
                'bonus_amount'   => $validated['bonus_amount'] ?? null,
                'is_active'      => $request->boolean('is_active'),
            ]);

            $holiday->teams()->sync($validated['applies_to_all'] ? [] : $validated['team_ids']);
            $holiday->employees()->sync($validated['applies_to_all'] ? [] : $validated['employee_ids']);
        });

        // Đổi ngày/phạm vi/kích hoạt -> đảo ngược tác động cũ rồi áp dụng lại theo cấu hình mới.
        app(HolidayApplicationService::class)->reapply($holiday);

        activity()->causedBy(auth()->user())->performedOn($holiday)->inLog('holiday')
            ->withProperties(['name' => $holiday->name, 'date' => $holiday->date->toDateString()])
            ->log("Cập nhật ngày nghỉ lễ {$holiday->name}");

        return redirect()->route('holidays.index')->with('success', 'Đã cập nhật ngày nghỉ lễ và áp dụng lại!');
    }

    public function destroy(Holiday $holiday)
    {
        // Vô hiệu hoá + đảo ngược: khôi phục ca đã huỷ, xoá bản ghi chấm công lễ tự tạo.
        DB::transaction(function () use ($holiday) {
            app(HolidayApplicationService::class)->reverse($holiday);
            $holiday->update(['is_active' => false]);
        });

        activity()->causedBy(auth()->user())->performedOn($holiday)->inLog('holiday')
            ->withProperties(['name' => $holiday->name])
            ->log("Vô hiệu hoá ngày nghỉ lễ {$holiday->name}");

        return back()->with('success', 'Đã vô hiệu hóa ngày nghỉ lễ và khôi phục lịch/chấm công liên quan!');
    }

    /**
     * Validate + chuẩn hoá phạm vi. Nếu KHÔNG áp dụng toàn bộ thì bắt buộc chọn ít nhất 1 bộ phận.
     */
    private function validateHoliday(Request $request, ?int $ignoreId = null, bool $allowRange = false): array
    {
        $rangeRules = [];
        if ($allowRange) {
            $ts = strtotime((string) $request->input('date'));
            $rangeRules['date_to'] = 'nullable|date|after_or_equal:date'
                . ($ts ? '|before_or_equal:' . date('Y-m-d', strtotime('+30 days', $ts)) : '');
        }

        $validated = $request->validate([
            ...$rangeRules,
            'date'           => 'required|date|unique:holidays,date' . ($ignoreId ? ",$ignoreId" : ''),
            'name'           => 'required|string|max:150',
            'applies_to_all' => 'required|boolean',
            'team_ids'       => 'nullable|array',
            'team_ids.*'     => 'integer|exists:teams,id',
            'employee_ids'   => 'nullable|array',
            'employee_ids.*' => 'integer|exists:employees,id',
            'is_paid'        => 'boolean',
            'bonus_amount'   => 'nullable|numeric|min:0',
            'is_active'      => 'boolean',
        ], [
            'date.unique' => 'Ngày này đã có trong danh sách nghỉ lễ.',
            'date_to.after_or_equal'  => 'Đến ngày phải sau hoặc bằng Từ ngày.',
            'date_to.before_or_equal' => 'Khoảng ngày tối đa 31 ngày.',
        ]);

        $validated['applies_to_all'] = $request->boolean('applies_to_all');
        $validated['team_ids']       = $validated['team_ids'] ?? [];

        // Chỉ giữ nhân viên thuộc các bộ phận đã chọn (bỏ nhân viên của bộ phận không được chọn).
        $validated['employee_ids'] = $validated['applies_to_all'] || empty($validated['employee_ids'] ?? [])
            ? []
            : Employee::whereIn('id', $validated['employee_ids'])
                ->whereIn('team_id', $validated['team_ids'])
                ->pluck('id')->all();

        if (!$validated['applies_to_all'] && empty($validated['team_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'team_ids' => 'Vui lòng chọn ít nhất 1 bộ phận, hoặc chọn "Áp dụng toàn công ty".',
            ]);
        }

        return $validated;
    }
}
