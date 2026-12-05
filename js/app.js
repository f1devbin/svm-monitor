'use strict';

const API_KEY = document.querySelector('meta[name="api-key"]')?.content || '';
const $ = id => document.getElementById(id);

// ─── Утилиты ─────────────────────────────────────────────────────────

/** Экранирование: логи, имена процессов, вендоры ARP приходят извне. */
function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

let failStreak = 0;
async function api(route, method = 'GET', body = null) {
    const opt = { method, headers: { 'X-API-Key': API_KEY } };
    if (body) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
    try {
        const r = await fetch('/api/index.php?route=' + encodeURIComponent(route), opt);
        const json = await r.json();
        failStreak = 0; $('staleMark').hidden = true;
        return json;
    } catch (e) {
        if (++failStreak >= 3) $('staleMark').hidden = false;
        console.error(route, e);
        return { status: 'error', message: String(e) };
    }
}

const level = v => v < 50 ? 'green' : v < 75 ? 'yellow' : v < 90 ? 'orange' : 'red';
const bar = v => `<div class="progress-bar"><div class="progress-fill ${level(v)}" style="width:${Math.min(100, Math.max(0, v))}%"></div></div>`;
const row = (label, value, cls = '') => `<div class="row"><span class="label">${label}</span><span class="value ${cls}">${value}</span></div>`;
const pct = (used, total) => total > 0 ? Math.round(used / total * 100) : 0;

function fmtBytes(b) {
    const u = ['B', 'kB', 'MB', 'GB', 'TB'];
    let i = 0;
    while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; }
    return (i ? b.toFixed(b < 10 ? 2 : 1) : b.toFixed(0)) + ' ' + u[i];
}
function fmtRate(bytesPerSec) {
    const bits = bytesPerSec * 8;
    if (bits >= 1e9) return (bits / 1e9).toFixed(2) + ' Gbit/s';
    if (bits >= 1e6) return (bits / 1e6).toFixed(bits >= 1e8 ? 0 : 1) + ' Mbit/s';
    if (bits >= 1e3) return (bits / 1e3).toFixed(0) + ' Kbit/s';
    return bits.toFixed(0) + ' bit/s';
}
function fmtDuration(s) {
    const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
    return (d ? d + 'd ' : '') + h + 'h ' + m + 'm';
}

// ─── Система ─────────────────────────────────────────────────────────

async function loadSystem() {
    const r = await api('system');
    if (r.status !== 'ok') return;
    const d = r.data;
    $('topHostname').textContent = '🖥 ' + d.hostname;
    $('topOs').textContent = `${d.os} | Kernel ${d.kernel}`;
    $('topUptime').textContent = '⏱ ' + d.uptime;

    const ram = pct(d.ram_used, d.ram_total), disk = pct(d.disk_used, d.disk_total);
    const kb = v => fmtBytes(v * 1024);
    let h = row(`CPU (${d.cpu_cores} cores)`, d.cpu.toFixed(0) + '%') + bar(d.cpu)
        + row('Load Avg', d.load.map(v => v.toFixed(2)).join(' / '))
        + row('RAM', `${ram}% (${kb(d.ram_used)} / ${kb(d.ram_total)})`) + bar(ram);
    if (d.swap_total > 0) {
        const sw = pct(d.swap_used, d.swap_total);
        h += row('Swap', `${sw}% (${kb(d.swap_used)} / ${kb(d.swap_total)})`) + bar(sw);
    } else {
        h += row('Swap', 'нет');
    }
    h += row('Disk /', `${disk}% (${fmtBytes(d.disk_used)} / ${fmtBytes(d.disk_total)})`) + bar(disk);
    if (d.cpu_temp) {
        const t = d.cpu_temp.temp;
        h += row('CPU Temp', t + '°C', t < 55 ? 'green' : t < 70 ? 'yellow' : 'red');
    }
    if (d.inodes) h += row('Inodes', `${d.inodes.percent}% (${d.inodes.used.toLocaleString('ru')} / ${d.inodes.total.toLocaleString('ru')})`);
    $('sysResources').innerHTML = h;

    $('cpuCores').innerHTML = d.cpu_per_core.map(c =>
        `<div class="core-item"><div class="core-num">C${c.core}</div><div class="core-pct ${level(c.usage)}">${c.usage.toFixed(0)}%</div></div>`).join('');

    const svc = Object.entries(d.services).sort((a, b) => (a[1] !== 'running') - (b[1] !== 'running') || a[0].localeCompare(b[0]));
    $('servicesGrid').innerHTML = svc.map(([n, s]) =>
        `<div class="row"><span>${esc(n)}</span><span class="badge ${s}">${s}</span></div>`).join('') || '<span class="muted">—</span>';

    const lat = Object.entries(d.latency || {}).map(([n, ms]) =>
        row('Latency ' + esc(n), ms == null ? 'нет связи' : ms + ' ms', ms == null ? 'red' : ms < 50 ? 'green' : 'yellow')).join('');
    $('stackNetInfo').innerHTML = d.stack.map(s => row(esc(s.label), esc(s.value))).join('')
        + '<div class="sep"></div>'
        + row('Gateway', esc(d.gateway || '—'))
        + row('DNS', esc(d.dns.join(', ') || '—')) + lat
        + (d.warp ? row('Cloudflare WARP', esc(d.warp), /^connected$/i.test(d.warp) ? 'green' : 'red') : '');

    $('topProcs').innerHTML = d.top_processes.length
        ? '<table class="proc-table"><tr><th>PID</th><th>Процесс</th><th>CPU</th><th>MEM</th></tr>'
          + d.top_processes.map(p => `<tr><td>${p.pid}</td><td>${esc(p.name)}</td><td class="${level(p.cpu)}">${p.cpu.toFixed(1)}%</td><td>${p.mem.toFixed(1)}%</td></tr>`).join('')
          + '</table>'
        : '<span class="muted">—</span>';
}

