<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateHrAlertRulesRequest;
use App\Models\HrAlertRule;
use App\Services\Hr\Inbox\HrInboxService;
use Illuminate\Support\Facades\DB;

class HrAlertRulesController extends Controller
{
    public function update(UpdateHrAlertRulesRequest $request, HrInboxService $service)
    {
        $input = $request->validated()['rules'] ?? [];
        $user = $request->user();

        DB::transaction(function () use ($input, $service, $user) {
            $before = [];
            $after = [];
            foreach ($service->providers() as $type => $provider) {
                $defaults = $provider->defaults();
                $current = $service->effective($provider);
                $before[$type] = $current;

                if (! array_key_exists($type, $input)) {
                    $after[$type] = $current;

                    continue;
                }
                $row = $input[$type];
                $params = $defaults['params'];
                foreach ($params as $name => $default) {
                    $value = $row['params'][$name] ?? null;
                    $params[$name] = $value === null || $value === '' ? $current['params'][$name] : (is_numeric($value) ? $value + 0 : $value);
                }
                $new = ['enabled' => (bool) ($row['enabled'] ?? false), 'params' => $params];
                $after[$type] = $new;

                HrAlertRule::updateOrCreate(['type' => $type], ['is_enabled' => $new['enabled'], 'params' => $params ?: null, 'updated_by' => $user->id]);
            }
            activity()->causedBy($user)->inLog('hr_inbox')->withProperties(['before' => $before, 'after' => $after])->log('updated_hr_alert_rules');
        });

        return redirect()->route('hr-inbox.index')->with('success', 'Đã lưu cấu hình cảnh báo.');
    }
}
