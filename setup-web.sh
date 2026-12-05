#!/bin/bash
# Настройка веб-сервера (apache2 или nginx) под SVM Monitor через PHP-FPM.
#
# PHP ВСЕГДА работает в php-fpm — одинаково и под nginx, и под apache2, поэтому
# смена веб-сервера дашборд не ломает. mod_php намеренно не используется: внутри
# apache2 PHP попадает в сильно зажатый systemd-юнит (спрятан /proc, запрещён sudo),
# из-за чего ломаются CPU/RAM/трафик и ARP-скан.
#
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

require_fpm() {
    [ -n "$PV" ] && [ -S "$FPM_SOCK" ] && systemctl is-active -q "php${PV}-fpm" || {
        echo "php-fpm не найден/не запущен. Установите: apt install php${PV:-X}-fpm php-mysql" >&2
        echo "и запустите: systemctl enable --now php${PV:-X}-fpm" >&2
        return 1
    }
}

apache_setup() {
    require_fpm
    a2enmod -q proxy proxy_fcgi setenvif rewrite
    {
        echo "<VirtualHost *:80>"
        echo "    ServerName _default_"
        echo "    DocumentRoot $ROOT"
        echo "    <Directory $ROOT>"
        echo "        AllowOverride All"
        echo "        Require all granted"
        echo "        Options -Indexes +FollowSymLinks"
        echo "    </Directory>"
        echo "    DirectoryIndex index.php index.html"
        echo "    <FilesMatch \\.php$>"
        echo "        SetHandler \"proxy:unix:$FPM_SOCK|fcgi://localhost\""
        echo "    </FilesMatch>"
        echo "    ErrorLog \${APACHE_LOG_DIR}/svm_error.log"
        echo "    CustomLog \${APACHE_LOG_DIR}/svm_access.log combined"
        echo "</VirtualHost>"
    } > /etc/apache2/sites-available/svm-monitor.conf
    a2ensite -q svm-monitor
    grant_log_access
    allow_arp_for_fpm
    systemctl reload apache2
    echo "apache2: php${PV}-fpm, root=$ROOT (сайт svm-monitor; если есть 000-default на :80 — a2dissite 000-default)"
}

nginx_setup() {
    require_fpm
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