// ─── Трафик ──────────────────────────────────────────────────────────

const HISTORY = 150;                     // 150 × 2 с = 5 минут
const traffic = { prev: null, rx: [], tx: [], peakRx: 0, peakTx: 0 };

async function loadTraffic() {
    const r = await api('traffic');
    if (r.status !== 'ok') return;
    const d = r.data;
    const main = d.interfaces.find(i => i.name === d.main) || d.interfaces[0];
    if (!main) { $('trafficTotals').innerHTML = '<span class="muted">Нет интерфейсов</span>'; return; }

    const prev = traffic.prev;
    traffic.prev = { ts: d.ts, ifaces: Object.fromEntries(d.interfaces.map(i => [i.name, i])) };
    const rates = {};
    if (prev) {
        const dt = d.ts - prev.ts;
        for (const i of d.interfaces) {
            const p = prev.ifaces[i.name];
            // счётчик уменьшился → интерфейс перезапущен, скорость за этот шаг не считаем
            if (p && dt > 0 && i.rx >= p.rx && i.tx >= p.tx) rates[i.name] = { rx: (i.rx - p.rx) / dt, tx: (i.tx - p.tx) / dt };
        }
    }
    const now = rates[main.name];
    if (now) {
        traffic.rx.push(now.rx); traffic.tx.push(now.tx);
        if (traffic.rx.length > HISTORY) { traffic.rx.shift(); traffic.tx.shift(); }
        traffic.peakRx = Math.max(...traffic.rx); traffic.peakTx = Math.max(...traffic.tx);
        $('rxNow').textContent = fmtRate(now.rx);
        $('txNow').textContent = fmtRate(now.tx);
        $('rxPeak').textContent = 'пик за 5 мин: ' + fmtRate(traffic.peakRx);
        $('txPeak').textContent = 'пик за 5 мин: ' + fmtRate(traffic.peakTx);
        drawChart();
    }
    if ($('bootRx')) { $('bootRx').textContent = fmtBytes(main.rx); $('bootTx').textContent = fmtBytes(main.tx); }
    $('trafficIface').textContent = main.name + (main.link_mbps ? ` · линк ${main.link_mbps} Mbit/s` : '') + (main.up ? '' : ' · DOWN');

    const up = d.uptime_seconds;
    let h = '<table class="traffic-table"><tr><th></th><th class="rx">↓ Приём</th><th class="tx">↑ Отдача</th><th>Всего</th></tr>';
    const line = (label, rx, tx) => `<tr><td>${label}</td><td>${fmtBytes(rx)}</td><td>${fmtBytes(tx)}</td><td>${fmtBytes(rx + tx)}</td></tr>`;
    h += line(`С загрузки (${fmtDuration(up)})`, main.rx, main.tx);
    h += `<tr><td>Средняя с загрузки</td><td>${fmtRate(main.rx / up)}</td><td>${fmtRate(main.tx / up)}</td><td></td></tr>`;
    if (d.vnstat?.today) h += line('Сегодня (vnstat)', d.vnstat.today.rx, d.vnstat.today.tx);
    if (d.vnstat?.month) h += line('Этот месяц (vnstat)', d.vnstat.month.rx, d.vnstat.month.tx);
    h += '</table>';
    const errs = main.rx_err + main.tx_err, drops = main.rx_drop + main.tx_drop;
    h += `<div class="sub" style="margin-top:4px">Ошибки: <b class="${errs ? 'red' : 'green'}">${errs}</b> · Отброшено пакетов: <b class="${drops ? 'yellow' : 'green'}">${drops}</b> (с загрузки)</div>`;

    const others = d.interfaces.filter(i => i.name !== main.name);
    if (others.length) {
        h += '<div class="sep"></div>' + others.map(i => {
            const rt = rates[i.name];
            return `<div class="list-row"><span><b>${esc(i.name)}</b> <span class="sub">${i.up ? '' : 'DOWN · '}с загрузки ↓${fmtBytes(i.rx)} ↑${fmtBytes(i.tx)}</span></span>`
                + `<span class="right">${rt ? `<span class="rx">↓${fmtRate(rt.rx)}</span> <span class="tx">↑${fmtRate(rt.tx)}</span>` : ''}</span></div>`;
        }).join('');
    }
    $('trafficTotals').innerHTML = h;
}

