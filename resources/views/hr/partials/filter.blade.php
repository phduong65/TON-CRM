<form method="GET" class="card mb-5 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48 flex-1"><label for="hr-search" class="form-label">Tìm kiếm</label><input id="hr-search" name="search" class="form-input" value="{{ request('search') }}" placeholder="Nhập mã hoặc tiêu đề..."></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Tìm</button>
    <a href="{{ url()->current() }}" class="btn-ghost">Xóa lọc</a>
</form>
