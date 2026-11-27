# Khảo sát CNTT ngành Y tế — ghi chú cho agent

Ứng dụng viết bằng PHP 8 thuần (không framework) + MySQL/MariaDB, có CSDL riêng tên `khaosat`. Xem README.md.
- Local: XAMPP chạy tại `C:\xampp\htdocs\khaosat` (http://localhost/khaosat/), CSDL MariaDB `khaosat`, user root, không mật khẩu.
- Mật khẩu tài khoản local nằm trong `D:\SYT\khaosat_matkhau_local.csv`. Không commit, không in ra.
- Giao tiếp với người dùng bằng tiếng Việt, ngắn gọn.

## Production hiện tại: vnemr.com (VPS 103.110.87.80)

Từ 27/11/2026, `https://vnemr.com/khaosat/` chạy **dự án này** (repo `phalconsupply/ksda`, nhánh main), clone tại `/var/www/khaosat`.
- `Alias /khaosat /var/www/khaosat` khai trong `ksk.conf` và `ksk-le-ssl.conf` (khối `# === KHAO SAT`).
- CSDL `khaosat`, user MySQL `khaosat`@localhost. `.env` có quyền root:www-data 640.
- Cập nhật mã nguồn: `cd /var/www/khaosat && git pull` (sau khi người dùng đồng ý deploy).
- Bản cũ `/var/www/ksk/khaosat` (repo KSK) vẫn còn nhưng không được dùng nữa. Bảng `ks_*` trong `ksk_lamdong` là dữ liệu cũ, đã chép sang `khaosat`. Bản sao lưu nằm ở `/root/backup/`.

### SSH
- Máy chủ chỉ cho đăng nhập bằng key; đăng nhập bằng mật khẩu đã tắt.
- User là `root`. Private key nằm trên máy admin tại `~/.ssh/ksk_vnemr` (`%USERPROFILE%\.ssh\ksk_vnemr`).
- Dùng OpenSSH của Windows:
  ```
  /c/Windows/System32/OpenSSH/ssh.exe -i ~/.ssh/ksk_vnemr -o IdentitiesOnly=yes -o ConnectTimeout=15 -o BatchMode=yes root@103.110.87.80 '<lệnh>'
  scp -i ~/.ssh/ksk_vnemr -o IdentitiesOnly=yes <file> root@103.110.87.80:/duong/dan/
  ```
- Không dùng `plink -pw`, vì máy chủ chỉ nhận publickey.
- Cổng 22 thường xuyên bị dò mật khẩu. Hãy gộp lệnh vào một phiên, đừng mở nhiều kết nối liên tiếp.

### Máy chủ
- Hệ điều hành và phần mềm: Ubuntu 22.04, PHP 8.1, MySQL 8.0 (bật ONLY_FULL_GROUP_BY). Truy vấn GROUP BY phải hợp lệ chuẩn, vì local MariaDB không bắt lỗi này.
- Mã nguồn web: `/var/www/ksk`. File `.env` trong đó có `DB_NAME=ksk_lamdong`. Root dùng được `mysql` qua socket mà không cần mật khẩu.
- Dữ liệu khảo sát thật nằm ở CSDL `ksk_lamdong`, các bảng `ks_units` (49 đơn vị), `ks_responses`, `ks_response_log`. Tài khoản dvN và admin nằm trong `ksk_users`.
- Apache đang bật bảo trì bằng file `/etc/apache2/maintenance.flag`: mọi đường dẫn trả trang "đã chuyển địa chỉ" (503), trừ các ngoại lệ khai trong `/etc/apache2/sites-enabled/ksk.conf` và `ksk-le-ssl.conf`, trong đó có `khaosat`.
  - Khi sửa vhost: sao lưu file `.bak-…` trước, chạy `apachectl configtest`, rồi mới `systemctl reload apache2`.
- Repo GitHub để private. VPS pull bằng deploy key chỉ đọc `~/.ssh/github_deploy`.

### Quy tắc
- Lệnh chỉ đọc (xem log, trạng thái, SELECT) thì được chạy.
- Các thao tác sau phải hỏi người dùng trước: deploy, ghi DB, sửa cấu hình, xoá file. Sao lưu trước khi làm thao tác có thể mất dữ liệu (`mysqldump`, `cp .bak`).
- Không in ra mật khẩu, nội dung `.env`, mã băm mật khẩu hay số điện thoại.

### Chuyển sang dự án này (đã làm bước 1–4 ngày 27/11/2026, còn việc gỡ `khaosat/` khỏi repo KSK)
1. Tạo CSDL `khaosat` và user MySQL riêng. Đưa mã nguồn lên một thư mục riêng (không ghi đè `/var/www/ksk/khaosat`), rồi tạo `.env`.
2. Chạy `php sql/migrate_from_ksk.php --src=ksk_lamdong`. Script giữ nguyên id, phiếu và lịch sử, mật khẩu ksNN/dvN và admin KSK.
3. Chạy `php sql/init.php --passwords=<file ngoài web root>` để cấp tài khoản cho đơn vị nào còn thiếu.
4. Trỏ đường dẫn `/khaosat` sang thư mục mới, giữ ngoại lệ bảo trì. Sau khi kiểm tra xong, mới gỡ `khaosat/` khỏi repo KSK.
