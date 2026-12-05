#!/bin/bash
# Настройка веб-сервера (apache2 или nginx) под SVM Monitor.
# Универсально: сам определяет установленный сервер и настраивает его,
# поэтому смена nginx -> apache2 (и обратно) дашборд не ломает.
# Запуск: sudo bash setup-web.sh [WEB_ROOT]   (по умолчанию /var/www/localhost)
set -euo pipefail
ROOT="${1:-/var/www/localhost}"
export DEBIAN_FRONTEND=noninteractive

[ -d "$ROOT" ] || { echo "web root не найден: $ROOT" >&2; exit 1; }

PV="$(ls /etc/php 2>/dev/null | sort -V | tail -1 || true)"
FPM_SOCK="/run/php/php${PV}-fpm.sock"

# php-fpm по умолчанию ограничивает семейства адресов; ARP-скану нужен AF_PACKET.
allow_arp_for_fpm() {
    [ -n "$PV" ] || return 0
    local f="/etc/systemd/system/php${PV}-fpm.service.d/10-svm-arp.conf"
    mkdir -p "$(dirname "$f")"
    cat > "$f" <<'EOF'
[Service]
RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6 AF_NETLINK AF_PACKET
EOF
    systemctl daemon-reload
    systemctl try-restart "php${PV}-fpm" 2>/dev/null || true
}

# /var/log/nginx и /var/log/apache2 принадлежат группе adm — даём www-data читать.
grant_log_access() {
    if id www-data >/dev/null 2>&1 && ! id -nG www-data | grep -qw adm; then
        usermod -a -G adm www-data
    fi
}

# ── apache2 ────────────────────────────────────────────────────────────
apache_setup() {
    a2enmod -q rewrite 2>/dev/null || true
    local mode=""
    if apache2ctl -M 2>/dev/null | grep -q ' php'; then
        mode="mod_php"
    elif [ -n "$PV" ] && [ -S "$FPM_SOCK" ]; then
        a2enmod -q proxy proxy_fcgi setenvif 2>/dev/null || true
        mode="fpm"
    else
        echo "PHP не найден. Установите: apt install libapache2-mod-php php-mysql (или php${PV:-X}-fpm php-mysql)" >&2
        return 1
    fi

    {
        echo "<VirtualHost *:80>"
        echo "    ServerName _default_"
        echo "    DocumentRoot $ROOT"
        echo "    <Directory $ROOT>"
        echo "        Options -Indexes"
        echo "        AllowOverride None"
        echo "        Require all granted"
        echo "    </Directory>"
        echo "    DirectoryIndex index.php index.html"
        if [ "$mode" = "fpm" ]; then
            echo "    <FilesMatch \\.php$>"
            echo "        SetHandler \"proxy:unix:$FPM_SOCK|fcgi://localhost\""
            echo "    </FilesMatch>"
        fi
        echo "</VirtualHost>"
    } > /etc/apache2/sites-available/svm-monitor.conf

    a2ensite -q svm-monitor
    grant_log_access
    [ "$mode" = "fpm" ] && allow_arp_for_fpm
    systemctl reload apache2
    systemctl restart apache2   # подхватить новую группу adm и, при fpm, хендлер
    echo "apache2: $mode, root=$ROOT"
}

# ── nginx ──────────────────────────────────────────────────────────────
nginx_setup() {
    [ -n "$PV" ] || { echo "php-fpm не найден. Установите: apt install php-fpm php-mysql" >&2; return 1; }
    {
        echo "server {"
        echo "    listen 80 default_server;"
        echo "    root $ROOT;"
        echo "    index index.php index.html;"
        echo "    location / { try_files \$uri \$uri/ =404; }"
        echo "    location ~ \\.php$ {"
        echo "        include snippets/fastcgi-php.conf;"
        echo "        fastcgi_pass unix:$FPM_SOCK;"
        echo "    }"
        echo "}"
    } > /etc/nginx/sites-available/svm-monitor
    ln -sf ../sites-available/svm-monitor /etc/nginx/sites-enabled/svm-monitor
    grant_log_access
    allow_arp_for_fpm
    systemctl reload nginx
    systemctl restart "php${PV}-fpm" 2>/dev/null || true
    echo "nginx: php${PV}-fpm, root=$ROOT"
}

if command -v apache2ctl >/dev/null 2>&1 || command -v apache2 >/dev/null 2>&1; then
    apache_setup
elif command -v nginx >/dev/null 2>&1; then
    nginx_setup
else
    echo "Ни apache2, ни nginx не найдены." >&2
    exit 1
fi

echo "SETUP_WEB_OK"
