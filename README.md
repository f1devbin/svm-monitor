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
- **Logs** — web-server (nginx or Apache2) and PHP-FPM errors with safe truncation.
- **Services** — nginx/apache2, MariaDB, PHP-FPM, SSH, cron, vnstat, Syncthing, Docker, WARP and others.
- **Dark responsive UI** — desktop and mobile, no frontend framework.

## Stack

PHP 8 (no framework) · nginx or Apache2 + PHP · MariaDB/MySQL · vanilla JS/CSS · vnstat · arp-scan · Ookla Speedtest CLI · systemd.

## Requirements

Linux with **nginx or Apache2**, PHP 8 (mod_php or PHP-FPM, with mysqli), MariaDB, `arp-scan`, `vnstat`; optional `nmap` for ping-sweep/OS-detect. Runs on x86_64, armhf and arm64. The dashboard detects the web server itself, so switching between nginx and Apache2 does not break it.

## Deploy

```bash
git clone git@github-svm:f1devbin/svm-monitor.git ~/src/svm-monitor
cd ~/src/svm-monitor
sudo bash deploy.sh /var/www/localhost     # backup goes to /var/backups/
```

`deploy.sh` copies `index.php`, `api/`, `lib/`, `js/`, `css/` into the web root and never touches the host-specific `lib/db.php` or `api/arpscan.json`.

First-time setup on a new host:

1. `bash deploy.sh /var/www/localhost`
2. `sudo bash setup-web.sh /var/www/localhost` — detects nginx or Apache2 and configures it (DocumentRoot, `index.php`, PHP handler, ARP `AF_PACKET`, log read access).
3. Create the database and user, then write `lib/db.php` (0640 root:www-data) with `new mysqli('127.0.0.1', 'monitor', '<password>', 'monitor')`.
4. `mariadb monitor < monitor_schema.sql`
5. `install -m 755 svm-scan /usr/local/sbin/svm-scan` and add `/etc/sudoers.d/svm-monitor`:
   `www-data ALL=(root) NOPASSWD: /usr/local/sbin/svm-scan`
6. Install `vnstat`, the Ookla Speedtest CLI (`/usr/local/bin/speedtest`) and add a cron entry:
   `15 * * * * root php /var/www/localhost/api/speedtest_run.php > /dev/null 2>&1`

## Security model

The web server user can execute exactly one root command — `/usr/local/sbin/svm-scan` — with four fixed scan modes and an IPv4 target limited to /16–/32. Database access uses a dedicated `monitor` user; credentials live only in `lib/db.php` (0640 root:www-data).

---

# SVM Monitor (по-русски)

Самостоятельно размещаемый дашборд для Linux-серверов и одноплатных компьютеров: CPU, RAM, диски, сеть, ARP-скан, speedtest, логи и службы systemd на одной странице. Работает на x86_64 и ARM, без сборки и фреймворков.

![Дашборд SVM Monitor на skynuc](docs/screenshots/mobile.png)

**Возможности:** ресурсы системы и температуры, ядра CPU, сетевые интерфейсы и подключения с геолокацией, ARP-скан подсети с определением производителя по MAC, почасовой speedtest с историей в MariaDB, трафик из vnstat, активные сессии и история входов, логи веб-сервера (nginx/Apache2) и PHP-FPM, состояние служб, тёмный адаптивный интерфейс.

**Стек:** PHP 8 без фреймворков, nginx или Apache2 + PHP, MariaDB, vanilla JS/CSS, vnstat, arp-scan, Ookla Speedtest CLI, systemd. Дашборд сам определяет веб-сервер, поэтому смена nginx ↔ Apache2 его не ломает.

**Развёртывание:** клон в `~/src/svm-monitor`, затем `sudo bash deploy.sh /var/www/localhost` и `sudo bash setup-web.sh /var/www/localhost`. `deploy.sh` делает бэкап в `/var/backups/`, копирует `index.php`, `api/`, `lib/`, `js/`, `css/` и не трогает `lib/db.php` и `api/arpscan.json` — они свои на каждом хосте. `setup-web.sh` настраивает apache2 или nginx (DocumentRoot, `index.php`, обработчик PHP, `AF_PACKET` для ARP, доступ к логам).

**Первый запуск:** создать БД и пользователя `monitor`, записать `lib/db.php` (0640 root:www-data), применить `monitor_schema.sql`, установить `svm-scan` в `/usr/local/sbin` и правило sudoers, поставить `vnstat` и Ookla Speedtest CLI, добавить cron на `:15`.

**Безопасность:** веб-пользователь может запускать от root только обёртку `/usr/local/sbin/svm-scan` с фиксированными режимами сканирования; БД — отдельный пользователь `monitor`, пароль только в `lib/db.php`.

## License

Internal project. License is added when the source is published.
