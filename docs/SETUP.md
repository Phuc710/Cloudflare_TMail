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

## 7. Tự Động Triển Khai Từ GitHub Private (Auto-Deploy Full Step-by-Step)

Trước khi đẩy code lên GitHub, luôn biên dịch tài nguyên tĩnh ở máy local:
```powershell
npm run build
```

### Cách A: Shared Hosting / DirectAdmin (Không có SSH hoặc PHP tắt `exec()`) — Khuyên dùng

> **Vì sao chọn cách này?** Trên đa số shared hosting (như LiteSpeed/CloudLinux), PHP khóa `exec()`, `shell_exec()`, `proc_open()`. DirectAdmin tích hợp sẵn **Git Manager** chạy ở tầng hệ thống nên pull được repo Private và tự bung ra `public_html` mà không cần SSH Terminal hay `exec()`.

#### Step 1: Tạo cặp SSH Deploy Key trên máy Windows
Chạy bằng PowerShell (dùng `ssh-keygen.exe` đi kèm Git for Windows, không đặt passphrase):
```powershell
New-Item -ItemType Directory -Force "$env:USERPROFILE\.ssh" | Out-Null
& "C:\Program Files\Git\usr\bin\ssh-keygen.exe" -t ed25519 -C "kaimail-deploy" -f "$env:USERPROFILE\.ssh\kaimail_deploy" -N '""'
```
Copy **Public Key** (`.pub`) chuẩn 1 dòng vào clipboard (tránh bị xuống dòng khi copy từ terminal):
```powershell
(Get-Content "$env:USERPROFILE\.ssh\kaimail_deploy.pub" -Raw).Trim() | Set-Clipboard
```

#### Step 2: Gắn Public Key vào GitHub (`Deploy keys`)
1. Vào repo GitHub → **Settings → Deploy keys → Add deploy key**.
2. **Title**: `directadmin-hosting`
3. **Key**: bấm `Ctrl+V` dán nội dung `.pub` vừa copy (bắt đầu bằng `ssh-ed25519 AAAA...`).
4. Không cần tick *Allow write access* → bấm **Add key**.

#### Step 3: Upload Private Key lên Hosting & Set Permissions `600`
1. Mở **DirectAdmin → File Manager** → đi tới thư mục **nằm ngoài `public_html`**, ví dụ:
   `/domains/<ten-mien-cua-ban>/`
2. Bấm **New Folder** tạo thư mục `.ssh`.
3. Mở `.ssh` → **Upload** file Private Key `C:\Users\KAI\.ssh\kaimail_deploy` (file **không** có đuôi `.pub`).
4. Chọn file `kaimail_deploy` → **Set Permissions** → nhập **`600`** (`-rw-------`) → **SAVE**.

> [!IMPORTANT]
> Tuyệt đối **không** upload file `kaimail_deploy` vào trong `public_html`, và **bắt buộc** quyền phải là `600` (nếu để `644`, SSH sẽ từ chối khóa).

#### Step 4: Tạo Git Repository trên DirectAdmin
1. Vào **DirectAdmin → Advanced Features → Git → Initialize Repository**.
2. Điền đúng 4 trường:
   - **Name**: tên định danh repo trên hosting (ví dụ: `kaimail`)
   - **Remote**: `git@github.com:<username>/<repo>.git`
   - **Keyfile** *(đường dẫn tương đối, **không** có dấu `/` ở đầu)*:
     ```text
     domains/<ten-mien-cua-ban>/.ssh/kaimail_deploy
     ```
   - **Deploy dir**:
     ```text
     public_html
     ```
   - **Deploy branch**: `main`
3. Bấm **CREATE REPOSITORY**.
4. Mở phần **Info** của repo vừa tạo → copy dòng **`webhook url`** (dạng `https://<host>:2222/api/git/user/<user>/uuid/<uuid>/webhook`).

