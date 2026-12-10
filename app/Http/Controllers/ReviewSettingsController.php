<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reviews\ReviewReasonTeamMappingRequest;
use App\Http\Requests\Reviews\UpdateReviewSettingsRequest;
use App\Models\Branch;
use App\Models\IntegrationClient;
use App\Models\ReviewReasonTeamMapping;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Cài đặt tích hợp đánh giá khách + bảng ánh xạ lý do → team theo chi nhánh. Mọi route cần `manage-review-settings`. */
class ReviewSettingsController extends Controller
{
    public const REASON_LABELS = ['food' => 'Đồ ăn', 'drink' => 'Đồ uống', 'ambience' => 'Không gian', 'service' => 'Phục vụ'];

    public const ROLE_LABELS = [
        'call_ack'    => 'Người nhận cuộc gọi',
        'most_served' => 'Người phục vụ nhiều nhất',
        'closed_by'   => 'Người đóng bàn',
        'paid_by'     => 'Người thu tiền',
    ];

    public function index(ReviewSettings $settings)
    {
        $values = $settings->all();

        $systemUsers = User::where('status', 'inactive')
            ->whereDoesntHave('roles')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Chỉ các cột an toàn — KHÔNG bao giờ lấy token_hash / signing_secret ra view.
        $clients = IntegrationClient::query()
            ->select(['id', 'name', 'key_id', 'is_active', 'last_used_at', 'allowed_ips'])
            ->orderBy('name')
            ->get();

        return view('review-settings.index', [
            'values'      => $values,
            'tagMapJson'  => json_encode((object) ($values['review_tag_category_map'] ?? []), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            'goLiveInput' => ! empty($values['review_go_live_at']) ? \Illuminate\Support\Carbon::parse($values['review_go_live_at'])->format('Y-m-d\TH:i') : '',
            'systemUsers' => $systemUsers,
            'clients'     => $clients,
            'mappings'    => ReviewReasonTeamMapping::with(['branch:id,name,code', 'team:id,name,branch_id'])
                ->orderBy('branch_id')->orderBy('reason_category')->get(),
            'branches'    => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'teams'       => Team::where('is_active', true)->orderBy('name')->get(['id', 'name', 'branch_id']),
            'reasonLabels' => self::REASON_LABELS,
            'roleLabels'  => self::ROLE_LABELS,
        ]);
    }

    public function update(UpdateReviewSettingsRequest $request, ReviewSettings $settings)
    {
        $new = $request->settingValues();

        // Chế độ thưởng % chỉ tính các kỳ bắt đầu từ ngày bật: mỗi lần chuyển sang %, bật lại thưởng/tích hợp hoặc đổi tuần<->tháng
        // thì đặt mốc = hôm nay (kỳ đang dở bị bỏ qua, tránh tính trùng review đã thưởng từng cái hoặc ghi khi chưa ở chế độ %).
        $oldMode = $settings->rewardMode();
        $newMode = $new['review_reward_mode'] ?? $oldMode;
        $newReward = ($new['review_reward_enabled'] ?? ($settings->rewardEnabled() ? '1' : '0')) === '1';
        $newEnabled = $new['review_integration_enabled'] === '1';
        if ($newMode !== ReviewSettings::MODE_PER_REVIEW && $newReward && $newEnabled
            && ($newMode !== $oldMode || ! $settings->rewardEnabled() || ! $settings->enabled() || $settings->percentActiveSince() === null)) {
            $new['review_percent_active_since'] = now()->toDateString();
        }

        DB::transaction(function () use ($new) {
            $before = Setting::whereIn('key', array_keys($new))->pluck('value', 'key')->all();
            foreach ($new as $key => $value) {
                Setting::setValue($key, $value); // hook của Setting xoá cache ReviewSettings
            }

            $changed = array_keys(array_filter($new, fn ($v, $k) => (string) ($before[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH));
            activity()->causedBy(auth()->user())->inLog('customer_review')
                ->withProperties([
                    'before' => array_intersect_key($before, array_flip($changed)),
                    'after'  => array_intersect_key($new, array_flip($changed)),
                ])
                ->log('Cập nhật cài đặt đánh giá khách');
        });
        ReviewSettings::forget();

        return redirect()->route('review-settings.index')->with('success', 'Đã lưu cài đặt đánh giá khách.');
    }

    public function storeMapping(ReviewReasonTeamMappingRequest $request)
    {
        $data = $request->validated();
        try {
            $mapping = ReviewReasonTeamMapping::create($data);
        } catch (UniqueConstraintViolationException) {
            // Hai request trùng song song cùng lọt qua kiểm tra → đụng unique(branch_id, reason_category).
            return back()->withInput()->withErrors(['reason_category' => 'Chi nhánh này đã có ánh xạ cho lý do đó.']);
        }

        activity()->causedBy(auth()->user())->performedOn($mapping)->inLog('customer_review')
            ->withProperties($data)
            ->log('Thêm ánh xạ lý do → team (đánh giá khách)');

        return redirect()->route('review-settings.index')->with('success', 'Đã thêm ánh xạ lý do → team.');
    }

    public function updateMapping(ReviewReasonTeamMappingRequest $request, ReviewReasonTeamMapping $reviewReasonTeamMapping)
    {
        $before = $reviewReasonTeamMapping->only(['branch_id', 'reason_category', 'team_id']);
        try {
            $reviewReasonTeamMapping->update($request->validated());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['reason_category' => 'Chi nhánh này đã có ánh xạ cho lý do đó.']);
        }

        activity()->causedBy(auth()->user())->performedOn($reviewReasonTeamMapping)->inLog('customer_review')
            ->withProperties(['before' => $before, 'after' => $request->validated()])
            ->log('Sửa ánh xạ lý do → team (đánh giá khách)');

        return redirect()->route('review-settings.index')->with('success', 'Đã cập nhật ánh xạ lý do → team.');
    }

    public function destroyMapping(ReviewReasonTeamMapping $reviewReasonTeamMapping)
    {
        $props = $reviewReasonTeamMapping->only(['branch_id', 'reason_category', 'team_id']);
        $reviewReasonTeamMapping->delete();

        activity()->causedBy(auth()->user())->inLog('customer_review')
            ->withProperties($props)
            ->log('Xoá ánh xạ lý do → team (đánh giá khách)');

        return redirect()->route('review-settings.index')->with('success', 'Đã xoá ánh xạ lý do → team.');
    }
}
