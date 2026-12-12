<?php
// index.php - Main page with embedded frontend
require_once __DIR__ . '/lib/functions.php';

$config = require __DIR__ . '/config.php';
$routers = $config['mikrotik'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Monitor PPP MikroTik</title>
<style>
  :root {
    --bg: #f1f5f9;
    --card: #ffffff;
    --green: #15803d;
    --red: #dc2626;
    --text: #0f172a;
    --muted: #64748b;
    --border: #e2e8f0;
    --primary: #2563eb;
    --shadow: 0 1px 3px rgba(0,0,0,0.08);
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
    background: var(--bg);
    color: var(--text);
    padding: 24px;
  }
  header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
  }
  h1 { font-size: 20px; margin: 0; }
  .bar { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
  .pill {
    background: var(--card);
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 13px;
    color: var(--muted);
    border: 1px solid var(--border);
  }
  .pill b { color: var(--text); }
  button {
    background: var(--primary);
    color: #fff;
    border: none;
    padding: 8px 14px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
  }
  button:hover { opacity: 0.9; }
  button.secondary { background: var(--card); color: var(--text); border: 1px solid var(--border); }
  .filter {
    background: var(--card);
    color: var(--text);
    border: 1px solid var(--border);
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    min-width: 150px;
  }
  .router-select {
    background: var(--card);
    color: var(--text);
    border: 1px solid var(--border);
    padding: 8px 12px;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    font-weight: 600;
  }
  .grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 14px;
  }
  .card {
    background: var(--card);
    border-radius: 12px;
    padding: 16px;
    border: 1px solid var(--border);
    box-shadow: var(--shadow);
    transition: transform .15s, box-shadow .15s;
  }
  .card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
  .card.on { border-left: 5px solid var(--green); }
  .card.off { border-left: 5px solid var(--red); }
  .card .top {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
  }
  .wifi {
    width: 22px; height: 22px;
    flex: 0 0 auto;
  }
  .card.on .wifi { color: var(--green); }
  .card.off .wifi { color: var(--red); }
  .name { font-weight: 700; font-size: 15px; word-break: break-all; }
  .router-chip {
    font-size: 10px; padding: 2px 8px; border-radius: 999px;
    background: #e0e7ff; color: var(--primary); margin-left: auto; font-weight: 700;
  }
  .row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    color: var(--muted);
    padding: 3px 0;
    border-bottom: 1px solid #f8fafc;
  }
  .row:last-child { border-bottom: none; }
  .row span:last-child { color: var(--text); font-weight: 600; }
  .status-tag {
    font-size: 11px;
    padding: 2px 8px;
    border-radius: 999px;
    margin-left: auto;
    font-weight: 700;
  }
  .card.on .status-tag { background: rgba(21,128,61,.12); color: var(--green); }
  .card.off .status-tag { background: rgba(220,38,38,.12); color: var(--red); }
  .badge-new {
    font-size: 11px;
    padding: 2px 8px;
    border-radius: 999px;
    margin-left: 6px;
    background: rgba(234,179,8,.18);
    color: #b45309;
    animation: pulse 1.2s infinite;
    font-weight: 700;
  }
  @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:.5} }
  .error {
    background: rgba(220,38,38,.1);
    border: 1px solid var(--red);
    color: var(--red);
    padding: 12px 16px;
    border-radius: 10px;
    margin-bottom: 16px;
    display: none;
    white-space: pre-wrap;
  }
  .empty { color: var(--muted); text-align: center; padding: 40px; }
  footer { margin-top: 22px; color: var(--muted); font-size: 12px; text-align: center; border-top: 1px solid var(--border); padding-top: 14px; }
</style>
</head>
<body>
  <header>
    <h1>Monitor Koneksi PPP MikroTik</h1>
    <div class="bar">
      <select id="router" class="router-select">
<?php foreach ($routers as $id => $router): ?>
        <option value="<?= $id ?>"><?= htmlspecialchars($router['name']) ?></option>
<?php endforeach; ?>
      </select>
      <span class="pill">Aktif: <b id="cOn">0</b></span>
      <span class="pill">Mati: <b id="cOff">0</b></span>
      <span class="pill">Update: <b id="cTime">-</b></span>
      <select id="filter" class="filter">
        <option value="all">Semua</option>
        <option value="on">Online saja</option>
        <option value="off">Offline saja</option>
      </select>
      <select id="sort" class="filter">
        <option value="default">Urutan: Default</option>
        <option value="uptime_desc">Uptime terbesar</option>
        <option value="uptime_asc">Uptime terbaru</option>
        <option value="newoffline">Baru offline di atas</option>
      </select>
      <button id="refresh">Refresh</button>
    </div>
  </header>

  <div class="error" id="error"></div>
  <div class="grid" id="grid"></div>
  <div class="empty" id="empty" style="display:none">Tidak ada data user PPP.</div>

  <footer id="footer">Refresh otomatis setiap 5 detik</footer>

<script>
const grid = document.getElementById("grid");
const errBox = document.getElementById("error");
const empty = document.getElementById("empty");
const routerSel = document.getElementById("router");
const footer = document.getElementById("footer");

let prevOn = new Map();
let justOffline = new Map();
const NEW_OFFLINE_MS = 90000;

