require("dotenv").config();
const express = require("express");
const path = require("path");
const { RouterOSAPI } = require("node-routeros");

const app = express();

const MIKROTIK_1 = {
  host: process.env.MT1_HOST || process.env.MT_HOST || "us-3.hostddns.us",
  port: parseInt(process.env.MT1_PORT || process.env.MT_PORT || "17409", 10),
  user: process.env.MT1_USER || process.env.MT_USER || "gem1234",
  pass: process.env.MT1_PASS || process.env.MT_PASS || "gem1234",
};

const MIKROTIK_2 = {
  host: process.env.MT2_HOST || "us-3.hostddns.us",
  port: parseInt(process.env.MT2_PORT || "17690", 10),
  user: process.env.MT2_USER || "admin",
  pass: process.env.MT2_PASS || "gem1234",
};

function mtConfig(router) {
  return router === "2" ? MIKROTIK_2 : MIKROTIK_1;
}

async function mtGet(router, command) {
  const cfg = mtConfig(router);
  const client = new RouterOSAPI({
    host: cfg.host,
    port: cfg.port,
    user: cfg.user,
    password: cfg.pass,
    timeout: 10,
  });
  client.on("error", () => {});

  try {
    await client.connect();
    const data = await client.write(command);
    await client.close();
    return data;
  } catch (e) {
    try { await client.close(); } catch (_) {}
    if (e.message && e.message.includes("ECONNREFUSED")) {
      throw new Error(`Tidak dapat menghubungi router ${cfg.host}:${cfg.port} (Connection Refused). Pastikan layanan api aktif & port terbuka.`);
    }
    if (e.message && e.message.includes("cannot log in")) {
      throw new Error("Autentikasi gagal. Periksa user/password MikroTik.");
    }
    throw new Error(`MikroTik ${command} -> ${e.message}`);
  }
}

// Konfigurasi WhatsApp (Fonnte)
const WA_NUMBER = process.env.WA_NUMBER || "08155939416";
const FONNTE_TOKEN = process.env.FONNTE_TOKEN;
const FONNTE_API_URL = process.env.FONNTE_API_URL || "https://api.fonnte.com/send";
const WA_POLL_INTERVAL_MS = parseInt(process.env.WA_POLL_INTERVAL_MS || "30000", 10);

async function sendWhatsApp(message) {
  if (!FONNTE_TOKEN) {
    console.log("[WA] FONNTE_TOKEN belum diatur, pesan tidak terkirim:", message);
    return;
  }
  try {
    const payload = new URLSearchParams();
    payload.append("target", WA_NUMBER);
    payload.append("message", message);
    payload.append("countryCode", "62"); // Indonesia

    const res = await fetch(FONNTE_API_URL, {
      method: "POST",
      headers: {
        "Authorization": FONNTE_TOKEN,
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: payload,
    });

    const result = await res.json();
    if (res.ok && result.status === true) {
      console.log("[WA] Pesan terkirim ke", WA_NUMBER, "| Response:", result.message);
    } else {
      console.error("[WA] Gagal kirim:", result.reason || result.message || "Unknown error");
    }
  } catch (e) {
    console.error("[WA] Error mengirim pesan WhatsApp:", e.message);
  }
}

const previousActive = new Map();

function getProp(item, ...keys) {
  for (const key of keys) {
    if (item[key] !== undefined) return item[key];
  }
  return "-";
}

function formatWaktu() {
  return new Date().toLocaleString("id-ID", { timeZone: "Asia/Jakarta" });
}

async function checkConnectionChanges() {
  try {
    const active = await mtGet("1", "/ppp/active/print");
    const current = new Map();

    for (const item of active) {
      const name = getProp(item, "name", "user", "username") || "-";
      current.set(name, item);
    }

    for (const [name, item] of current) {
      if (!previousActive.has(name)) {
        const uptime = getProp(item, "uptime", "up-time") || "-";
        const service = getProp(item, "service") || "-";
        const caller = getProp(item, "caller", "caller-id", "callerId") || "-";
        const address = getProp(item, "address", "remote-address") || "-";
        await sendWhatsApp(
          `*User Baru Aktif*\n` +
          `Nama: ${name}\n` +
          `Service: ${service}\n` +
          `Caller-ID: ${caller}\n` +
          `Address: ${address}\n` +
          `Uptime: ${uptime}\n` +
          `Waktu: ${formatWaktu()}`
        );
      }
    }

    for (const [name] of previousActive) {
      if (!current.has(name)) {
        await sendWhatsApp(
          `*User Offline*\n` +
          `Nama: ${name}\n` +
          `Waktu: ${formatWaktu()}`
        );
      }
    }

    previousActive.clear();
    for (const [k, v] of current) previousActive.set(k, v);
  } catch (e) {
    console.error("[WA] Gagal memeriksa perubahan koneksi:", e.message);
  }
}

app.use(express.static(path.join(__dirname, "public")));

app.get("/api/ppp/active", async (req, res) => {
  try {
    const router = req.query.router || "1";
    res.json(await mtGet(router, "/ppp/active/print"));
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

app.get("/api/ppp/secret", async (req, res) => {
  try {
    const router = req.query.router || "1";
    res.json(await mtGet(router, "/ppp/secret/print"));
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

app.get("/api/status", async (req, res) => {
  try {
    const router = req.query.router || "1";
    const [active, secret] = await Promise.all([
      mtGet(router, "/ppp/active/print"),
      mtGet(router, "/ppp/secret/print"),
    ]);
    res.json({ active, secret, router });
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

setInterval(checkConnectionChanges, WA_POLL_INTERVAL_MS);
checkConnectionChanges();

const PORT = process.env.PORT || 3000;
app.listen(PORT, () => {
  console.log(`MikroTik PPP monitor http://localhost:${PORT}`);
  console.log(`Router 1: ${MIKROTIK_1.host}:${MIKROTIK_1.port}`);
  console.log(`Router 2: ${MIKROTIK_2.host}:${MIKROTIK_2.port}`);
  console.log(`WhatsApp (Fonnte) notifikasi ke ${WA_NUMBER} (interval ${WA_POLL_INTERVAL_MS}ms)`);
});