function drawChart() {
    const cv = $('trafficChart');
    const dpr = window.devicePixelRatio || 1;
    const w = cv.clientWidth, h = cv.clientHeight;
    if (cv.width !== w * dpr || cv.height !== h * dpr) { cv.width = w * dpr; cv.height = h * dpr; }
    const g = cv.getContext('2d');
    g.setTransform(dpr, 0, 0, dpr, 0, 0);
    g.clearRect(0, 0, w, h);

    const max = Math.max(traffic.peakRx, traffic.peakTx, 1250) * 1.15;   // минимум шкалы 10 Kbit/s
    const x = i => w - (traffic.rx.length - 1 - i) * (w / (HISTORY - 1));
    const y = v => h - 4 - v / max * (h - 22);

    g.strokeStyle = 'rgba(255,255,255,0.08)'; g.lineWidth = 1;
    for (let k = 1; k <= 3; k++) { const yy = y(max / 1.15 * k / 3); g.beginPath(); g.moveTo(0, yy); g.lineTo(w, yy); g.stroke(); }

    const plot = (arr, color, fill) => {
        if (arr.length < 2) return;
        g.beginPath();
        arr.forEach((v, i) => i ? g.lineTo(x(i), y(v)) : g.moveTo(x(i), y(v)));
        g.strokeStyle = color; g.lineWidth = 2; g.stroke();
        if (fill) { g.lineTo(x(arr.length - 1), h); g.lineTo(x(0), h); g.closePath(); g.fillStyle = fill; g.fill(); }
    };
    plot(traffic.rx, '#6cb4ff', 'rgba(108,180,255,0.15)');
    plot(traffic.tx, '#ff8080', null);

    g.fillStyle = '#eef2f8'; g.font = '12px system-ui, sans-serif';
    g.fillText(fmtRate(max / 1.15), 6, 14);
}

// ─── Сеть, клиент, прочее ────────────────────────────────────────────