function parseUptime(s) {
  if (!s || s === "-") return -1;
  const m = String(s).match(/(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?/);
  if (!m) return -1;
  const w = +m[1] || 0, d = +m[2] || 0, h = +m[3] || 0, mi = +m[4] || 0, se = +m[5] || 0;
  return (((w * 7 + d) * 24 + h) * 60 + mi) * 60 + se;
}

function wifiSvg() {
  return `<svg class="wifi" viewBox="0 0 24 24" fill="currentColor"><path d="M12 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm0-4a6 6 0 0 0-4.24 1.76l1.41 1.41A4 4 0 0 1 12 16a4 4 0 0 1 2.83 1.17l1.41-1.41A6 6 0 0 0 12 14zm0-6a12 12 0 0 0-8.49 3.51l1.41 1.41A10 10 0 0 1 12 10a10 10 0 0 1 7.07 2.93l1.41-1.41A12 12 0 0 0 12 8z"/></svg>`;
}

function esc(s) {
  return String(s == null ? "-" : s).replace(/[&<>"]/g, c => ({ "&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;" }[c]));
}

function routerLabel(r) {
  const labels = {
    "1": "MikroTik 1 (us-3.hostddns.us:17409)",
    "2": "MikroTik 2 (us-3.hostddns.us:17690)"
  };
  return labels[r] || "Unknown";
}

function render(data) {
  errBox.style.display = "none";
  const active = data.active || [];
  const secret = data.secret || [];
  const router = data.router || "1";

  const activeMap = new Map();
  active.forEach(a => activeMap.set(a.name, a));

  const rows = secret.map(s => {
    const a = activeMap.get(s.name);
    const on = !!a;
    const ip = on ? (a.address || "-") : (s["remote-address"] || "-");
    const svc = a ? (a.service || s.service || "-") : (s.service || "-");
    const uptime = on ? (a.uptime || "-") : "-";
    const comment = (on ? (a.comment || s.comment) : s.comment) || "-";
    return { name: s.name, on, ip, svc, uptime, comment };
  });

  active.forEach(a => {
    if (!secret.find(s => s.name === a.name)) {
      rows.push({
        name: a.name,
        on: true,
        ip: a.address || "-",
        svc: a.service || "-",
        uptime: a.uptime || "-",
        comment: a.comment || "-",
      });
    }
  });

  const now = Date.now();
  const curOn = new Map();
  rows.forEach(r => {
    curOn.set(r.name, r.on);
    if (prevOn.get(r.name) === true && r.on === false) {
      justOffline.set(r.name, now);
    }
    if (r.on) justOffline.delete(r.name);
  });
  prevOn = curOn;

  const cOn = rows.filter(r => r.on).length;
  document.getElementById("cOn").textContent = cOn;
  document.getElementById("cOff").textContent = rows.length - cOn;
  document.getElementById("cTime").textContent = new Date().toLocaleTimeString();
  footer.textContent = `Router: ${routerLabel(router)} &middot; Refresh otomatis setiap 5 detik`;

  const filter = document.getElementById("filter").value;
  const sort = document.getElementById("sort").value;
  const shown = rows.filter(r =>
    filter === "all" ? true : filter === "on" ? r.on : !r.on
  );

  const isNewOff = r => justOffline.has(r.name) && (now - justOffline.get(r.name)) < NEW_OFFLINE_MS;
  shown.sort((a, b) => {
    if (sort === "uptime_desc") return parseUptime(b.uptime) - parseUptime(a.uptime);
    if (sort === "uptime_asc") return parseUptime(a.uptime) - parseUptime(b.uptime);
    if (sort === "newoffline") return (isNewOff(b) ? 1 : 0) - (isNewOff(a) ? 1 : 0);
    return 0;
  });

  if (!shown.length) {
    grid.innerHTML = "";
    empty.style.display = "block";
    empty.textContent = rows.length
      ? "Tidak ada user yang cocok dengan filter."
      : "Tidak ada data user PPP.";
    return;
  }
  empty.style.display = "none";

  grid.innerHTML = shown.map(r => `
    <div class="card ${r.on ? "on" : "off"}">
      <div class="top">
        ${wifiSvg()}
        <span class="name">${esc(r.name)}</span>
        ${isNewOff(r) ? '<span class="badge-new">BARU OFFLINE</span>' : ""}
        <span class="router-chip">${router === "2" ? "MT2" : "MT1"}</span>
        <span class="status-tag">${r.on ? "ONLINE" : "OFFLINE"}</span>
      </div>
      <div class="row"><span>IP Local</span><span>${esc(r.ip)}</span></div>
      <div class="row"><span>Uptime</span><span>${esc(r.uptime)}</span></div>
      <div class="row"><span>Service</span><span>${esc(r.svc)}</span></div>
      <div class="row"><span>Comment</span><span>${esc(r.comment)}</span></div>
    </div>`).join("");
}

async function load() {
  try {
    const router = routerSel.value;
    const res = await fetch(`api.php?action=status&router=${router}`);
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || "Gagal menghubungi router");
    render(data);
  } catch (e) {
    errBox.textContent = "Error koneksi ke MikroTik: " + e.message;
    errBox.style.display = "block";
  }
}

document.getElementById("refresh").addEventListener("click", load);
document.getElementById("filter").addEventListener("change", load);
document.getElementById("sort").addEventListener("change", load);
routerSel.addEventListener("change", load);
load();
setInterval(load, 5000);
</script>
</body>
</html>