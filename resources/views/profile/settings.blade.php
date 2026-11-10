@extends('layouts.admin')

@section('title', 'Cài đặt cá nhân')
@if (!($isMobileView ?? $isMobileDevice ?? false))
    @section('page-title', 'Cài đặt cá nhân')
    @section('page-subtitle', 'Tùy chỉnh nhân vật đồng hành khi chấm công')
    @section('breadcrumb', 'Tài khoản')
@endif

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        @if ($isMobileView ?? $isMobileDevice ?? false)
            <header class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-center gap-2">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200"><i class="bi bi-gear" aria-hidden="true"></i></span>
                    <h1 class="text-base font-bold text-slate-900 dark:text-white">Cài đặt cá nhân</h1>
                </div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Tùy chỉnh nhân vật đồng hành khi chấm công</p>
            </header>
        @endif

        <section id="streak-character-settings" class="card scroll-mt-24">
            <div class="card-header">
                <h2 class="flex items-center gap-2 font-semibold text-slate-900 dark:text-white">
                    <i class="bi bi-stars text-emerald-700 dark:text-emerald-300" aria-hidden="true"></i>
                    Nhân vật streak chấm công
                </h2>
            </div>
            <div class="card-body space-y-4">
                <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">Chọn nhân vật bạn muốn đồng hành. Nhân vật lớn lên theo số ngày check-in đúng giờ trong chuỗi tháng; đổi nhân vật không làm mất chuỗi hoặc điểm rank tích luỹ.</p>
                <form method="POST" action="{{ route('profile.streak-character') }}" class="space-y-4">
                    @csrf
                    <fieldset>
                        <legend class="sr-only">Chọn nhân vật streak</legend>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                            @foreach (\App\Services\AttendanceStreakTreeService::CHARACTERS as $key => $label)
                                @php
                                    $preview = match ($key) {
                                        'penguin' => 'assets/images/streak-characters/penguin/hatchling.png',
                                        'rabbit' => 'assets/images/streak-characters/rabbit/sprout.png',
                                        'fluffy' => 'assets/images/streak-characters/fluffy/sprout.png',
                                        'duck' => 'assets/images/streak-characters/duck/sprout.png',
                                        'shin' => 'assets/images/streak-characters/shin/sprout.png',
                                        'seven_color_rabbit' => 'assets/images/streak-characters/seven_color_rabbit/sprout.png',
                                        'dog', 'cat' => 'assets/images/streak-characters/' . $key . '/sprout.png',
                                        default => 'assets/images/streak-tree/sprout.png',
                                    };
                                    $previewPath = public_path($preview);
                                @endphp
                                <label class="cursor-pointer rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-center text-sm font-semibold text-slate-800 transition hover:border-emerald-400 has-[:checked]:border-emerald-700 has-[:checked]:bg-emerald-50 has-[:checked]:ring-2 has-[:checked]:ring-emerald-200 has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-emerald-700 dark:border-slate-700 dark:bg-slate-900/50 dark:text-slate-100 dark:has-[:checked]:bg-emerald-900/30">
                                    <input type="radio" name="character" value="{{ $key }}" @checked(old('character', $user->streak_character ?? 'penguin') === $key) class="sr-only">
                                    <img src="{{ asset($preview) }}?v={{ is_file($previewPath) ? filemtime($previewPath) : 1 }}" alt="" class="mx-auto mb-2 h-20 w-20 object-contain" loading="lazy" width="80" height="80">
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('character') <p class="form-error mt-2">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary min-h-11 px-5"><i class="bi bi-floppy" aria-hidden="true"></i> Lưu nhân vật</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
@endsection
