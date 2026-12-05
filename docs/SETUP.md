# Hướng Dẫn Cài Đặt & Triển Khai (Setup & Deployment)

Tài liệu này hướng dẫn chi tiết từng bước cài đặt, cấu hình môi trường và triển khai hệ thống KaiMail trên máy chủ thực tế.

---

## 1. Yêu Cầu Môi Trường (Prerequisites)

- **PHP**: Phiên bản tối thiểu **PHP 8.2**.
  - Các extension bắt buộc: `pdo`, `pdo_mysql`, `mbstring`, `openssl`, `json`.
- **Cơ sở dữ liệu**: MySQL 5.7+ hoặc MariaDB 10.3+.
- **Máy chủ Web**: Apache 2.4+ (có bật `mod_rewrite`) hoặc Nginx 1.18+.
- **Tên miền**: Đã kích hoạt trên Cloudflare để sử dụng Email Routing.

---

## 2. Cấu Hình Tệp Môi Trường (`.env`)

Tạo tệp `.env` tại thư mục gốc từ mẫu `.env.example`:
```bash
cp .env.example .env
```

Cấu hình các thông số quan trọng:

```ini
# --- ỨNG DỤNG ---
APP_ENV=production
APP_BASE_URL=https://tmail.kaishop.id.vn
APP_TIMEZONE=Asia/Ho_Chi_Minh
DISPLAY_ERRORS=false
EXPOSE_ERROR_DETAILS=false

# --- CƠ SỞ DỮ LIỆU ---
DB_HOST=localhost
DB_NAME=kaimail
DB_USER=your_db_user
DB_PASS=your_db_password
DB_CHARSET=utf8mb4
DB_TIMEZONE=+07:00

# --- KHÓA BẢO MẬT HỆ THỐNG ---
# Khóa đăng nhập Admin (/admin/login)
ADMIN_ACCESS_KEY=TaoChuoiNgauNhienDaiItNhat32KyTu

# Cặp khóa cho Bot & Client gọi API qua HMAC
API_ACCESS_KEY=ChuoiHexNgauNhien64KyTuLamAccessKey
API_SECRET_KEY=ChuoiHexNgauNhien64KyTuLamSecretKey

# Khóa bí mật giao tiếp giữa Cloudflare Worker và Backend
WEBHOOK_SECRET=ChuoiNgauNhienBiMatChoCloudflareWorker

# --- AUTO-DEPLOY WEBHOOK (chỉ dùng cho VPS/server có exec()) ---
DEPLOY_WEBHOOK_SECRET=ChuoiHexNgauNhien64KyTuChoGitHubWebhook
DEPLOY_BRANCH=main
```

---

## 3. Khởi Tạo Cơ Sở Dữ Liệu

