{{-- Dùng data-employee-drawer trên link employees.show để mở hồ sơ trong panel. --}}
<div data-employee-drawer-panel class="fixed inset-0 z-[90] hidden" role="dialog" aria-modal="true" aria-label="Hồ sơ nhân viên">
    <div class="absolute inset-0 bg-slate-950/50" data-employee-drawer-close></div>
    <div class="absolute inset-y-0 right-0 flex w-full max-w-5xl flex-col bg-white shadow-2xl dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 dark:border-slate-700"><span class="inline-flex items-center gap-2 text-sm font-bold text-slate-700 dark:text-slate-200"><i class="bi bi-person-vcard text-pcrm-600 dark:text-pcrm-300" aria-hidden="true"></i> Hồ sơ nhân viên</span><button type="button" data-employee-drawer-close class="btn-secondary btn-sm" aria-label="Đóng hồ sơ nhân viên"><i class="bi bi-x-lg" aria-hidden="true"></i> Đóng</button></div>
        <iframe id="employeeDrawerFrame" title="Chi tiết hồ sơ nhân viên" class="min-h-0 w-full flex-1 border-0"></iframe>
    </div>
</div>
<script>
(function () {
    const drawer = document.querySelector('[data-employee-drawer-panel]');
    const frame = document.getElementById('employeeDrawerFrame');
    const employeePath = new URL(@json(route('employees.show', ['employee' => '__employee__'])), location.href).pathname.split('__employee__');
    let trigger = null;
    function closeDrawer() { drawer.classList.add('hidden'); frame.removeAttribute('src'); document.body.classList.remove('overflow-hidden'); if (trigger) trigger.focus(); }
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a[href]');
        const destination = link ? new URL(link.href, location.href) : null;
        const employeeId = destination && employeePath.length === 2 && destination.pathname.startsWith(employeePath[0]) && destination.pathname.endsWith(employeePath[1]) ? destination.pathname.slice(employeePath[0].length, employeePath[1] ? -employeePath[1].length : undefined) : '';
        const isEmployee = destination && destination.origin === location.origin && /^\d+$/.test(employeeId);
        if (link && isEmployee && destination.pathname !== location.pathname && (!link.target || link.target === '_self') && !link.hasAttribute('download') && !event.defaultPrevented && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault(); trigger = link;
            const url = new URL(link.href, location.href); url.searchParams.set('drawer', '1'); frame.src = url.href;
            drawer.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); drawer.querySelector('button[data-employee-drawer-close]').focus();
        } else if (event.target.closest('[data-employee-drawer-close]')) closeDrawer();
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && !drawer.classList.contains('hidden')) closeDrawer(); });
})();
</script>
