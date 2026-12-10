@extends('layouts.admin')

@section('title', 'Cài đặt đánh giá khách')
@section('page-title', 'Cài đặt đánh giá khách')
@section('breadcrumb', 'Hệ thống / Cài đặt đánh giá')

@section('page-subtitle')
    Quy tắc tính điểm tự động từ đánh giá của khách (PSS → n8n → P-CRM)
@endsection

@php
    $v = fn (string $key, $default = '') => old($key, $values[$key] ?? $default);
    $priority = old('review_attribution_priority', $values['review_attribution_priority'] ?? []);
    $priority = array_values((array) $priority);
    $noScanMode = $v('review_no_scan_mode', 'none');
    $capHint = 'Nhập 0 để không giới hạn.';
    $oldMapping = ['id' => old('_edit_id'), 'branch_id' => old('branch_id'), 'reason_category' => old('reason_category'), 'team_id' => old('team_id')];
@endphp

@section('content')
<div class="space-y-5">
    <section class="grid gap-3 sm:grid-cols-3" aria-label="Tổng quan cài đặt đã lưu">
        <a href="#rsGeneralTitle" class="rounded-2xl bg-pcrm-800 p-5 text-white transition hover:bg-pcrm-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Tích hợp đánh giá</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-sliders" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold">{{ (string) ($values['review_integration_enabled'] ?? '1') === '1' ? 'Đang bật' : 'Đang tắt' }}</p><p class="mt-1 text-xs text-white/85">Giá trị đã lưu · Cài đặt chung</p></a>
        <a href="#rsToggleTitle" class="rounded-2xl bg-emerald-800 p-5 text-white transition hover:bg-emerald-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Thưởng đánh giá tốt</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-trophy" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold">{{ (string) ($values['review_reward_enabled'] ?? '1') === '1' ? 'Đang bật' : 'Đang tắt' }}</p><p class="mt-1 text-xs text-white/85">Giá trị đã lưu · Chế độ thưởng</p></a>
        <a href="#rsToggleTitle" class="rounded-2xl bg-rose-800 p-5 text-white transition hover:bg-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Phạt đánh giá xấu</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span></div><p class="mt-2 text-xl font-bold">{{ (string) ($values['review_penalty_enabled'] ?? '1') === '1' ? 'Đang bật' : 'Đang tắt' }}</p><p class="mt-1 text-xs text-white/85">Giá trị đã lưu · Quy tắc phạt</p></a>
    </section>
    <nav class="card flex flex-wrap items-center gap-2 p-3" aria-label="Đi đến nhóm cài đặt"><span class="px-2 text-xs font-semibold text-slate-500 dark:text-slate-400">Đi đến</span><a href="#rsGeneralTitle" class="btn-secondary btn-sm">Chung</a><a href="#rsToggleTitle" class="btn-secondary btn-sm">Thưởng & phạt</a><a href="#rsPointsTitle" class="btn-secondary btn-sm">Sao & điểm</a><a href="#rsRuleTitle" class="btn-secondary btn-sm">Quy lỗi</a><a href="#rsMapTitle" class="btn-secondary btn-sm">Ánh xạ</a><a href="#rsClientTitle" class="btn-secondary btn-sm">Tích hợp</a></nav>

    <form method="POST" action="{{ route('review-settings.update') }}" class="space-y-5">
        @csrf @method('PUT')

        @if($errors->any() && ! old('_modal'))
            <div class="rounded-lg border border-red-200 dark:border-red-800/50 bg-red-50 dark:bg-red-900/10 p-3 text-sm text-red-700 dark:text-red-300" role="alert">
                Không lưu được: có giá trị không hợp lệ. Kiểm tra các mục được đánh dấu bên dưới (không có giá trị nào bị thay đổi).
            </div>
        @endif

        <section class="card" aria-labelledby="rsGeneralTitle">
            <div class="card-header flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-sliders" aria-hidden="true"></i></span><div><h2 id="rsGeneralTitle">Chung</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Trạng thái kết nối và tài khoản xử lý tự động.</p></div></div>
            <div class="card-body grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <input type="hidden" name="review_integration_enabled" value="0">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" id="rsEnabled" name="review_integration_enabled" value="1" @checked((string) $v('review_integration_enabled', '1') === '1')
                               class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                        <span class="text-sm text-slate-700 dark:text-slate-300">Bật tích hợp tính điểm từ đánh giá khách</span>
                    </label>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tắt: đánh giá vẫn được ghi nhận nhưng không tính điểm.</p>
                    @error('review_integration_enabled') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsGoLive" class="form-label">Thời điểm go-live</label>
                    <input type="datetime-local" id="rsGoLive" name="review_go_live_at" value="{{ old('review_go_live_at', $goLiveInput) }}" class="form-input">
                    @error('review_go_live_at') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsSystemUser" class="form-label">Tài khoản hệ thống tích hợp <span class="text-red-500">*</span></label>
                    <select id="rsSystemUser" name="integration_system_user_id" class="form-input" required>
                        @foreach($systemUsers as $u)
                            <option value="{{ $u->id }}" @selected((string) $v('integration_system_user_id') === (string) $u->id)>{{ $u->name }} ({{ $u->email }})</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-amber-600 dark:text-amber-400 mt-1">Cảnh báo: tài khoản này là người tạo/duyệt mọi phiếu phạt-thưởng tự động. Đổi tài khoản sẽ ảnh hưởng nhật ký kiểm toán (các phiếu cũ vẫn ghi tài khoản cũ). Chỉ liệt kê tài khoản ngừng hoạt động, không có vai trò.</p>
                    @error('integration_system_user_id') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="rsToggleTitle">
            <div class="card-header flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-trophy" aria-hidden="true"></i></span><div><h2 id="rsToggleTitle">Thưởng và phạt</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Chọn quy tắc áp dụng cho đánh giá tốt và xấu.</p></div></div>
            <div class="card-body grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <input type="hidden" name="review_reward_enabled" value="0">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" id="rsRewardEnabled" name="review_reward_enabled" value="1" @checked((string) $v('review_reward_enabled', '1') === '1')
                               class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                        <span class="text-sm text-slate-700 dark:text-slate-300">Bật thưởng từ đánh giá tốt</span>
                    </label>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tắt: đánh giá tốt vẫn được ghi nhận nhưng không tạo thưởng.@if((string) $v('review_reward_enabled', '1') !== '1') <strong class="text-amber-600 dark:text-amber-400">Thưởng đang tắt.</strong> @endif</p>
                    @error('review_reward_enabled') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <input type="hidden" name="review_penalty_enabled" value="0">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" id="rsPenaltyEnabled" name="review_penalty_enabled" value="1" @checked((string) $v('review_penalty_enabled', '1') === '1')
                               class="rounded border-slate-300 dark:border-slate-600 text-pcrm-600">
                        <span class="text-sm text-slate-700 dark:text-slate-300">Bật phạt từ đánh giá xấu</span>
                    </label>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Tắt: đánh giá xấu vẫn được ghi nhận nhưng không tạo phiếu phạt, không trừ điểm.</p>
                    @error('review_penalty_enabled') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    @php $rewardMode = $v('review_reward_mode', 'per_review'); @endphp
                    <label for="rsRewardMode" class="form-label">Chế độ thưởng</label>
                    <select id="rsRewardMode" name="review_reward_mode" class="form-input" onchange="toggleRewardPercentFields()">
                        <option value="per_review" @selected($rewardMode === 'per_review')>Theo từng đánh giá tốt</option>
                        <option value="percent_week" @selected($rewardMode === 'percent_week')>Theo % đánh giá tốt trong tuần (T2–CN)</option>
                        <option value="percent_month" @selected($rewardMode === 'percent_month')>Theo % đánh giá tốt trong tháng</option>
                    </select>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Chế độ theo %: không thưởng từng đánh giá; cuối kỳ (sáng Thứ 2 cho tuần trước, ngày 1 cho tháng trước) nhân viên đủ số đánh giá tối thiểu và đạt ngưỡng % tốt được thưởng một lần cho kỳ đó. Thưởng theo kỳ không bị giới hạn bởi trần thưởng/ngày và không tự thu hồi nếu sau đó có đánh giá bị huỷ. Mỗi lần chuyển sang chế độ %, bật lại thưởng hoặc đổi tuần/tháng, kỳ đang dở sẽ KHÔNG được thưởng — chỉ các kỳ bắt đầu từ ngày lưu trở đi.</p>
                    @error('review_reward_mode') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div id="rsPercentFields" class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-4 {{ $rewardMode === 'per_review' ? 'hidden' : '' }}">
                    <div>
                        <label for="rsPctMin" class="form-label">Số đánh giá tối thiểu trong kỳ</label>
                        <input type="number" id="rsPctMin" name="review_percent_min_reviews" min="1" max="1000" step="1" value="{{ $v('review_percent_min_reviews', 5) }}" class="form-input">
                        @error('review_percent_min_reviews') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="rsPctThreshold" class="form-label">Ngưỡng % đánh giá tốt (1–100)</label>
                        <input type="number" id="rsPctThreshold" name="review_percent_threshold" min="1" max="100" step="1" value="{{ $v('review_percent_threshold', 80) }}" class="form-input">
                        @error('review_percent_threshold') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="rsPctPoints" class="form-label">Điểm thưởng mỗi kỳ</label>
                        <input type="number" id="rsPctPoints" name="review_percent_reward_points" min="0" max="100" step="1" value="{{ $v('review_percent_reward_points', 5) }}" class="form-input">
                        @error('review_percent_reward_points') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="rsPointsTitle">
            <div class="card-header flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-star" aria-hidden="true"></i></span><div><h2 id="rsPointsTitle">Ngưỡng sao và điểm</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Thiết lập mức sao, điểm và cách xác định nhân viên.</p></div></div>
            <div class="card-body grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label for="rsGoodMin" class="form-label">Từ bao nhiêu sao là "tốt" (thưởng)</label>
                    <input type="number" id="rsGoodMin" name="review_good_min_rating" min="1" max="5" step="1" value="{{ $v('review_good_min_rating') }}" class="form-input" required>
                    @error('review_good_min_rating') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsGoodPts" class="form-label">Điểm thưởng mỗi đánh giá tốt (chế độ theo từng đánh giá)</label>
                    <input type="number" id="rsGoodPts" name="review_good_points" min="0" max="100" step="1" value="{{ $v('review_good_points') }}" class="form-input" required>
                    @error('review_good_points') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="hidden lg:block" aria-hidden="true"></div>
                <div>
                    <label for="rsBadMax" class="form-label">Đến bao nhiêu sao là "xấu" (phạt, tối đa 3 sao)</label>
                    <input type="number" id="rsBadMax" name="review_bad_max_rating" min="1" max="3" step="1" value="{{ old('review_bad_max_rating', min(3, max(1, (int) ($values['review_bad_max_rating'] ?? 3)))) }}" class="form-input" required>
                    @error('review_bad_max_rating') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2 lg:col-span-3 grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @php $byRating = (array) ($values['review_bad_points_by_rating'] ?? []); @endphp
                    @foreach([1, 2, 3] as $star)
                        <div>
                            <label for="rsBadStar{{ $star }}" class="form-label">Điểm trừ đánh giá {{ $star }} sao</label>
                            <input type="number" id="rsBadStar{{ $star }}" name="review_bad_points_by_rating[{{ $star }}]" min="0" max="100" step="1" value="{{ old('review_bad_points_by_rating.' . $star, $byRating[(string) $star] ?? ($values['review_bad_points'] ?? 0)) }}" class="form-input" required>
                            @error('review_bad_points_by_rating.' . $star) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                <div>
                    <label for="rsServiceMode" class="form-label">Đánh giá xấu về phục vụ — người bị trừ</label>
                    <select id="rsServiceMode" name="review_service_penalty_mode" class="form-input" required>
                        <option value="team_on_shift" @selected($v('review_service_penalty_mode', 'team_on_shift') === 'team_on_shift')>NV đang trong ca của team ánh xạ</option>
                        <option value="served_by" @selected($v('review_service_penalty_mode', 'team_on_shift') === 'served_by')>Người phục vụ do PSS gửi sang</option>
                    </select>
                    @error('review_service_penalty_mode') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsShiftGrace" class="form-label">Ân hạn giờ ca (phút)</label>
                    <input type="number" id="rsShiftGrace" name="review_shift_grace_minutes" min="0" max="240" step="1" value="{{ $v('review_shift_grace_minutes', 30) }}" class="form-input" required>
                    @error('review_shift_grace_minutes') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsUnschedHours" class="form-label">Chấm công không gắn ca, chưa check-out: tính trong (giờ)</label>
                    <input type="number" id="rsUnschedHours" name="review_unscheduled_open_hours" min="1" max="48" step="1" value="{{ $v('review_unscheduled_open_hours', 12) }}" class="form-input" required>
                    @error('review_unscheduled_open_hours') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsNoScanMode" class="form-label">Khách không quét đánh giá — áp dụng cho</label>
                    <select id="rsNoScanMode" name="review_no_scan_mode" class="form-input" required>
                        <option value="none" @selected($noScanMode === 'none')>Không tính điểm</option>
                        <option value="served_by" @selected($noScanMode === 'served_by')>Người phục vụ</option>
                        <option value="team" @selected($noScanMode === 'team')>Team trong ca (KHÔNG dùng trên production)</option>
                    </select>
                    @error('review_no_scan_mode') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsNoScanPts" class="form-label">Điểm phạt khi không quét</label>
                    <input type="number" id="rsNoScanPts" name="review_no_scan_points" min="0" max="100" step="1" value="{{ $v('review_no_scan_points') }}" class="form-input" required>
                    @error('review_no_scan_points') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2 lg:col-span-3 rounded-lg border border-amber-200 dark:border-amber-800/50 bg-amber-50 dark:bg-amber-900/10 p-3 text-xs text-amber-800 dark:text-amber-300" role="note">
                    <strong>Cảnh báo:</strong> KHÔNG bật chế độ "Team trong ca" cho khách không quét trên production — hệ thống tìm nhân viên trong ca theo thời điểm cộng 24 giờ nên có thể phạt nhầm ca hôm sau.
                    Điểm 0 hoặc chế độ "Không tính điểm" nghĩa là chỉ ghi nhận.
                </div>
            </div>
        </section>

        <section class="card" aria-labelledby="rsRuleTitle">
            <div class="card-header flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-diagram-3" aria-hidden="true"></i></span><div><h2 id="rsRuleTitle">Quy lỗi và trần điểm</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Cấu hình cách phân bổ và giới hạn điểm theo ngày.</p></div></div>
            <div class="card-body grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="rsTeamMode" class="form-label">Phạt theo team (ăn/uống/không gian/phục vụ)</label>
                    <select id="rsTeamMode" name="review_team_penalty_mode" class="form-input" required>
                        @foreach(['each' => 'Mỗi người trong ca bị trừ đủ điểm', 'split' => 'Chia đều điểm cho những người trong ca', 'none' => 'Không phạt theo team'] as $k => $label)
                            <option value="{{ $k }}" @selected($v('review_team_penalty_mode', 'each') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('review_team_penalty_mode') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsUnassigned" class="form-label">Review xấu thiếu lý do / không xác định được người</label>
                    <select id="rsUnassigned" name="review_unassigned_policy" class="form-input" required>
                        <option value="hold" @selected($v('review_unassigned_policy', 'hold') === 'hold')>Giữ chờ quản lý gán (khuyến nghị)</option>
                        <option value="served_by" @selected($v('review_unassigned_policy', 'hold') === 'served_by')>Quy cho người phục vụ</option>
                    </select>
                    @error('review_unassigned_policy') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsPenCap" class="form-label">Trần điểm phạt mỗi nhân viên / ngày</label>
                    <input type="number" id="rsPenCap" name="review_daily_penalty_cap" min="0" max="100000" step="1" value="{{ $v('review_daily_penalty_cap') }}" class="form-input" required aria-describedby="rsPenCapHint">
                    <p id="rsPenCapHint" class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $capHint }} Số đã dùng trong ngày chỉ tăng, không hoàn khi huỷ.</p>
                    @error('review_daily_penalty_cap') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="rsRewCap" class="form-label">Trần điểm thưởng mỗi nhân viên / ngày</label>
                    <input type="number" id="rsRewCap" name="review_daily_reward_cap" min="0" max="100000" step="1" value="{{ $v('review_daily_reward_cap') }}" class="form-input" required aria-describedby="rsRewCapHint">
                    <p id="rsRewCapHint" class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $capHint }}</p>
                    @error('review_daily_reward_cap') <p class="form-error">{{ $message }}</p> @enderror
                </div>

                <fieldset class="sm:col-span-2">
                    <legend class="form-label">Thứ tự ưu tiên chọn người phục vụ</legend>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        @foreach(range(0, 3) as $i)
                            <div>
                                <label for="rsPriority{{ $i }}" class="block text-xs text-slate-500 dark:text-slate-400 mb-1">Ưu tiên {{ $i + 1 }}</label>
                                <select id="rsPriority{{ $i }}" name="review_attribution_priority[]" class="form-input h-9 text-sm">
                                    <option value="">— Bỏ qua —</option>
                                    @foreach($roleLabels as $k => $label)
                                        <option value="{{ $k }}" @selected(($priority[$i] ?? null) === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Mỗi vai trò chỉ chọn một lần; cần ít nhất một vai trò.</p>
                    @error('review_attribution_priority') <p class="form-error">{{ $message }}</p> @enderror
                    @error('review_attribution_priority.*') <p class="form-error">{{ $message }}</p> @enderror
                </fieldset>

                <div class="sm:col-span-2">
                    <label for="rsTagMap" class="form-label">Ánh xạ tag của khách → lý do (JSON)</label>
                    <textarea id="rsTagMap" name="review_tag_category_map" rows="8" class="form-input font-mono text-xs" spellcheck="false" aria-describedby="rsTagMapHint" required>{{ old('review_tag_category_map', $tagMapJson) }}</textarea>
                    <p id="rsTagMapHint" class="text-xs text-slate-500 dark:text-slate-400 mt-1">Dạng {"tag": "lý_do"}; lý do là food, drink, service, ambience hoặc null (không suy ra lý do).</p>
                    @error('review_tag_category_map') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary"><i class="bi bi-floppy" aria-hidden="true"></i> Lưu cài đặt</button>
        </div>
    </form>

    {{-- Ánh xạ lý do → team --}}
    <section class="card" aria-labelledby="rsMapTitle">
        <div class="card-header flex flex-wrap items-center justify-between gap-3">
            <div><h2 id="rsMapTitle">Ánh xạ lý do → team theo chi nhánh</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Xác định đội phụ trách theo từng lý do và chi nhánh.</p></div>
            <button type="button" onclick="openModal('createMappingModal')" class="btn-primary h-9 text-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm ánh xạ</button>
        </div>
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead><tr>
                        <th class="table-th">Chi nhánh</th>
                        <th class="table-th">Lý do</th>
                        <th class="table-th">Team chịu điểm</th>
                        <th class="table-th text-center">Thao tác</th>
                    </tr></thead>
                    <tbody>
                    @forelse($mappings as $m)
                        @php
                            $mappingData = ['id' => $m->id, 'branch_id' => $m->branch_id, 'reason_category' => $m->reason_category, 'team_id' => $m->team_id];
                            $mappingLabel = ($m->branch?->name ?? '—') . ' · ' . ($reasonLabels[$m->reason_category] ?? $m->reason_category);
                        @endphp
                        <tr class="table-tr-hover">
                            <td class="table-td">{{ $m->branch?->name ?? '—' }}</td>
                            <td class="table-td">{{ $reasonLabels[$m->reason_category] ?? $m->reason_category }}</td>
                            <td class="table-td">{{ $m->team?->name ?? '—' }}</td>
                            <td class="table-td text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <button type="button" class="btn-ghost btn-sm text-amber-600 dark:text-amber-400" title="Sửa" aria-label="Sửa ánh xạ"
                                            onclick='openEditMappingModal(@json($mappingData))'>
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="btn-ghost btn-sm text-red-600 dark:text-red-400" title="Xoá" aria-label="Xoá ánh xạ"
                                            onclick='openDeleteMappingModal(@json($m->id), @json($mappingLabel))'>
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="table-td text-center py-6 text-slate-400">Chưa có ánh xạ nào — đánh giá xấu về đồ ăn/đồ uống/không gian sẽ ở trạng thái "chưa quy lỗi".</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- Client tích hợp (chỉ đọc) --}}
    <section class="card" aria-labelledby="rsClientTitle">
        <div class="card-header flex items-start gap-3"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-pcrm-50 text-pcrm-700 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-gear" aria-hidden="true"></i></span><div><h2 id="rsClientTitle">Máy khách tích hợp (chỉ đọc)</h2><p class="mt-1 text-xs font-normal text-slate-500 dark:text-slate-400">Theo dõi các kết nối đang được cấu hình.</p></div></div>
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead><tr>
                        <th class="table-th">Tên</th>
                        <th class="table-th">Key ID</th>
                        <th class="table-th text-center">Trạng thái</th>
                        <th class="table-th">Dùng lần cuối</th>
                        <th class="table-th">IP cho phép</th>
                    </tr></thead>
                    <tbody>
                    @forelse($clients as $c)
                        <tr class="table-tr-hover">
                            <td class="table-td font-medium">{{ $c->name }}</td>
                            <td class="table-td font-mono text-xs">{{ $c->key_id }}</td>
                            <td class="table-td text-center"><span class="{{ $c->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $c->is_active ? 'Hoạt động' : 'Ngừng' }}</span></td>
                            <td class="table-td text-sm">{{ $c->last_used_at?->format('d/m/Y H:i') ?? 'Chưa dùng' }}</td>
                            <td class="table-td text-xs font-mono whitespace-normal">{{ empty($c->allowed_ips) ? 'Mọi IP' : implode(', ', (array) $c->allowed_ips) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-td text-center py-6 text-slate-400">Chưa có máy khách nào</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <p class="px-4 py-3 text-xs text-slate-500 dark:text-slate-400 border-t border-slate-100 dark:border-slate-700">
                Token và khoá ký không bao giờ hiển thị ở đây. Tạo hoặc đổi bằng lệnh artisan:
                <code>php artisan integrations:client-create {tên}</code> và <code>php artisan integrations:client-rotate {key_id}</code>
                (in token/khoá ký đúng một lần).
            </p>
        </div>
    </section>
</div>
@endsection

@push('modals')
    @include('review-settings.partials.create-modal')
    @include('review-settings.partials.edit-modal')
    @include('review-settings.partials.delete-modal')
@endpush

@push('scripts')
<script>
function toggleRewardPercentFields() {
    var mode = document.getElementById('rsRewardMode');
    var box = document.getElementById('rsPercentFields');
    if (mode && box) { box.classList.toggle('hidden', mode.value === 'per_review'); }
}
function openEditMappingModal(m) {
    document.getElementById('editMappingForm').action = @json(url('/review-settings/mappings')) + '/' + m.id;
    document.querySelector('#editMappingForm [name=_edit_id]').value = m.id;
    document.getElementById('editMappingBranch').value = m.branch_id;
    document.getElementById('editMappingReason').value = m.reason_category;
    document.getElementById('editMappingTeam').value = m.team_id;
    filterMappingTeams('editMappingBranch', 'editMappingTeam', m.team_id);
    openModal('editMappingModal');
}
function openDeleteMappingModal(id, label) {
    document.getElementById('deleteMappingForm').action = @json(url('/review-settings/mappings')) + '/' + id;
    document.getElementById('deleteMappingLabel').textContent = label;
    openModal('deleteMappingModal');
}
function filterMappingTeams(branchSelectId, teamSelectId, keepValue) {
    var branch = document.getElementById(branchSelectId).value;
    var team = document.getElementById(teamSelectId);
    Array.prototype.forEach.call(team.options, function (opt) {
        if (!opt.value) { return; }
        opt.hidden = opt.disabled = (branch !== '' && opt.dataset.branch !== branch);
    });
    if (keepValue !== undefined && keepValue !== null) { team.value = keepValue; }
    else if (team.selectedOptions.length && team.selectedOptions[0].disabled) { team.value = ''; }
}
document.addEventListener('DOMContentLoaded', function () {
    ['create', 'edit'].forEach(function (p) {
        var b = document.getElementById(p + 'MappingBranch');
        if (b) { b.addEventListener('change', function () { filterMappingTeams(p + 'MappingBranch', p + 'MappingTeam'); }); }
    });
    filterMappingTeams('createMappingBranch', 'createMappingTeam');
@if($errors->any() && old('_modal'))
    @if(old('_modal') === 'editMappingModal')
    openEditMappingModal(@json($oldMapping));
    @else
    openModal(@json(old('_modal')));
    @endif
@endif
});
</script>
@endpush