1. Tạo database rỗng (`utf8mb4_unicode_ci`) qua phpMyAdmin / DirectAdmin hoặc MySQL CLI:
```sql
CREATE DATABASE `kaimail` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

2. Nhập toàn bộ 8 bảng chuẩn (`domains`, `emails`, `messages`, `api_tokens`, `settings`, `qr_presets`, `ad_campaigns`, `ad_events`) từ tệp [data.sql](../data.sql) (file đã tương thích MySQL 5.7+/8.0+ và MariaDB 10.3+, có thể import trực tiếp qua phpMyAdmin mà không cần quyền `CREATE DATABASE` hay `EVENT`):
```bash
mysql -u root -p kaimail < data.sql
```

3. Thêm hoặc bật tên miền chính của bạn trong bảng `domains` (hoặc qua trang `/admin/domains`):
```sql
INSERT IGNORE INTO `domains` (`domain`, `is_active`, `type`) VALUES ('kaishop.id.vn', 1, 'system');
```

---

## 4. Phân Quyền Thư Mục Lưu Trữ (`storage/`)

Thư mục `storage/` dùng để ghi log nhận thư và lưu trữ cache rate limit/nonce. Cần cấp quyền ghi cho Web Server:

```bash
chmod -R 775 storage/
chown -R www-data:www-data storage/
```

---

## 5. Cấu Hình Máy Chủ Web

### 5.1. Apache
Đảm bảo đã kích hoạt module `mod_rewrite`:
```bash
sudo a2enmod rewrite
sudo systemctl restart apache2
```
Tệp [.htaccess](../.htaccess) tại thư mục gốc sẽ tự động chuyển hướng các đường dẫn `/api/...` về [api/index.php](../api/index.php).

### 5.2. Nginx
Cấu hình VirtualHost mẫu cho Nginx:

```nginx
server {
    listen 80;
    server_name kaishop.id.vn;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name kaishop.id.vn;
    root /var/www/kaimail;
    index index.php index.html;

    ssl_certificate /path/to/fullchain.pem;
    ssl_certificate_key /path/to/privkey.pem;

    # Chặn truy cập trực tiếp vào các file nhạy cảm
    location ~ /\.(env|git|htaccess) {
        deny all;
        return 404;
    }

    location ~ ^/(storage|config|docs)/ {
        deny all;
        return 404;
    }

    # Định tuyến API
    location /api/ {
        try_files $uri $uri/ /api/index.php?$query_string;
    }

    # Xử lý PHP
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

---

## 6. Tích Hợp Cloudflare Email Routing & Worker

### Bước 1: Bật Email Routing trên Cloudflare
1. Truy cập Cloudflare Dashboard -> chọn tên miền (ví dụ: `kaishop.id.vn`).
2. Vào tab **Email** -> **Email Routing**.
3. Làm theo hướng dẫn của Cloudflare để thêm các bản ghi DNS `MX` và `TXT` (SPF).

### Bước 2: Tạo và Triển Khai Cloudflare Worker
1. Vào **Workers & Pages** -> Bấm **Create Application** -> **Create Worker**.
2. Đặt tên worker (ví dụ: `kaimail-worker`).
3. Dán toàn bộ mã nguồn từ tệp [cloudflare-worker.js](../cloudflare-worker.js) vào trình soạn thảo và bấm **Deploy**.
4. Vào tab **Settings** của Worker -> chọn **Variables**:
   - Thêm biến `BACKEND_URL`: `https://kaishop.id.vn/api/webhook/receive-email.php`
   - Thêm biến `WEBHOOK_SECRET`: Nhập chính xác chuỗi `WEBHOOK_SECRET` đã cài đặt trong file `.env`.

### Bước 3: Cấu Hình Routing Rule
1. Quay lại Cloudflare Dashboard -> Tên miền -> **Email Routing** -> tab **Routing rules**.
2. Ở phần **Catch-all address**:
   - Bấm **Edit**.
   - Action: Chọn **Send to a Worker**.
   - Destination: Chọn worker `kaimail-worker`.
   - Bấm **Save**.

---

## 7. Tự Động Triển Khai Từ GitHub Private (Auto-Deploy)

Trước khi đẩy code lên GitHub, luôn biên dịch tài nguyên tĩnh ở máy local:
```bash
npm run build
```

### Cách A: Shared Hosting / DirectAdmin (Không có SSH hoặc PHP tắt `exec()`) — Khuyên dùng
DirectAdmin xử lý `git pull` trực tiếp ở tầng panel nên không phụ thuộc hàm PHP `exec()`:
1. Tạo cặp SSH Deploy Key (trên máy local bằng Git `ssh-keygen`):
   ```powershell
   New-Item -ItemType Directory -Force "$env:USERPROFILE\.ssh" | Out-Null
   & "C:\Program Files\Git\usr\bin\ssh-keygen.exe" -t ed25519 -C "kaimail-deploy" -f "$env:USERPROFILE\.ssh\kaimail_deploy" -N '""'
   ```
2. Vào **GitHub → Settings → Deploy keys → Add deploy key**: dán nội dung file `.pub` (chỉ đọc).
3. Qua **File Manager** trên DirectAdmin, upload file Private Key (`kaimail_deploy`, không đuôi `.pub`) vào thư mục nằm **ngoài `public_html`** (ví dụ `domains/<domain>/.ssh/kaimail_deploy`) và đặt quyền **`600`** (`-rw-------`).
4. Vào **DirectAdmin → Advanced Features → Git → Initialize Repository**:
   - **Remote**: `git@github.com:<user>/<repo>.git`
   - **Keyfile** *(đường dẫn tương đối, không có `/` ở đầu)*: `domains/<domain>/.ssh/kaimail_deploy`
   - **Deploy dir**: `public_html`
   - **Deploy branch**: `main`
5. Copy **Webhook URL** mà DirectAdmin cấp (dạng `https://<host>:2222/api/git/user/.../webhook`) dán vào **GitHub → Settings → Webhooks → Add webhook** (`Content type: application/json`, sự kiện `Just the push event`, để trống Secret).

### Cách B: VPS / Server có bật PHP `exec()`, `git`, `ssh`, `bash`
Nếu server cho phép PHP chạy shell hoặc có Cron Job:
1. Gắn SSH Deploy Key trên server (`~/.ssh/kaimail_deploy`, chmod `600`) và đặt `DEPLOY_WEBHOOK_SECRET` + `DEPLOY_BRANCH=main` trong `.env`.
2. Trên GitHub Webhook, trỏ **Payload URL** về `https://<domain>/api/deploy.php` (`Content type: application/json`, **Secret** khớp `DEPLOY_WEBHOOK_SECRET`).
3. Endpoint [api/deploy.php](../api/deploy.php) sẽ xác thực `X-Hub-Signature-256`, lọc đúng branch và chạy [git_deploy.sh](../git_deploy.sh) (ghi log tại `storage/logs/deploy.log`). Nếu không dùng webhook, có thể chạy `bash git_deploy.sh` qua Cron Job.

---

## 8. Kiểm Tra Sau Cài Đặt

```bash
php -l index.php
php scripts/migrate.php
```

---

## 9. Bảng Xử Lý Sự Cố (Troubleshooting)

| Vấn đề | Nguyên nhân | Cách khắc phục |
|---|---|---|
| **HTTP 500 Internal Server Error** | Sai thông tin kết nối DB hoặc chưa có `.env`. | Kiểm tra `DB_HOST`, `DB_USER`, `DB_PASS` trong file `.env`. Mở file log lỗi của máy chủ web. |
| **Worker không đẩy thư về được** | Sai `WEBHOOK_SECRET` hoặc sai URL backend. | Kiểm tra biến `WEBHOOK_SECRET` trong Worker Settings và đối chiếu với file `.env`. Xem log tại `storage/logs/webhook.log`. |
| **HTTP 401 Unauthorized khi gọi API** | Sai lệch thời gian hệ thống hoặc sai chữ ký HMAC. | Đảm bảo máy client đồng bộ giờ qua NTP (`abs(time() - ts) <= 300s`). Kiểm tra lại thuật toán ký chữ ký. |
| **HTTP 403 Forbidden khi xem thư** | Tham số `email` không trùng với người nhận trong DB. | Đây là tính năng bảo mật chống đọc trộm IDOR của hệ thống. Client phải truyền kèm `email` chính xác của hộp thư. |
| **Không đăng nhập được Admin** | Chưa nhập đúng `ADMIN_ACCESS_KEY`. | Đăng nhập tại `/admin/login.php` bằng mật khẩu là chuỗi `ADMIN_ACCESS_KEY` trong `.env`. |
