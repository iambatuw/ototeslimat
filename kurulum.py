#!/usr/bin/env python3
"""
Ototeslimat — Sıfırdan Otomatik VPS Kurulum Scripti (v6).

- pipefail kaldırıldı (SIGPIPE / exit 141 sorunu çözüldü).
- PHP 8.3 kontrolü sadece "Candidate:" satırını okur.
- packages.sury.org Deb822 formatında, anahtar apt.gpg'den.
- Fallback yok; PHP 8.3 zorunlu.
"""

from __future__ import annotations

import getpass
import os
import secrets
import shlex
import string
import subprocess
import sys


def ensure_paramiko():
    try:
        import paramiko  # noqa: F401
        return paramiko
    except ImportError:
        print("[*] 'paramiko' kütüphanesi bulunamadı, otomatik kuruluyor...")
        subprocess.check_call([sys.executable, "-m", "pip", "install", "paramiko"])
        import paramiko  # noqa: F401
        return paramiko


def ask(prompt: str, default: str | None = None, required: bool = False) -> str:
    suffix = f" [{default}]" if default else ""
    while True:
        val = input(f"{prompt}{suffix}: ").strip()
        if not val and default is not None:
            return default
        if val or not required:
            return val
        print("  ! Bu alan boş bırakılamaz.")


def ask_secret(prompt: str, default: str | None = None) -> str:
    suffix = " [otomatik üret]" if default == "__AUTO__" else ""
    val = getpass.getpass(f"{prompt}{suffix}: ").strip()
    return val


def generate_password(length: int = 16) -> str:
    alphabet = string.ascii_letters + string.digits
    while True:
        pwd = "".join(secrets.choice(alphabet) for _ in range(length))
        if any(c.islower() for c in pwd) and any(c.isupper() for c in pwd) and any(c.isdigit() for c in pwd):
            return pwd


