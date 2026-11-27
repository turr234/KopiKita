# Panduan Menjalankan KOPIKITA dengan Docker di VPS

Konfigurasi Docker ini menyiapkan stack produksi yang terdiri dari:
- **`app`** (`php:8.3-fpm-alpine`): Laravel 13 + ekstensi PHP wajib (`pdo_mysql`, `gd` untuk render PNG QRIS lokal, `intl`, `bcmath`, `zip`, `opcache`) + aset hasil build Vite.
- **`web`** (`nginx:1.27-alpine`): Web server yang melayani aset statis (`public/`) dan meneruskan PHP ke `app:9000`.
- **`queue`** (`php:8.3-fpm-alpine`): Worker antrean Laravel (`queue:work`).
- **`db`** (`mysql:8.0`): Database MySQL persisten dengan volume `kopikita_mysql`.

---

## 1. File Docker yang Tersedia

- [`Dockerfile`](../Dockerfile) — Multi-stage build (Node 22 untuk Vite, Composer 2 untuk PHP dependencies, PHP 8.3 FPM + Nginx).
- [`docker-compose.yml`](../docker-compose.yml) — Orkestrasi container `app`, `web`, `queue`, dan `db`.
- [`.dockerignore`](../.dockerignore) — Mengecualikan `vendor`, `node_modules`, `public/hot`, `.env`, log, dan file test.
- [`docker/entrypoint.sh`](../docker/entrypoint.sh) — Menunggu MySQL siap, membuat `storage:link`, menjalankan migrasi otomatis, dan caching config/route/view produksi.
- [`docker/nginx/default.conf`](../docker/nginx/default.conf) — Konfigurasi Nginx container.
- [`docker/php/php.ini`](../docker/php/php.ini) — Konfigurasi PHP & OPcache produksi.
- [`.env.docker.example`](../.env.docker.example) — Template environment untuk VPS.

---

## 2. Langkah Deploy di VPS (Ubuntu / Debian)

### A. Install Docker & Docker Compose Plugin (jika belum ada)
```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER
# Logout lalu login ulang agar grup docker aktif
```

### B. Clone Repository & Siapkan `.env`
```bash
git clone <URL_REPO_ANDA> kopikita
cd kopikita
cp .env.docker.example .env
```

Edit `.env` dan isi nilai penting berikut:
- `APP_URL=https://domain-anda.com` *(jika belum pakai HTTPS, ubah sementara `SESSION_SECURE_COOKIE=false`)*
- `DB_PASSWORD` dan `DB_ROOT_PASSWORD` (isi password kuat)
- `BAIYAR_API_KEY`, `BAIYAR_WEBHOOK_SECRET`, `BAIYAR_PROJECT_ID`

Generate `APP_KEY` lalu simpan ke `.env`:
```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
```
Salin outputnya ke baris `APP_KEY=` di file `.env`.

### C. Build & Jalankan Container
```bash
docker compose up -d --build
```

Pantau log startup (`app` akan otomatis menunggu MySQL siap dan menjalankan `php artisan migrate --force`):
```bash
docker compose logs -f app
```

### D. Jalankan Seeder Awal (Opsional, Hanya Sekali Saat Database Kosong)
Jika ingin mengisi data awal (role, admin default, produk awal):
```bash
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan db:seed --class=CoffeeShopSeeder --force
```

### E. Verifikasi Container Berjalan
```bash
docker compose ps
curl -I http://127.0.0.1:8080/up
```
Jika sehat, endpoint `/up` mengembalikan `HTTP/1.1 200 OK`.

---

## 3. Menghubungkan Domain & HTTPS di VPS (Disarankan untuk Webhook Baiyar)

Baiyar mewajibkan alamat webhook berupa **HTTPS publik**. Pasang Nginx + Certbot di host VPS sebagai reverse proxy ke port container `127.0.0.1:8080`:

```nginx
server {
    listen 80;
    server_name domain-anda.com;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        client_max_body_size 20M;
    }
}
```
Aktifkan SSL gratis dengan Let's Encrypt:
```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d domain-anda.com
```
Setelah HTTPS aktif:
1. Pastikan `APP_URL=https://domain-anda.com` dan `SESSION_SECURE_COOKIE=true` di `.env`, lalu restart container:
   ```bash
   docker compose up -d --force-recreate app queue
   ```
2. Daftarkan endpoint webhook di Dashboard Baiyar ke:
   `https://domain-anda.com/baiyar/webhook`

---

## 4. Perintah Operasional Sehari-hari

- **Update kode dari Git & rebuild**:
  ```bash
  git pull
  docker compose up -d --build
  ```
- **Lihat log Laravel**:
  ```bash
  docker compose exec app tail -n 100 storage/logs/laravel.log
  ```
- **Backup database MySQL**:
  ```bash
  docker compose exec db mysqldump -u"$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE" > backup_$(date +%F).sql
  ```
- **Hentikan semua container (data DB & storage tetap aman di volume)**:
  ```bash
  docker compose down
  ```
