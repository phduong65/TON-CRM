# Icon

- Class `bi-*` giữ nguyên. Hình lấy từ [Reicon](https://github.com/dqev/reicon) (MIT, Copyright (c) 2025 REICON) qua `reicon.json`; tên không có trong tệp này hiện hình Bootstrap Icons (MIT).
- Reicon ghi nguồn: Solar Icons của 480 Design (CC BY 4.0) và Zappicon.
- Đổi hoặc thêm hình: sửa `reicon.json`, chạy `python scripts/build-icon-font.py`, rồi `npm run build`.
- Quay lại toàn bộ hình Bootstrap: bỏ dòng `@import './icon-font.css'` trong `resources/css/app.css` rồi build.