def build_remote_script(cfg: dict[str, str]) -> str:
    q = shlex.quote

    domain = cfg["domain"]
    server_name = f"{domain} www.{domain}" if domain else "_"
    site_dir = f"/var/www/{domain}" if domain else "/var/www/ototeslimat"
    scheme = "https" if (domain and cfg["ssl"] == "e") else "http"
    app_url = f"{scheme}://{domain}" if domain else f"http://{cfg['ip']}"

    repo_url = cfg["repo_url"]
    if cfg["gh_token"] and repo_url.startswith("https://"):
        repo_url = repo_url.replace("https://", f"https://{cfg['gh_token']}@", 1)

    template = r"""#!/usr/bin/env bash
# NOT: pipefail bilinçli olarak kaldırıldı. SIGPIPE (exit 141) sorununu önler.
set -eu
export DEBIAN_FRONTEND=noninteractive

APP_NAME=__APP_NAME__
APP_URL=__APP_URL__
SITE_DIR=__SITE_DIR__
SERVER_NAME=__SERVER_NAME__
DOMAIN=__DOMAIN__
USE_SSL=__USE_SSL__
REPO_URL=__REPO_URL__
BRANCH=__BRANCH__
DB_NAME=__DB_NAME__
DB_USER=__DB_USER__
DB_PASS=__DB_PASS__
ADMIN_EMAIL=__ADMIN_EMAIL__
ADMIN_PASS=__ADMIN_PASS__
ADMIN_NAME=__ADMIN_NAME__

echo "============================================================"
echo "  OTOTESLİMAT KURULUMU BAŞLIYOR (v6)"
echo "============================================================"

echo "=== [0/9] Eski/bozuk PHP deposu kaynakları temizleniyor ==="
rm -f /etc/apt/sources.list.d/ondrej-php.list || true
rm -f /etc/apt/sources.list.d/ondrej-ubuntu-php-*.list || true
rm -f /etc/apt/sources.list.d/sury-php.list || true
rm -f /etc/apt/sources.list.d/sury-php.sources || true
rm -f /usr/share/keyrings/ondrej-php.gpg || true
rm -f /usr/share/keyrings/debsuryorg-archive-keyring.gpg || true

echo "=== [1/9] Sistem güncelleniyor ve temel paketler kuruluyor ==="
apt-get update -y
apt-get install -y curl git unzip software-properties-common ca-certificates gnupg lsb-release apt-transport-https nginx mariadb-server supervisor cron

echo "=== [2/9] PHP 8.3 resmi sury.org deposundan kuruluyor (Deb822) ==="
curl -fsSL https://packages.sury.org/php/apt.gpg -o /tmp/sury-php.gpg
gpg --dearmor -o /usr/share/keyrings/debsuryorg-archive-keyring.gpg /tmp/sury-php.gpg
rm -f /tmp/sury-php.gpg

cat > /etc/apt/sources.list.d/sury-php.sources <<EOF
Types: deb
URIs: https://packages.sury.org/php/
Suites: $(lsb_release -sc)
Components: main
Signed-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg
EOF

apt-get update -y

# Sadece "Candidate:" satırını oku (Installed: (none) yanılgısı yok, SIGPIPE yok)
PHP_CANDIDATE=$(apt-cache policy php8.3-fpm 2>/dev/null | awk '/Candidate:/ {print $2}')
if [ -z "$PHP_CANDIDATE" ] || [ "$PHP_CANDIDATE" = "(none)" ]; then
    echo "[!] HATA: PHP 8.3 sury.org deposundan bulunamadı!"
    echo "[!] Candidate degeri: '${PHP_CANDIDATE:-BOS}'"
    echo "[!] Depo durumu:"
    apt-cache policy php8.3-fpm || true
    echo "[!] Kaynak dosyası:"
    cat /etc/apt/sources.list.d/sury-php.sources || true
    exit 10
fi
echo "[*] PHP 8.3 aday sürümü bulundu: $PHP_CANDIDATE"

apt-get install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-sqlite3 php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd php8.3-imap
PHP_VER="8.3"
update-alternatives --set php /usr/bin/php8.3 || true
php -v

echo "=== [3/9] Composer ve Node.js kuruluyor ==="
if ! command -v composer >/dev/null 2>&1; then
    curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi
if ! command -v node >/dev/null 2>&1; then
    curl -fsSL https://deb.nodesource.com/setup_20.x -o /tmp/nodesource_setup.sh
    bash /tmp/nodesource_setup.sh
    rm -f /tmp/nodesource_setup.sh
    apt-get install -y nodejs
fi

echo "=== [4/9] Sifir MariaDB veritabani olusturuluyor ==="
systemctl enable --now mariadb
mysql -e "DROP DATABASE IF EXISTS \`$DB_NAME\`;"
mysql -e "CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';"
mysql -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';"
mysql -e "FLUSH PRIVILEGES;"

echo "=== [5/9] GitHub reposu cekiliyor ve bagimliliklar kuruluyor ==="
rm -rf "$SITE_DIR"
mkdir -p "$(dirname "$SITE_DIR")"
git clone --branch "$BRANCH" --depth 1 "$REPO_URL" "$SITE_DIR"
cd "$SITE_DIR"

export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --optimize-autoloader --no-interaction

if [ -f package.json ]; then
    npm install --no-audit --no-fund
    npm run build
fi

echo "=== [6/9] .env yapilandiriliyor ve veritabani migrate ediliyor ==="
cp .env.example .env
R_APP_NAME="$APP_NAME" R_APP_URL="$APP_URL" R_DB_NAME="$DB_NAME" R_DB_USER="$DB_USER" R_DB_PASS="$DB_PASS" php -r '
$env = file_get_contents(".env");
$replacements = [
    "APP_NAME" => getenv("R_APP_NAME"),
    "APP_ENV" => "production",
    "APP_DEBUG" => "false",
    "APP_URL" => getenv("R_APP_URL"),
    "DB_CONNECTION" => "mysql",
    "DB_HOST" => "127.0.0.1",
    "DB_PORT" => "3306",
    "DB_DATABASE" => getenv("R_DB_NAME"),
    "DB_USERNAME" => getenv("R_DB_USER"),
    "DB_PASSWORD" => getenv("R_DB_PASS"),
    "SESSION_DRIVER" => "file",
    "CACHE_STORE" => "file",
    "QUEUE_CONNECTION" => "database",
    "APP_TIMEZONE" => "Europe/Istanbul",
];
foreach ($replacements as $k => $v) {
    $safe = str_contains($v, " ") ? "\"" . $v . "\"" : $v;
    if (preg_match("/^#?\s*" . preg_quote($k, "/") . "=/m", $env)) {
        $env = preg_replace("/^#?\s*" . preg_quote($k, "/") . "=.*$/m", $k . "=" . $safe, $env, 1);
    } else {
        $env .= "\n" . $k . "=" . $safe;
    }
}
file_put_contents(".env", $env);
'

APP_KEY_GEN=$(php artisan key:generate --show)
sed -i "s|^APP_KEY=.*|APP_KEY=$APP_KEY_GEN|" .env

php artisan migrate --force
php artisan storage:link || true
install -d -o www-data -g www-data -m 0775 public/uploads public/uploads/games

echo "=== [7/9] Ilk yonetici hesabi olusturuluyor ==="
R_ADMIN_EMAIL="$ADMIN_EMAIL" R_ADMIN_PASS="$ADMIN_PASS" R_ADMIN_NAME="$ADMIN_NAME" php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$email = strtolower(getenv("R_ADMIN_EMAIL"));
$user = App\Models\User::create([
    "name" => getenv("R_ADMIN_NAME"),
    "email" => $email,
    "password" => getenv("R_ADMIN_PASS"),
]);
$user->forceFill(["role" => App\Models\User::ROLE_ADMIN])->save();
echo "Admin olusturuldu: " . $user->email . "\n";
'

chown -R www-data:www-data "$SITE_DIR"
chmod -R 775 "$SITE_DIR/storage" "$SITE_DIR/bootstrap/cache" "$SITE_DIR/public/uploads"
sudo -u www-data php artisan optimize

echo "=== [8/9] Nginx, Supervisor ve Cron yapilandiriliyor ==="
cat >/etc/nginx/conf.d/ototeslimat-ratelimit.conf <<'EOF'
limit_req_zone $binary_remote_addr zone=auth_limit:10m rate=10r/m;
limit_req_zone $binary_remote_addr zone=code_limit:10m rate=30r/m;
EOF

SITE_CONF="/etc/nginx/sites-available/ototeslimat.conf"
cat >"$SITE_CONF" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $SERVER_NAME;
    root $SITE_DIR/public;
    index index.php index.html;

    client_max_body_size 16M;
    charset utf-8;
    server_tokens off;

    location ~ ^/(login|register|forgot-password)$ {
        limit_req zone=auth_limit burst=10 nodelay;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ ^/(kod|onay|anahtar|paket|hak-iste)(/|$) {
        limit_req zone=code_limit burst=20 nodelay;
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }
    location ~ ^/uploads/.*\.php$ { deny all; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php${PHP_VER}-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) { deny all; }
}
EOF

rm -f /etc/nginx/sites-enabled/default
ln -sf "$SITE_CONF" /etc/nginx/sites-enabled/ototeslimat.conf
nginx -t
systemctl enable --now php${PHP_VER}-fpm nginx
systemctl reload nginx

cat >/etc/supervisor/conf.d/ototeslimat-worker.conf <<EOF
[program:ototeslimat-worker]
process_name=%(program_name)s_%(process_num)02d
command=php $SITE_DIR/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=$SITE_DIR/storage/logs/worker.log
stopwaitsecs=3600
EOF

systemctl enable --now supervisor
supervisorctl reread
supervisorctl update
supervisorctl start ototeslimat-worker:* || true

cat >/etc/cron.d/ototeslimat-schedule <<EOF
* * * * * www-data cd $SITE_DIR && php artisan schedule:run >> /dev/null 2>&1
EOF
chmod 644 /etc/cron.d/ototeslimat-schedule
systemctl enable --now cron

echo "=== [9/9] Let's Encrypt SSL sertifikasi aliniyor ==="
if [ -n "$DOMAIN" ] && [ "$USE_SSL" = "e" ]; then
    apt-get install -y certbot python3-certbot-nginx
    certbot --nginx -d "$DOMAIN" -d "www.$DOMAIN" --non-interactive --agree-tos -m "$ADMIN_EMAIL" --redirect \
        || echo "[!] SSL alinamadi (DNS henuz yonlendirilmemis olabilir)."
    systemctl enable --now certbot.timer || true
else
    echo "[*] SSL atlandi (domain yok veya kullanici istemedi)."
fi

echo "============================================================"
echo "  KURULUM TAMAMLANDI"
echo "============================================================"
"""

    replacements = {
        "__APP_NAME__": q(cfg["app_name"]),
        "__APP_URL__": q(app_url),
        "__SITE_DIR__": q(site_dir),
        "__SERVER_NAME__": q(server_name),
        "__DOMAIN__": q(domain),
        "__USE_SSL__": q(cfg["ssl"]),
        "__REPO_URL__": q(repo_url),
        "__BRANCH__": q(cfg["branch"]),
        "__DB_NAME__": q(cfg["db_name"]),
        "__DB_USER__": q(cfg["db_user"]),
        "__DB_PASS__": q(cfg["db_pass"]),
        "__ADMIN_EMAIL__": q(cfg["admin_email"]),
        "__ADMIN_PASS__": q(cfg["admin_pass"]),
        "__ADMIN_NAME__": q(cfg["admin_name"]),
    }
    for key, val in replacements.items():
        template = template.replace(key, val)
    return template


