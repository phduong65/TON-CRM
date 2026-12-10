@push('scripts')
<script>
(function () {
    function syncAssetForm(root) {
        const select = root.querySelector('[data-asset-category]');
        const option = select && select.selectedOptions[0];
        const type = option && option.dataset.type ? option.dataset.type : '';
        root.querySelector('[data-asset-type]').value = type;
        const digital = root.querySelector('[data-asset-digital]');
        if (digital) digital.classList.toggle('hidden', type !== 'digital');
        return option;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const importFile = document.getElementById('assets-import-file');
        if (importFile) {
            const name = document.getElementById('assets-import-filename');
            const info = document.getElementById('assets-import-fileinfo');
            const action = document.getElementById('assets-import-action');
            const clear = document.getElementById('assets-import-clear');
            function updateImportFile() {
                const file = importFile.files[0];
                name.textContent = file ? file.name : 'Chưa chọn file';
                info.textContent = file ? (file.size / 1024 / 1024).toFixed(2) + ' MB · Sẵn sàng kiểm tra' : 'Chọn file CSV hoặc Excel từ thiết bị của bạn.';
                action.textContent = file ? 'Thay file' : 'Chọn file';
                clear.classList.toggle('hidden', !file);
            }
            importFile.addEventListener('change', updateImportFile);
            clear.addEventListener('click', function () { importFile.value = ''; updateImportFile(); importFile.focus(); });
            updateImportFile();
        }
        document.querySelectorAll('[data-asset-form]').forEach(function (root) {
            syncAssetForm(root);
            const select = root.querySelector('[data-asset-category]');
            select.addEventListener('change', function () {
                const option = syncAssetForm(root);
                const life = root.querySelector('[data-asset-life]');
                if (option && option.dataset.life && life && !life.value) life.value = option.dataset.life;
            });
            if (root.hasAttribute('data-create-asset-form')) {
                const branch = root.querySelector('[data-create-branch]');
                const status = root.querySelector('[data-create-status]');
                const disposed = root.querySelector('[data-create-disposed]');
                const hint = root.querySelector('[data-create-type-hint]');
                function updateCreateFields() {
                    Array.from(select.options).forEach(function (option) {
                        const unavailable = option.value && option.dataset.branch && branch.value && option.dataset.branch !== branch.value;
                        option.hidden = !!unavailable;
                        option.disabled = !!unavailable;
                    });
                    if (select.selectedOptions[0]?.disabled) select.value = '';
                    const option = syncAssetForm(root);
                    const type = option?.dataset.type || '';
                    hint.textContent = type ? 'Loại tài sản: ' + (type === 'digital' ? 'Phần mềm / tài khoản' : 'Tài sản vật lý') : 'Loại tài sản được xác định theo nhóm đã chọn.';
                    root.querySelector('[name="plan_name"]').required = type === 'digital';
                    root.querySelector('[name="seats"]').required = type === 'digital';
                    disposed.classList.toggle('hidden', status.value !== 'disposed');
                }
                branch.addEventListener('change', updateCreateFields);
                select.addEventListener('change', updateCreateFields);
                status.addEventListener('change', updateCreateFields);
                updateCreateFields();
            }
        });

        document.querySelectorAll('[data-handover-form]').forEach(function (form) {
            const hidden = form.querySelector('.emp-combobox-value');
            const data = JSON.parse(form.querySelector('.emp-combobox-data').textContent || '[]');
            const filter = form.querySelector('[data-handover-filter]');
            function apply() {
                const employee = data.find(function (e) { return String(e.id) === hidden.value; });
                const q = filter.value.trim().toLowerCase();
                form.querySelectorAll('[data-asset-option]').forEach(function (row) {
                    const branchOk = !employee || row.dataset.branch === String(employee.branch_id);
                    const textOk = !q || row.dataset.search.indexOf(q) !== -1;
                    const show = branchOk && textOk;
                    row.classList.toggle('hidden', !show);
                    if (!show) row.querySelector('input').checked = false;
                });
            }
            hidden.addEventListener('change', apply);
            filter.addEventListener('input', apply);
            apply();
        });
    });

    window.openEditAssetModal = function (button) {
        const a = JSON.parse(button.dataset.asset);
        const id = 'edit-asset';
        const form = document.getElementById(id + '-form');
        form.action = button.dataset.action;
        document.getElementById(id + '-id').value = a.id;
        ['code', 'name', 'asset_category_id', 'branch_id', 'purchase_date', 'original_value', 'useful_life_months', 'status', 'disposed_on',
            'condition', 'serial_no', 'vendor', 'plan_name', 'seats', 'renewal_date', 'renewal_cycle_months', 'renewal_cost', 'account_ref', 'note'].forEach(function (name) {
            if (form.elements[name]) form.elements[name].value = a[name] === null || a[name] === undefined ? '' : a[name];
        });
        syncAssetForm(form.querySelector('[data-asset-form]'));
        openModal(id);
    };
    window.openDeleteAssetModal = function (button) {
        document.getElementById('delete-asset-form').action = button.dataset.action;
        document.getElementById('delete-asset-name').textContent = button.dataset.name;
        openModal('delete-asset');
    };
    window.openRenewAssetModal = function (button) {
        document.getElementById('renew-asset-form').action = button.dataset.action;
        document.getElementById('renew-asset-id').value = button.dataset.id;
        document.getElementById('renew-asset-name').textContent = button.dataset.name;
        document.getElementById('renew-asset-cycle').textContent = button.dataset.cycle;
        document.getElementById('renew-asset-cost').value = button.dataset.cost || '';
        openModal('renew-asset');
    };
    window.openEditAssetCategoryModal = function (button) {
        const c = JSON.parse(button.dataset.category);
        const id = 'edit-asset-category';
        const form = document.getElementById(id + '-form');
        form.action = button.dataset.action;
        document.getElementById(id + '-id').value = c.id;
        form.elements['name'].value = c.name;
        form.elements['type'].value = c.type;
        form.elements['branch_id'].value = c.branch_id || '';
        form.elements['default_useful_life_months'].value = c.default_useful_life_months || '';
        form.elements['sort_order'].value = c.sort_order;
        document.getElementById(id + '-active').checked = !!c.is_active;
        openModal(id);
    };
    window.openDeleteAssetCategoryModal = function (button) {
        document.getElementById('delete-asset-category-form').action = button.dataset.action;
        document.getElementById('delete-asset-category-name').textContent = button.dataset.name;
        openModal('delete-asset-category');
    };
})();
</script>
@endpush
