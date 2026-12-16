@props(['pose' => 'welcome', 'outlined' => false, 'attendanceTree' => null])
@php
    $user = auth()->user();
    $character = $user?->streak_character ?? 'penguin';
    $character = array_key_exists($character, \App\Services\AttendanceStreakTreeService::CHARACTERS)
        ? $character
        : 'penguin';
    if ($attendanceTree === null && $user) {
        $attendanceTree = request()->attributes->get('mascot_attendance_tree');
        if ($attendanceTree === null) {
            $employeeId = $user->employee()->value('id');
            $attendanceTree = $employeeId
                ? app(\App\Services\AttendanceStreakTreeService::class)->forEmployee($employeeId, character: $character)
                : [];
            request()->attributes->set('mascot_attendance_tree', $attendanceTree);
        }
    }
    $image = $attendanceTree['image'] ?? match ($character) {
        'tree' => 'assets/images/streak-tree/sprout.png',
        'penguin' => 'assets/images/streak-characters/penguin/hatchling.png',
        default => 'assets/images/streak-characters/' . $character . '/sprout.png',
    };
@endphp
<span {{ $attributes->merge(['class' => 'inline-block shrink-0']) }}
      aria-hidden="true"
      style="background-image: url('{{ asset($image) }}'); background-size: contain; background-position: center; background-repeat: no-repeat; @if ($outlined) filter: drop-shadow(1px 0 0 rgba(255,255,255,.8)) drop-shadow(-1px 0 0 rgba(255,255,255,.8)) drop-shadow(0 1px 0 rgba(255,255,255,.8)) drop-shadow(0 -1px 0 rgba(255,255,255,.8)); @endif"></span>
