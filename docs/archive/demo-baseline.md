# Bảng Kiểm Chứng Baseline Demo (Trước Tái Cấu Trúc)

- **Thời điểm chụp:** 2026-12-01 09:24 (+07:00)
- **Nguồn dữ liệu:** `database/database.sqlite` (chỉ đọc qua `php artisan tinker --execute`)
- **Bản sao lưu DB demo:** `storage/app/backups/demo_baseline.sqlite` (307,200 bytes — không commit)

---

## 1. Kết quả kiểm thử gốc (`php artisan test`)

- **Kết quả:** PASS 100%
- **Số lượng test:** `196 / 196` passed
- **Số assertions:** `882`
- **Thời gian chạy:** `64,111 ms` (~64.1s)

---

## 2. Số liệu tổng quan Database Demo

| Hạng mục | Số lượng |
|---|---|
| Số người dùng (`users`) | **5** |
| Số khoa/phòng (`departments`) | **19** |
| Số thiết bị (`equipment`) | **0** |

---

## 3. Danh sách Tài khoản Demo (`users`)

| ID | Email | Vai trò (`role`) | Trạng thái (`status`) | `department_id` |
|---|---|---|---|---|
| 1 | `admin@mems.local` | `admin` | `active` | `null` |
| 2 | `vattu@mems.local` | `equipment_dept` | `active` | `null` |
| 3 | `kythuat@mems.local` | `technician` | `active` | `null` |
| 4 | `khoa@mems.local` | `using_dept` | `active` | `7` |
| 5 | `giamdoc@mems.local` | `directorate` | `active` | `null` |
