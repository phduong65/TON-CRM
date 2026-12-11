<?php

namespace App\Http\Controllers;

use App\Support\Navigation\SidebarMenu;
use Illuminate\Http\RedirectResponse;

/**
 * Lối vào riêng `/hr` của khu vực Nhân sự & Lương. Route đã chặn bằng `can:access-hr`; controller chỉ chọn
 * trang đầu tiên user có quyền (dùng đúng bộ quyền của sidebar HR); không có mục HR nào thì 403, không lộ gì thêm.
 */
class HrHomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        $user = auth()->user();

        if ($user->can('view-hr-dashboard')) {
            return redirect()->route('hr-dashboard.index');
        }

        $url = SidebarMenu::firstHrUrl($user);
        abort_if($url === null, 403);

        return redirect()->to($url);
    }
}