#### Step 5: Gắn Webhook trên GitHub
1. Vào **GitHub → Settings → Webhooks → Add webhook**:
   - **Payload URL**: dán đúng **`webhook url`** vừa copy từ DirectAdmin Git.
   - **Content type**: chọn **`application/json`**.
   - **Secret**: **để trống** *(DirectAdmin xác thực qua `uuid` trong URL)*.
   - **SSL verification**: chọn **Enable SSL verification**.
   - **Which events**: chọn **Just the push event.** + tick **Active**.
2. Bấm **Add webhook**.
3. Vào tab **Recent Deliveries** → kiểm tra gói `ping` / `push` trả về **`Response 204`** (tick xanh) là auto-deploy đã hoạt động!

#### Step 6: Lần đầu chạy trên Hosting mới (`.env` & Database)
1. Trong `public_html`, tạo file `.env` từ `.env.example` và điền thông số DB, `APP_BASE_URL`, `ADMIN_ACCESS_KEY`, `API_ACCESS_KEY`, `API_SECRET_KEY`, `WEBHOOK_SECRET`.
2. Mở **DirectAdmin → Databases → phpMyAdmin** → chọn DB → tab **Import** → chọn file [data.sql](../data.sql) để khởi tạo đủ 8 bảng chuẩn.

#### Step 7: Quy trình đẩy code hằng ngày từ Local
Mỗi lần sửa code xong, chạy đúng chuỗi lệnh sau tại thư mục project:
```powershell
npm run build
git status
git add -A
git commit -m "feat: mo ta thay doi"
git push origin main
```
Sau `git push`, GitHub tự gọi Webhook của DirectAdmin → DirectAdmin kéo code từ repo Private và bung thẳng vào `public_html` trong ~2–4 giây.

#### Xử lý nhanh các lỗi hay gặp ở Cách A
| Lỗi gặp phải | Nguyên nhân | Cách sửa |
|---|---|---|
| `ssh-keygen : The term 'ssh-keygen' is not recognized` | `ssh-keygen` chưa nằm trong `PATH` Windows | Gọi trực tiếp `& "C:\Program Files\Git\usr\bin\ssh-keygen.exe"` như Step 1. |
| `Key is invalid. You must supply a key in OpenSSH public key format` | Dán nhầm Private Key hoặc bị xuống dòng khi copy | Dùng `Set-Clipboard` ở Step 1 rồi dán vào GitHub Deploy keys. |
| `Identity file ... File name too long` | Dán nội dung key vào ô `Keyfile` | Ô `Keyfile` phải điền **đường dẫn file** trên server, không dán text key. |
| `Bad Request: keyfile: must be relative` | Đường dẫn `Keyfile` có dấu `/` ở đầu | Bỏ dấu `/` đầu tiên (dùng `domains/<domain>/.ssh/kaimail_deploy`). |
| Webhook `Response 500` trên GitHub | `deploy dir` điền nhầm URL GitHub, hoặc dùng `webhook url` cũ sau khi tạo lại repo | Sửa `deploy dir` = `public_html`; copy lại `webhook url` mới nhất từ DirectAdmin sang GitHub rồi bấm **Redeliver**. |

---

### Cách B: VPS / Server tự chủ có bật PHP `exec()`, `git`, `ssh`, `bash`
Nếu server cho phép PHP chạy shell (hoặc dùng Cron Job):
1. Tạo SSH Deploy Key trên server (`~/.ssh/kaimail_deploy`, chmod `600`) và gắn `.pub` vào GitHub **Deploy keys**.
2. Cấu hình trong `.env` trên server:
   ```ini
   DEPLOY_WEBHOOK_SECRET=chuoi_64_ky_tu_hex_ngau_nhien
   DEPLOY_BRANCH=main
   ```
3. Trên GitHub Webhook, trỏ **Payload URL** về `https://<domain>/api/deploy.php` (`Content type: application/json`, **Secret** = `DEPLOY_WEBHOOK_SECRET`).
4. Endpoint [api/deploy.php](../api/deploy.php) xác thực `X-Hub-Signature-256`, lọc đúng branch và gọi [git_deploy.sh](../git_deploy.sh) (có khóa `flock`, ghi log tại `storage/logs/deploy.log`). Nếu không dùng webhook, có thể chạy `bash git_deploy.sh` qua Cron Job.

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
