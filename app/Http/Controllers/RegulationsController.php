<?php

namespace App\Http\Controllers;

use App\Models\Regulation;
use App\Support\TableSort;
use Illuminate\Http\Request;

class RegulationsController extends Controller
{
    public function index(Request $request)
    {
        $query = Regulation::withCount('violations');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where('name', 'like', "%$s%");
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->status === '1');
        }

        TableSort::apply($query, $request, [
            'name' => 'regulations.name',
            'description' => 'regulations.description',
            'violations_count' => 'violations_count',
            'effective_date' => 'regulations.effective_date',
            'status' => 'regulations.is_active',
        ], 'name');

        $activeCount = (clone $query)->reorder()->where('is_active', true)->count();
        $regulations = $query->paginate(15)->withQueryString();
        $regFilterActive = $request->anyFilled(['search', 'status']);

        return view('regulations.index', compact('regulations', 'activeCount', 'regFilterActive'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'is_active'      => 'boolean',
            'effective_date' => 'nullable|date',
        ]);

        $validated['is_active'] = $request->boolean('is_active', true);

        Regulation::create($validated);

        return redirect()->route('regulations.index')
            ->with('success', 'Quy chế đã được tạo!');
    }

    public function update(Request $request, Regulation $regulation)
    {
        if ($regulation->is_system) {
            return back()->with('error', 'Quy chế hệ thống của tích hợp đánh giá khách, không thể sửa.');
        }

        $validated = $request->validate([
            'name'           => 'required|string|max:255',
            'description'    => 'nullable|string',
            'is_active'      => 'boolean',
            'effective_date' => 'nullable|date',
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        $regulation->update($validated);

        return redirect()->route('regulations.index')
            ->with('success', 'Quy chế đã được cập nhật!');
    }

    public function destroy(Regulation $regulation)
    {
        if ($regulation->is_system) {
            return back()->with('error', 'Quy chế hệ thống của tích hợp đánh giá khách, không thể vô hiệu hoá hay xoá.');
        }

        $regulation->update(['is_active' => false]);
        return back()->with('success', 'Quy chế đã được vô hiệu hóa!');
    }
}
