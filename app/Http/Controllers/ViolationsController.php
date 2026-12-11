<?php

namespace App\Http\Controllers;

use App\Models\Violation;
use App\Models\Regulation;
use App\Support\TableSort;
use Illuminate\Http\Request;

class ViolationsController extends Controller
{
    public function index(Request $request)
    {
        // Tương thích link cũ: ?sort=points_asc|points_desc → ?sort=points&dir=asc|desc
        if (in_array($request->query('sort'), ['points_asc', 'points_desc'], true)) {
            $request->query->set('dir', $request->query('sort') === 'points_desc' ? 'desc' : 'asc');
            $request->query->set('sort', 'points');
        }

        $query = Violation::with('regulation');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where('name', 'like', "%$s%");
        }

        if ($request->filled('regulation_id')) {
            $query->where('regulation_id', $request->regulation_id);
        }

        if ($request->filled('penalty_type')) {
            $query->where('penalty_type', $request->penalty_type);
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === '1');
        }

        if ($request->filled('severity')) {
            $query->where('severity', $request->severity);
        }

        TableSort::apply($query, $request, [
            'name' => 'violations.name',
            'regulation' => fn($q, $d) => $q->orderBy(Regulation::select('name')->whereColumn('regulations.id', 'violations.regulation_id')->limit(1), $d),
            'severity' => fn($q, $d) => $q->orderByRaw("CASE violations.severity WHEN 'low' THEN 1 WHEN 'medium' THEN 2 WHEN 'high' THEN 3 WHEN 'critical' THEN 4 WHEN 'extreme' THEN 5 ELSE 0 END ".($d === 'desc' ? 'desc' : 'asc')),
            'penalty_type' => 'violations.penalty_type',
            'points' => 'violations.points_deducted',
            'money' => 'violations.money_deducted',
            'status' => 'violations.is_active',
        ], 'points', 'asc');

        $violations  = $query->paginate(15)->withQueryString();
        $regulations = Regulation::where('is_active', true)->orderBy('name')->get();

        $vFilterActive = $request->anyFilled(['search', 'regulation_id', 'penalty_type', 'severity', 'status']);

        return view('violations.index', compact('violations', 'regulations', 'vFilterActive'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'description'     => 'nullable|string',
            'severity'        => 'required|in:low,medium,high,critical,extreme',
            'regulation_id'   => 'required|exists:regulations,id',
            'penalty_type'    => 'required|in:points,money,both',
            'points_deducted' => 'nullable|integer|min:0|max:100',
            'money_deducted'  => 'nullable|numeric|min:0',
            'is_active'       => 'boolean',
        ]);

        if ($this->isSystemRegulation((int) $validated['regulation_id'])) {
            return back()->withInput()->withErrors(['regulation_id' => 'Quy chế "Đánh giá khách hàng" là quy chế hệ thống, không thêm vi phạm thủ công.']);
        }

        $validated['is_active']       = $request->boolean('is_active', true);
        $validated['points_deducted'] = $validated['points_deducted'] ?? 0;
        $validated['money_deducted']  = $validated['money_deducted'] ?? 0;

        Violation::create($validated);

        return redirect()->route('violations.index')
            ->with('success', 'Lỗi vi phạm đã được tạo!');
    }

    public function update(Request $request, Violation $violation)
    {
        if ($violation->isSystem()) {
            return back()->with('error', 'Vi phạm hệ thống của tích hợp đánh giá khách, không thể sửa.');
        }

        $validated = $request->validate([
            'name'            => 'required|string|max:255',
            'description'     => 'nullable|string',
            'severity'        => 'required|in:low,medium,high,critical,extreme',
            'regulation_id'   => 'required|exists:regulations,id',
            'penalty_type'    => 'required|in:points,money,both',
            'points_deducted' => 'nullable|integer|min:0|max:100',
            'money_deducted'  => 'nullable|numeric|min:0',
            'is_active'       => 'boolean',
        ]);

        if ($this->isSystemRegulation((int) $validated['regulation_id'])) {
            return back()->withInput()->withErrors(['regulation_id' => 'Quy chế "Đánh giá khách hàng" là quy chế hệ thống, không chuyển vi phạm vào đó.']);
        }

        $validated['is_active']       = $request->boolean('is_active');
        $validated['points_deducted'] = $validated['points_deducted'] ?? 0;
        $validated['money_deducted']  = $validated['money_deducted'] ?? 0;

        $violation->update($validated);

        return redirect()->route('violations.index')
            ->with('success', 'Lỗi vi phạm đã được cập nhật!');
    }

    public function destroy(Violation $violation)
    {
        if ($violation->isSystem()) {
            return back()->with('error', 'Vi phạm hệ thống của tích hợp đánh giá khách, không thể vô hiệu hoá hay xoá (sẽ làm hỏng phiếu phạt tự động).');
        }

        $violation->update(['is_active' => false]);

        return back()->with('success', 'Lỗi vi phạm đã được vô hiệu hóa!');
    }

    private function isSystemRegulation(int $regulationId): bool
    {
        return Regulation::where('id', $regulationId)->where('is_system', true)->exists();
    }
}