async function loadIPs() {
    const r = await api('ip');
    if (r.status !== 'ok') { $('ipList').textContent = 'Ошибка'; return; }
    const d = r.data;
    let h = '';
    if (d.external_ipv4) {
        const g = d.geo_external ? [d.geo_external.city, d.geo_external.country, d.geo_external.isp].filter(Boolean).join(', ') : '';
        h += `<div class="list-row"><span><b class="count">External IPv4</b>${g ? `<div class="sub">${esc(g)}</div>` : ''}</span><span class="right green">${esc(d.external_ipv4)}</span></div>`;
    }
    if (d.external_ipv6) h += `<div class="list-row"><b class="count">External IPv6</b><span class="right green">${esc(d.external_ipv6)}</span></div>`;
    const ifs = [...d.interfaces].sort((a, b) => b.up - a.up);
    h += ifs.map(i => `<div class="list-row" style="${i.up ? '' : 'opacity:.6'}"><span><b>${esc(i.interface)}</b> <span class="sub">${i.type}${i.scope && i.scope !== 'global' ? ' · ' + esc(i.scope) : ''}${i.up ? '' : ' · DOWN'}</span></span><span class="main">${esc(i.ip)}</span></div>`).join('');
    $('ipList').innerHTML = h || '<span class="muted">Нет адресов</span>';
}

async function loadNetstat() {
    const r = await api('netstat');
    if (r.status !== 'ok') { $('connList').textContent = 'Ошибка'; return; }
    const d = r.data;
    let h = `<div class="sub" style="margin-bottom:4px">Внешних: <b>${d.total_external}</b> · Локальных: <b>${d.total_local}</b></div>`;
    h += d.connections.map(c => {
        const g = c.is_local ? 'Локальная сеть' : c.geo ? [c.geo.country, c.geo.city, c.geo.isp].filter(Boolean).join(', ') : '';
        return `<div class="list-row"><span><span class="main">${esc(c.ip)}</span>${g ? `<div class="sub">${esc(g)}</div>` : ''}</span><span class="right count">${c.count}×</span></div>`;
    }).join('') || '<span class="muted">Нет соединений</span>';
    $('connList').innerHTML = h;
}

async function loadClient() {
    const r = await api('client');
    if (r.status !== 'ok') return;
    const d = r.data;
    const g = d.geo ? [d.geo.city, d.geo.country, d.geo.isp].filter(Boolean).join(', ') : '';
    $('clientInfo').innerHTML =
        row('IP', esc(d.ip), d.network === 'internet' ? 'yellow' : 'green')
        + row('Сеть', d.network === 'internet' ? 'Интернет' : 'Локальная')
        + (g ? row('Location', esc(g)) : '')
        + row('Browser', esc(`${d.browser} ${d.browser_version}`))
        + row('OS', esc(`${d.os} ${d.os_version}`))
        + row('Device', esc(d.device_type))
        + row('Language', esc(d.language || '—'))
        + row('Screen', `${screen.width}×${screen.height} @ ${window.devicePixelRatio}x`)
        + row('Timezone', esc(Intl.DateTimeFormat().resolvedOptions().timeZone));
}

async function loadSpeedtest() {
    const r = await api('speedtest');
    if (r.status !== 'ok') return;
    $('speedtestInfo').innerHTML = r.data.slice(0, 6).map(s =>
        `<div class="row"><span class="label">${esc(s.timestamp)}</span><span class="value">${(+s.ping_ms).toFixed(0)} ms · <span class="rx">↓${(+s.download_mbps).toFixed(0)}</span> <span class="tx">↑${(+s.upload_mbps).toFixed(0)}</span> Mbit/s</span></div>`
    ).join('') || '<span class="muted">Тестов ещё не было</span>';
}

async function runSpeedtest() {
    const btn = $('speedtestBtn');
    btn.disabled = true;
    $('speedtestInfo').innerHTML = '<span class="yellow">Тест запущен, ~30 с…</span>';
    await api('speedtest', 'POST');
    setTimeout(async () => { await loadSpeedtest(); btn.disabled = false; }, 35000);
}

async function loadSessions() {
    const r = await api('sessions');
    if (r.status !== 'ok') return;
    const d = r.data;
    let h = '';
    if (d.active.length) h += '<div class="sub green">Сейчас:</div>' + d.active.map(s => row(esc(`${s.username}@${s.ip}`), 'с ' + esc(s.login_time))).join('');
    if (d.history.length) h += '<div class="sub" style="margin-top:6px">История (выход):</div>' + d.history.slice(0, 5).map(s => row(esc(`${s.username}@${s.ip}`), esc(s.logout_time))).join('');
    $('sessionsInfo').innerHTML = h || '<span class="muted">Нет сессий</span>';
}

