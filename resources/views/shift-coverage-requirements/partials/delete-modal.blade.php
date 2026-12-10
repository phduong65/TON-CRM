<x-modal id="deleteRequirementModal" title="Xác nhận xoá quy tắc định biên" icon="bi-exclamation-triangle" method="DELETE" action="" form-id="deleteRequirementForm">
    <p class="text-sm text-slate-600 dark:text-slate-300">
        Bạn có chắc chắn muốn xoá quy tắc định biên <strong id="deleteRequirementName" class="text-slate-900 dark:text-white"></strong>?
        Lịch sử tính định biên của các tuần cũ có thể bị thay đổi.
    </p>
    <x-slot:footer>
        <div class="flex items-center gap-2">
            <button type="button" onclick="closeModal('deleteRequirementModal')" class="btn-secondary">Huỷ</button>
            <button type="submit" class="btn-danger">Xác nhận xoá</button>
        </div>
    </x-slot:footer>
</x-modal>
