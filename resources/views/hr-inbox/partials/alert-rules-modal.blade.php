@php($modalId = 'alertRulesModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Cấu hình cảnh báo'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('hr-inbox.alert-rules') }}" class="space-y-3">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @foreach($providers as $type => $provider)
            @php($conf = $effective[$type])
            <fieldset class="rounded-lg border border-slate-200 dark:border-slate-700 p-3">
                <legend class="px-1 text-xs text-slate-500">{{ $categories[$provider->category()] ?? $provider->category() }}</legend>
                <input type="hidden" name="rules[{{ $type }}][enabled]" value="0">
                <label class="flex items-center gap-2 text-sm font-medium cursor-pointer"><input type="checkbox" name="rules[{{ $type }}][enabled]" value="1" @checked(old("rules.$type.enabled", $conf['enabled'])) class="rounded border-slate-300">{{ $provider->label() }}</label>
                @if($provider->paramRules())
                    <div class="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($provider->paramRules() as $param => $def)
                            <div><label for="rule-{{ $type }}-{{ $param }}" class="block text-xs text-slate-500 mb-1">{{ $def['label'] }}</label>
                                <input id="rule-{{ $type }}-{{ $param }}" type="number" step="any" name="rules[{{ $type }}][params][{{ $param }}]" value="{{ old("rules.$type.params.$param", $conf['params'][$param] ?? '') }}" class="form-input h-9 text-sm w-full"></div>
                        @endforeach
                    </div>
                @endif
            </fieldset>
        @endforeach
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu cấu hình</button></footer>
@include('hr.partials.modal-end')
