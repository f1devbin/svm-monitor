# SVM Monitor

Self-hosted system dashboard for Linux servers and single-board computers (Raspberry Pi, Banana Pi, Orange Pi, Intel NUC, laptops). One PHP page, no build step, works on x86_64 and ARM (armhf/arm64).

**SVM Monitor** — self-hosted dashboard for Linux and ARM servers: CPU, RAM, disks, network, ARP scan, speedtest, logs and systemd services in one page.

![SVM Monitor dashboard: system resources, network traffic, connections](docs/screenshots/dashboard.png)

## Features

- **System resources** — CPU total and per core, RAM, swap, disk, inodes, temperature, uptime, top processes.
- **Network** — interfaces and IP addresses, gateway, DNS, latency, active connections with geolocation.
- **ARP scan** — LAN scan with MAC vendor lookup; scanning runs through a single privileged wrapper (`svm-scan`), not arbitrary sudo.
- **Speedtest** — hourly Ookla CLI measurement with history in MariaDB, manual run from the UI.
- **Traffic** — per-interface RX/TX from vnstat, boot-time counters.
- **Active sessions** — `who` plus login/logout history in the database.
- **Logs** — nginx and PHP-FPM errors with safe truncation.
- **Services** — nginx, MariaDB, PHP-FPM, SSH, cron, vnstat, Syncthing, Docker, WARP and others.
- **Dark responsive UI** — desktop and mobile, no frontend framework.

## Stack

PHP 8 (no framework) · nginx + PHP-FPM · MariaDB/MySQL · vanilla JS/CSS · vnstat · arp-scan · Ookla Speedtest CLI · systemd.

## Requirements

Linux with nginx, PHP-FPM (mysqli), MariaDB, `arp-scan`, `vnstat`; optional `nmap` for ping-sweep/OS-detect. Runs on x86_64, armhf and arm64.

## Deploy

```bash
git clone git@github-svm:f1devbin/svm-monitor.git ~/src/svm-monitor
cd ~/src/svm-monitor
sudo bash deploy.sh /var/www/localhost     # backup goes to /var/backups/
```

`deploy.sh` copies `index.php`, `api/`, `lib/`, `js/`, `css/` into the web root and never touches the host-specific `lib/db.php` or `api/arpscan.json`.

First-time setup on a new host:

1. `bash deploy.sh /var/www/localhost` and point the nginx `root` to that directory.
2. Create the database and user, then write `lib/db.php` (0640 root:www-data) with `new mysqli('127.0.0.1', 'monitor', '<password>', 'monitor')`.
3. `mariadb monitor < monitor_schema.sql`
4. `install -m 755 svm-scan /usr/local/sbin/svm-scan` and add `/etc/sudoers.d/svm-monitor`:
   `www-data ALL=(root) NOPASSWD: /usr/local/sbin/svm-scan`
5. Install `vnstat`, the Ookla Speedtest CLI (`/usr/local/bin/speedtest`) and add a cron entry:
   `15 * * * * root php /var/www/localhost/api/speedtest_run.php > /dev/null 2>&1`
6. Allow `AF_PACKET` for PHP-FPM if the unit restricts address families:
   `RestrictAddressFamilies=AF_INET AF_INET6 AF_NETLINK AF_UNIX AF_PACKET`

## Security model

The web server user can execute exactly one root command — `/usr/local/sbin/svm-scan` — with four fixed scan modes and an IPv4 target limited to /16–/32. Database access uses a dedicated `monitor` user; credentials live only in `lib/db.php` (0640 root:www-data).

---

# SVM Monitor (по-русски)

Самостоятельно размещаемый дашборд для Linux-серверов и одноплатных компьютеров: CPU, RAM, диски, сеть, ARP-скан, speedtest, логи и службы systemd на одной странице. Работает на x86_64 и ARM, без сборки и фреймворков.

![Дашборд SVM Monitor на skynuc](docs/screenshots/mobile.png)

**Возможности:** ресурсы системы и температуры, ядра CPU, сетевые интерфейсы и подключения с геолокацией, ARP-скан подсети с определением производителя по MAC, почасовой speedtest с историей в MariaDB, трафик из vnstat, активные сессии и история входов, логи nginx/PHP-FPM, состояние служб, тёмный адаптивный интерфейс.

**Стек:** PHP 8 без фреймворков, nginx + PHP-FPM, MariaDB, vanilla JS/CSS, vnstat, arp-scan, Ookla Speedtest CLI, systemd.

**Развёртывание:** клон в `~/src/svm-monitor`, затем `sudo bash deploy.sh /var/www/localhost`. Скрипт делает бэкап в `/var/backups/`, копирует `index.php`, `api/`, `lib/`, `js/`, `css/` и не трогает `lib/db.php` и `api/arpscan.json` — они свои на каждом хосте.

**Первый запуск:** создать БД и пользователя `monitor`, записать `lib/db.php` (0640 root:www-data), применить `monitor_schema.sql`, установить `svm-scan` в `/usr/local/sbin` и правило sudoers, поставить `vnstat` и Ookla Speedtest CLI, добавить cron на `:15`, при необходимости разрешить `AF_PACKET` для PHP-FPM.

**Безопасность:** веб-пользователь может запускать от root только обёртку `/usr/local/sbin/svm-scan` с фиксированными режимами сканирования; БД — отдельный пользователь `monitor`, пароль только в `lib/db.php`.

## License

Internal project. License is added when the source is published.
