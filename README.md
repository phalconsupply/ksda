# Khảo sát CNTT ngành Y tế

Khảo sát hiện trạng hạ tầng, thiết bị CNTT và nhu cầu mua sắm của các đơn vị y tế. Ứng dụng dùng PHP 8 thuần với MySQL/MariaDB và có CSDL riêng.

## Cài đặt
1. Sao chép `.env.example` thành `.env`, rồi khai báo thông tin kết nối CSDL.
2. Cấp tài khoản quản trị và tài khoản đơn vị:
   `php sql/init.php --passwords=/duong/dan/matkhau.csv --admin=<tên_quản_trị>`
   Mật khẩu chỉ được ghi vào file CSV này.
3. Apache cần bật `AllowOverride All` và `mod_rewrite`. PHP cần extension `pdo_mysql` và `zip` (để xuất Excel).

## Chuyển dữ liệu từ hệ thống KSK cũ
Chạy `php sql/migrate_from_ksk.php --src=<CSDL KSK cũ>` trước bước 2. Script giữ nguyên phiếu, lịch sử lưu và mật khẩu đơn vị đang dùng.

## Cấu trúc
- `index.php`: danh sách phiếu của đơn vị.
- `phieu.php`: nhập phiếu.
- `in.php`: bản in.
- `admin.php`: tiến độ, xuất Excel, đặt lại mật khẩu.
- `includes/khaosat_schema.php`: danh mục và cấu trúc 2 phiếu. Chỉ thêm mã mới, không đổi mã đã có dữ liệu.