def main() -> None:
    paramiko = ensure_paramiko()

    print("=" * 60)
    print("   OTOTESLİMAT — OTOMATİK VPS KURULUM SİHİRBAZI (v6)")
    print("=" * 60)

    ip = ask("VPS IP Adresi", required=True)
    port = int(ask("SSH Port", default="22"))
    ssh_user = ask("SSH Kullanıcı Adı", default="root")
    ssh_pass = ask_secret("SSH Şifresi (SSH Key kullanıyorsan boş bırak)")
    key_path = ""
    if not ssh_pass:
        key_path = ask("SSH Private Key yolu", required=True)

    domain = ask("Domain (boş bırakırsan IP üzerinden HTTP kurulur)", default="").lower()
    ssl = "h"
    if domain:
        ssl = ask("SSL (HTTPS / Certbot) kurulsun mu? (e/h)", default="e").lower()

    app_name = ask("Site Adı (APP_NAME)", default="Noodix")
    repo_url = ask("GitHub Repo URL", default="https://github.com/iambatuw/ototeslimat.git")
    branch = ask("GitHub Branch", default="main")
    gh_token = ask_secret("GitHub Token (repo private ise gir, public ise boş bırak)")

    admin_name = ask("Admin Adı", default="Yönetici")
    admin_email = ask("Admin E-posta", default=f"admin@{domain}" if domain else "admin@site.local")
    admin_pass = ask_secret("Admin Şifre (en az 10 karakter)", default="__AUTO__")
    if not admin_pass:
        admin_pass = generate_password(14)

    db_name = "ototeslimat"
    db_user = "ototeslimat_user"
    db_pass = generate_password(20)

    cfg = {
        "ip": ip,
        "domain": domain,
        "ssl": ssl,
        "app_name": app_name,
        "repo_url": repo_url,
        "branch": branch,
        "gh_token": gh_token,
        "admin_name": admin_name,
        "admin_email": admin_email,
        "admin_pass": admin_pass,
        "db_name": db_name,
        "db_user": db_user,
        "db_pass": db_pass,
    }

    print(f"\n[*] {ip}:{port} sunucusuna bağlanılıyor...")
    client = paramiko.SSHClient()
    client.set_missing_host_key_policy(paramiko.AutoAddPolicy())

    connect_kwargs: dict[str, object] = {
        "hostname": ip,
        "port": port,
        "username": ssh_user,
        "timeout": 20,
    }
    if ssh_pass:
        connect_kwargs["password"] = ssh_pass
    else:
        connect_kwargs["key_filename"] = os.path.expanduser(key_path)

    client.connect(**connect_kwargs)

    remote_script_path = "/tmp/setup_ototeslimat.sh"
    script_body = build_remote_script(cfg)

    sftp = client.open_sftp()
    with sftp.open(remote_script_path, "w") as f:
        f.write(script_body)
    sftp.chmod(remote_script_path, 0o700)
    sftp.close()

    print("[*] Kurulum başlatıldı. Çıktılar canlı olarak akacak...\n")
    stdin, stdout, stderr = client.exec_command(f"bash {remote_script_path}", get_pty=True)
    for line in iter(stdout.readline, ""):
        print(line, end="", flush=True)

    exit_code = stdout.channel.recv_exit_status()
    client.exec_command(f"rm -f {remote_script_path}")
    client.close()

    if exit_code != 0:
        print(f"\n[!] Kurulum hata koduyla sonlandı: {exit_code}")
        sys.exit(exit_code)

    scheme = "https" if (domain and ssl == "e") else "http"
    site_url = f"{scheme}://{domain}" if domain else f"http://{ip}"

    print("\n" + "=" * 60)
    print("   KURULUM BAŞARIYLA TAMAMLANDI!")
    print("=" * 60)
    print(f"Site Adresi   : {site_url}")
    print(f"Admin Paneli  : {site_url}/yonetim")
    print(f"Admin E-posta : {admin_email}")
    print(f"Admin Şifre   : {admin_pass}")
    print(f"Veritabanı    : {db_name} (Kullanıcı: {db_user} / Şifre: {db_pass})")
    print("=" * 60)


if __name__ == "__main__":
    main()
