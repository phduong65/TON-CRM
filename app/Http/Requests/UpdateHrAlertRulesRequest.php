<?php

namespace App\Http\Requests;

use App\Services\Hr\Inbox\HrInboxService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHrAlertRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-hr-alert-settings') ?? false;
    }

    public function rules(): array
    {
        $rules = [];
        foreach (app(HrInboxService::class)->providers() as $type => $provider) {
            $rules["rules.{$type}"] = 'nullable|array';
            $rules["rules.{$type}.enabled"] = 'nullable|boolean';
            foreach ($provider->paramRules() as $param => $def) {
                $rules["rules.{$type}.params.{$param}"] = 'nullable|'.$def['rules'];
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        $names = [];
        foreach (app(HrInboxService::class)->providers() as $type => $provider) {
            foreach ($provider->paramRules() as $param => $def) {
                $names["rules.{$type}.params.{$param}"] = $def['label'].' ('.$provider->label().')';
            }
        }

        return $names;
    }
}
