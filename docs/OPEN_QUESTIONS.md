# Câu Hỏi Mở (Chờ BA Xác Nhận)

## 1. Quyền xuất Excel Báo cáo Tổng hợp Hồ sơ Thiết bị (`DocumentReportIndex`)
- **Ngày ghi nhận:** 2026-12-02
- **Bối cảnh:** Trong `RolePermissionSeeder`, quyền `equipment.export` (`EquipmentPolicy::export`) chỉ được cấp cho 3 vai trò: `admin`, `equipment_dept`, `directorate`. Vai trò `using_dept` (Khoa sử dụng) và `technician` (Kỹ thuật viên) không có quyền `equipment.export`, nhưng `using_dept` được phép xem trang `/reports/documents` trong phạm vi khoa mình.
- **Quyết định tạm thời (Phương án 2):**
  - Cho phép vai trò `using_dept` (đã được gán `department_id`) **xuất Excel báo cáo hồ sơ chỉ riêng trong phạm vi khoa mình**.
  - Vai trò `using_dept` chưa có `department_id` và vai trò `technician` **không được xuất Excel** (chặn `403` và ẩn nút xuất).
  - Các vai trò `admin`, `equipment_dept`, `directorate` xuất Excel theo `EquipmentPolicy::export`.
- **Cần BA xác nhận:** Chốt chính thức giữa việc giữ ngoại lệ cho `using_dept` xuất Excel khoa mình hay thu hồi hoàn toàn về thuần `EquipmentPolicy::export`.
