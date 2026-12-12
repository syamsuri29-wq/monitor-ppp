require("dotenv").config();
const express = require("express");
const path = require("path");
const { RouterOSAPI } = require("node-routeros");

const app = express();
app.use(express.json());

const ROUTERS = [
  {
    id: "r1",
    name: "MikroTik 1 (us-3)",
    type: "api",
    host: process.env.MT_HOST || "us-3.hostddns.us",
    port: parseInt(process.env.MT_PORT || "17409", 10),
    user: process.env.MT_USER || "gem1234",
    pass: process.env.MT_PASS || "gem1234",
  },
  {
    id: "r2",
    name: "MikroTik 2 (id-19)",
    type: "rest",
    host: "id-19.hostddns.us",
    port: 15588,
    user: "admin",
    pass: "gem1234",
  },
];

let activeRouterId = ROUTERS[0].id;

const offlineSince = new Map();

function trackOffline(active, secret) {
  const activeNames = new Set((active || []).map((a) => a.name));
  const allNames = new Set([
    ...(active || []).map((a) => a.name),
    ...(secret || []).map((s) => s.name),
  ]);
  const now = Date.now();
  for (const name of allNames) {
    if (activeNames.has(name)) {
      offlineSince.delete(name);
    } else {
      if (!offlineSince.has(name)) offlineSince.set(name, now);
    }
  }
  const offline5 = [];
  for (const [name, ts] of offlineSince) {
    if (now - ts >= 5 * 60 * 1000) offline5.push(name);
  }
  return offline5;
}
function resolveRouter(req) {
  const id = (req.query && req.query.router) || activeRouterId;
  return ROUTERS.find((r) => r.id === id) || ROUTERS[0];
}
function activeRouter() {
  return ROUTERS.find((r) => r.id === activeRouterId) || ROUTERS[0];
}

async function apiFetch(router, command) {
  const client = new RouterOSAPI({
    host: router.host,
    port: router.port,
    user: router.user,
    password: router.pass,
    timeout: 10,
  });
  client.on("error", () => {});
  try {
    await client.connect();
    const data = await client.write(command);
    await client.close();
    return data;
  } catch (e) {
    try {
      await client.close();
    } catch (_) {}
    if (e.message && e.message.includes("ECONNREFUSED")) {
      throw new Error(`Tidak dapat menghubungi router ${router.host}:${router.port} (Connection Refused).`);
    }
    if (e.message && e.message.includes("cannot log in")) {
      throw new Error("Autentikasi gagal. Periksa user/password MikroTik.");
    }
    if (e.message && e.message.includes("Timed out")) {
      throw new Error(`Timeout menghubungi router ${router.host}:${router.port}.`);
    }
    throw new Error(`MikroTik ${command} -> ${e.message}`);
  }
}

async function restFetch(router, endpoint) {
  const url = `http://${router.host}:${router.port}/rest/${endpoint}`;
  const auth = "Basic " + Buffer.from(`${router.user}:${router.pass}`).toString("base64");
  let res;
  try {
    res = await fetch(url, { headers: { Authorization: auth } });
  } catch (e) {
    throw new Error(`Tidak dapat menghubungi router ${router.host}:${router.port} (${e.message}).`);
  }
  if (res.status === 401) throw new Error("Autentikasi gagal. Periksa user/password MikroTik.");
  if (!res.ok) {
    const text = await res.text().catch(() => "");
    throw new Error(`MikroTik ${endpoint} -> HTTP ${res.status} ${text}`);
  }
  return res.json();
}

async function routerFetch(router, kind) {
  if (router.type === "rest") {
    return restFetch(router, kind === "active" ? "ppp/active" : "ppp/secret");
  }
  return apiFetch(router, kind === "active" ? "/ppp/active/print" : "/ppp/secret/print");
}

app.use((req, res, next) => {
  res.set("Cache-Control", "no-store, no-cache, must-revalidate, private");
  next();
});
app.use(express.static(path.join(__dirname, "public")));

app.get("/api/routers", (req, res) => {
  res.json(ROUTERS.map((r) => ({ id: r.id, name: r.name })));
});

app.get("/api/active-router", (req, res) => {
  res.json({ id: activeRouterId });
});

app.post("/api/active-router", (req, res) => {
  const id = req.body && req.body.id;
  if (!ROUTERS.find((r) => r.id === id)) {
    return res.status(400).json({ error: "Router tidak dikenal." });
  }
  activeRouterId = id;
  res.json({ id: activeRouterId });
});

app.get("/api/ppp/active", async (req, res) => {
  try {
    res.json(await routerFetch(resolveRouter(req), "active"));
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

app.get("/api/ppp/secret", async (req, res) => {
  try {
    res.json(await routerFetch(resolveRouter(req), "secret"));
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

app.get("/api/status", async (req, res) => {
  try {
    const r = resolveRouter(req);
    const [active, secret] = await Promise.all([
      routerFetch(r, "active"),
      routerFetch(r, "secret"),
    ]);
    const offline5min = trackOffline(active, secret);
    res.json({ active, secret, router: r.id, offline5min });
  } catch (e) {
    res.status(502).json({ error: e.message });
  }
});

const PORT = process.env.PORT || 3000;
app.listen(PORT, () => {
  console.log(`MikroTik PPP monitor http://localhost:${PORT}`);
  console.log(`Active router: ${activeRouter().name}`);
});