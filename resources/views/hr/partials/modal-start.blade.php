<div id="{{ $modalId }}" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-3" role="dialog" aria-modal="true" aria-labelledby="{{ $modalId }}-heading" onclick="if(event.target === this) closeModal(this.id)">
    <div class="pcrm-modal-panel w-full {{ $modalWidth ?? 'max-w-4xl' }} rounded-2xl bg-white text-slate-800 shadow-xl dark:bg-slate-800 dark:text-slate-100">
        <header class="pcrm-modal-header flex items-center justify-between gap-4 border-b border-slate-200 p-5 dark:border-slate-700" data-modal-header>
            <h2 id="{{ $modalId }}-heading" class="text-lg font-bold">{{ $modalTitle }}</h2>
            <button type="button" class="btn-ghost" aria-label="Đóng" onclick="closeModal('{{ $modalId }}')"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