async function loadLogs() {
    const r = await api('logs');
    if (r.status !== 'ok') return;
    let h = '';
    for (const [name, lines] of Object.entries(r.data)) {
        if (lines === null) continue;                      // нет прав на чтение
        h += `<div class="log-title">${esc(name)}</div>`
            + (lines.length ? `<pre class="log-pre">${esc(lines.join('\n'))}</pre>` : '<div class="green">Ошибок нет</div>');
    }
    $('logsInfo').innerHTML = h || '<span class="muted">Журналы недоступны</span>';
}

async function clearLogs() {
    if (!confirm('Очистить журналы ошибок веб-сервера?')) return;
    const r = await api('logs', 'POST');
    if (r.status !== 'ok') alert(r.message || 'Ошибка');
    loadLogs();
}

// ─── ARP Scan ────────────────────────────────────────────────────────

let subnets = [], currentSubnet = '', serverIPs = [];

function ipInSubnet(ip, cidr) {
    const [net, bits] = cidr.split('/');
    if (!bits) return false;
    const n = s => s.split('.').reduce((a, b) => (a << 8) + (+b), 0) >>> 0;
    const mask = bits == 0 ? 0 : (~0 << (32 - bits)) >>> 0;
    return ((n(ip) & mask) >>> 0) === ((n(net) & mask) >>> 0);
}

function renderTabs() {
    $('arpscanTabs').innerHTML = subnets.map(s => {
        const locked = serverIPs.some(ip => ipInSubnet(ip, s));
        return `<span class="arpscan-tab ${s === currentSubnet ? 'active' : ''}" data-subnet="${esc(s)}">${esc(s)}`
            + (locked ? ' <span title="В этой подсети адрес сервера">🔒</span>' : ` <span class="del" data-del="${esc(s)}" title="Удалить">×</span>`)
            + '</span>';
    }).join('');
}

async function loadSubnets() {
    const [ipR, snR] = await Promise.all([api('ip'), api('arpscan')]);
    if (ipR.status === 'ok') serverIPs = ipR.data.interfaces.filter(i => i.type === 'ipv4').map(i => i.ip.split('/')[0]);
    if (snR.status === 'ok') subnets = snR.data;
    if (!subnets.includes(currentSubnet)) currentSubnet = subnets[0] || '';
    renderTabs();
}

async function runArpScan() {
    if (!currentSubnet) return;
    const btn = $('arpScanBtn');
    btn.disabled = true;
    $('arpscanResult').innerHTML = '<span class="yellow">Сканирование…</span>';
    const r = await api('arpscan', 'POST', { action: 'scan', subnet: currentSubnet });
    btn.disabled = false;
    if (r.status !== 'ok') { $('arpscanResult').textContent = 'Ошибка'; return; }
    $('arpscanResult').innerHTML = r.data.length
        ? `<div class="sub">Найдено: ${r.data.length}</div>` + r.data.map(d =>
            `<div class="list-row"><span><span class="main count">${esc(d.ip)}</span><div class="sub">${esc(d.vendor)}</div></span><span class="right">${esc(d.mac)}</span></div>`).join('')
        : '<span class="muted">Устройств не найдено</span>';
}

// ─── Запуск и расписание ─────────────────────────────────────────────

function fmtAgo(ts) {
    if (!ts) return '—';
    const s = Math.max(0, Math.floor(Date.now() / 1000 - ts));
    if (s < 60) return s + ' с';
    if (s < 3600) return Math.floor(s / 60) + ' мин';
    if (s < 86400) return Math.floor(s / 3600) + ' ч ' + Math.floor(s % 3600 / 60) + ' мин';
    return Math.floor(s / 86400) + ' д';
}

