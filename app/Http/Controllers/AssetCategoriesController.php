<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssetCategoryRequest;
use App\Models\AssetCategory;
use App\Services\Hr\Assets\AssetAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssetCategoriesController extends Controller
{
    private function back(string $message)
    {
        return redirect()->route('assets.index', ['tab' => 'categories'])->with('success', $message);
    }

    public function store(AssetCategoryRequest $request, AssetAccess $access)
    {
        $payload = $request->payload();
        abort_unless($access->manages($request->user(), $payload['branch_id'] ? (int) $payload['branch_id'] : null, 'edit-assets'), 403);
        $category = AssetCategory::create($payload);
        activity()->performedOn($category)->causedBy($request->user())->withProperties(['name' => $category->name])->log('created_asset_category');

        return $this->back('Đã thêm nhóm tài sản.');
    }

    public function update(AssetCategoryRequest $request, AssetCategory $category, AssetAccess $access)
    {
        $payload = $request->payload();
        DB::transaction(function () use ($request, $category, $payload, $access) {
            $record = AssetCategory::lockForUpdate()->findOrFail($category->id);
            $user = $request->user();
            abort_unless($access->manages($user, $record->branch_id ? (int) $record->branch_id : null, 'edit-assets')
                && $access->manages($user, $payload['branch_id'] ? (int) $payload['branch_id'] : null, 'edit-assets'), 403);
            if ($payload['type'] !== $record->type && $record->assets()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['type' => 'Nhóm đã có tài sản, không đổi loại được.']);
            }
            $record->update($payload);
            activity()->performedOn($record)->causedBy($user)->withProperties(['name' => $record->name])->log('updated_asset_category');
        });

        return $this->back('Đã lưu nhóm tài sản.');
    }

    public function destroy(Request $request, AssetCategory $category, AssetAccess $access)
    {
        $blocked = false;
        DB::transaction(function () use ($request, $category, $access, &$blocked) {
            $record = AssetCategory::lockForUpdate()->findOrFail($category->id);
            abort_unless($access->manages($request->user(), $record->branch_id ? (int) $record->branch_id : null, 'edit-assets'), 403);
            if ($record->assets()->exists()) {
                $blocked = true;

                return;
            }
            $record->delete();
            activity()->performedOn($record)->causedBy($request->user())->withProperties(['name' => $record->name])->log('deleted_asset_category');
        });

        return $blocked
            ? redirect()->route('assets.index', ['tab' => 'categories'])->with('error', 'Nhóm còn tài sản, hãy chuyển hoặc xoá tài sản trước.')
            : $this->back('Đã xoá nhóm tài sản.');
    }
}
