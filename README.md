# SVM Monitor

Self-hosted system dashboard for Linux servers and single-board computers (Raspberry Pi, Banana Pi, Orange Pi, Intel NUC, laptops). One PHP page, no build step, works on x86_64 and ARM (armhf/arm64).

**SVM Monitor** — self-hosted dashboard for Linux and ARM servers: CPU, RAM, disks, network, ARP scan, speedtest, logs and systemd services in one page.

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

## Security model

The web server user can execute exactly one root command — `/usr/local/sbin/svm-scan` — with four fixed scan modes and an IPv4 target limited to /16–/32. Database access uses a dedicated `monitor` user; credentials live only in `lib/db.php` (0640 root:www-data).

---

# SVM Monitor (по-русски)

Самостоятельно размещаемый дашборд для Linux-серверов и одноплатных компьютеров: CPU, RAM, диски, сеть, ARP-скан, speedtest, логи и службы systemd на одной странице. Работает на x86_64 и ARM, без сборки и фреймворков.

**Возможности:** ресурсы системы и температуры, ядра CPU, сетевые интерфейсы и подключения с геолокацией, ARP-скан подсети с определением производителя по MAC, почасовой speedtest с историей в MariaDB, трафик из vnstat, активные сессии и история входов, логи nginx/PHP-FPM, состояние служб, тёмный адаптивный интерфейс.

**Стек:** PHP 8 без фреймворков, nginx + PHP-FPM, MariaDB, vanilla JS/CSS, vnstat, arp-scan, Ookla Speedtest CLI, systemd.

**Безопасность:** веб-пользователь может запускать от root только обёртку `/usr/local/sbin/svm-scan` с фиксированными режимами сканирования; БД — отдельный пользователь `monitor`, пароль только в `lib/db.php`.

## License

Internal project. License is added when the source is published.