async function loadMesh() {
    const r = await api('mesh');
    if (r.status !== 'ok') { $('meshInfo').innerHTML = `<span class="red">${esc(r.message || 'Ошибка')}</span>`; return; }
    const d = r.data;
    $('meshHint').innerHTML = !d.connected ? '<span class="red">нет связи с нодой</span>'
        : d.stale ? '<span class="yellow">мост не обновляется</span>' : `нод: ${d.nodes.length}`;
    let h = d.nodes.map(n => {
        const info = [];
        if (!n.is_me) {
            const age = Date.now() / 1000 - (n.last_heard || 0);
            info.push(`<span class="${age < 3600 ? 'green' : age < 86400 ? 'yellow' : 'red'}">${fmtAgo(n.last_heard)}</span>`);
            if (n.snr !== null) info.push(`SNR ${(+n.snr).toFixed(1)}`);
            if (n.hops !== null) info.push(`хоп ${n.hops}`);
        }
        if (n.battery !== null) info.push(n.battery > 100 ? 'USB' : n.battery + '%');
        return `<div class="list-row"><span><span class="main">${n.is_me ? '🏠' : '📡'} ${esc(n.short || n.id)}</span>`
            + `<div class="sub">${esc(n.long)} · ${esc(n.id)}</div></span><span class="right">${info.join(' · ')}</span></div>`;
    }).join('') || '<span class="muted">Нод нет</span>';
    if (d.messages.length) {
        h += '<div class="sep"></div>' + d.messages.slice(0, 5).map(m =>
            `<div class="row"><span class="label">${m.out ? '→' : '←'} ${esc(m.from)} · ${fmtAgo(m.ts)}</span><span class="value">${esc(m.text)}</span></div>`
        ).join('');
    }
    $('meshInfo').innerHTML = h;
}

// [функция, период, элемент-признак] — карточки нет на странице → не опрашиваем
const TASKS = [
    [loadMesh, 15000, 'meshInfo'],
    [loadTraffic, 2000, 'trafficTotals'], [loadSystem, 5000, 'sysResources'], [loadNetstat, 15000, 'connList'],
    [loadLogs, 15000, 'logsInfo'], [loadSessions, 30000, 'sessionsInfo'], [loadIPs, 60000, 'ipList'],
    [loadSpeedtest, 60000, 'speedtestInfo'],
];

/** Периодический запуск без наложения: следующий вызов — только после завершения предыдущего. */
function schedule(fn, ms) {
    let timer = null, running = false;
    const tick = async () => {
        clearTimeout(timer);
        if (running) return;                 // идущий вызов сам поставит следующий
        running = true;
        try { if (!document.hidden) await fn(); } catch (e) { console.error(e); }
        running = false;
        timer = setTimeout(tick, ms);
    };
    tick();
    return tick;                             // вызов = «обновить сейчас»
}

document.addEventListener('DOMContentLoaded', () => {
    if ($('syncthingLink')) $('syncthingLink').href = `http://${location.hostname}:8384/`;
    const clock = () => $('topTime').textContent = new Date().toLocaleString('ru-RU', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' });
    clock(); setInterval(clock, 1000);

    const kicks = TASKS.filter(([, , el]) => $(el)).map(([fn, ms]) => schedule(fn, ms));
    // вкладка снова видна — обновить всё сразу; базу скорости сбросить, чтобы не усреднять паузу
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) { traffic.prev = null; kicks.forEach(k => k()); }
    });
    window.addEventListener('resize', drawChart);

    if ($('clientInfo')) loadClient();
    if ($('clearLogsBtn')) $('clearLogsBtn').onclick = clearLogs;
    if ($('speedtestBtn')) $('speedtestBtn').onclick = runSpeedtest;
    if (!$('arpScanBtn')) return;                // дальше — только ARP Scan
    loadSubnets();
    $('arpScanBtn').onclick = runArpScan;
    $('addSubnetBtn').onclick = async () => {
        const s = $('customSubnet').value.trim().replace(/,/g, '.');
        if (!/^\d{1,3}(\.\d{1,3}){3}\/\d{1,2}$/.test(s)) { alert('Формат: 192.168.1.0/24'); return; }
        await api('arpscan', 'POST', { action: 'add_subnet', subnet: s });
        $('customSubnet').value = '';
        loadSubnets();
    };
    $('arpscanTabs').onclick = async e => {
        const del = e.target.closest('[data-del]');
        if (del) { await api('arpscan', 'POST', { action: 'remove_subnet', subnet: del.dataset.del }); loadSubnets(); return; }
        const tab = e.target.closest('[data-subnet]');
        if (tab) { currentSubnet = tab.dataset.subnet; renderTabs(); }
    };
});
