// Client HTTP unique : jeton Sanctum + exploitation active envoyés à chaque appel.
/**
 * URL de l'API. Si le front est ouvert via l'adresse du PC (ex. http://192.168.1.20:5173 depuis un téléphone),
 * « 127.0.0.1 » désignerait le téléphone lui-même : on remplace alors par l'adresse utilisée pour ouvrir le front.
 */
function resolveBase() {
  const raw = (import.meta.env?.VITE_API_URL || "").replace(/\/$/, "");
  if (typeof location === "undefined") return raw || "http://127.0.0.1:8000/api";
  const isLocal = h => ["localhost", "127.0.0.1", "[::1]", "::1"].includes(h);
  if (!raw) return `${location.protocol}//${location.hostname}:8000/api`;
  try { const u = new URL(raw); if (isLocal(u.hostname) && !isLocal(location.hostname)) { u.hostname = location.hostname; return u.toString().replace(/\/$/, ""); } } catch { /* URL invalide : on garde la valeur brute */ }
  return raw;
}
const BASE = resolveBase();
const mem = {};
const memory = { getItem: k => mem[k] ?? null, setItem: (k, v) => { mem[k] = v; }, removeItem: k => { delete mem[k]; } };
const tab = typeof sessionStorage !== "undefined" ? sessionStorage : memory;   // effacé à la fermeture de l'onglet
const disk = typeof localStorage !== "undefined" ? localStorage : memory;      // gardé seulement si « Rester connecté »
if (disk.getItem("pm_remember") !== "1") { disk.removeItem("pm_token"); disk.removeItem("pm_farm"); } // ancien jeton laissé par une version précédente

const inflight = new Map(), cache = new Map();

export const session = {
  get token() { return tab.getItem("pm_token") ?? (disk.getItem("pm_remember") === "1" ? disk.getItem("pm_token") : null); },
  get farm() { return tab.getItem("pm_farm") ?? disk.getItem("pm_farm"); },
  setToken(t, remember = false) { this.clear(); (remember ? disk : tab).setItem("pm_token", t); if (remember) disk.setItem("pm_remember", "1"); },
  setFarm(id) { const st = disk.getItem("pm_token") ? disk : tab; id ? st.setItem("pm_farm", String(id)) : st.removeItem("pm_farm"); },
  clear() { for (const st of [tab, disk]) { st.removeItem("pm_token"); st.removeItem("pm_farm"); st.removeItem("pm_remember"); } inflight.clear(); cache.clear(); },
};

export class ApiError extends Error {
  constructor(status, message, errors) { super(message); this.status = status; this.errors = errors; }
}

async function request(path, { method = "GET", body } = {}) {
  let res;
  try {
    res = await fetch(BASE + path, {
      method, body: body ? JSON.stringify(body) : undefined,
      headers: { Accept: "application/json", ...(body ? { "Content-Type": "application/json" } : {}),
        ...(session.token ? { Authorization: `Bearer ${session.token}` } : {}),
        ...(session.farm ? { "X-Exploitation-Id": session.farm } : {}) },
    });
  } catch { throw new ApiError(0, "Serveur injoignable. Vérifiez que Laravel tourne (php artisan serve)."); }
  if (res.status === 204) return null;
  const data = await res.json().catch(() => ({}));
  if (res.status === 401 && session.token && typeof window !== "undefined") { session.clear(); window.dispatchEvent(new Event("pm:logout")); }
  if (!res.ok) throw new ApiError(res.status, (data.errors && Object.values(data.errors)[0]?.[0]) || data.message || `Erreur ${res.status}`, data.errors);
  return data;
}

/**
 * Point d'entrée unique. Deux GET identiques lancés en même temps (ex. React StrictMode en `npm run dev`,
 * qui exécute chaque effet deux fois) partagent UNE seule requête réseau. `ttl` met le résultat en cache
 * quelques secondes ; toute écriture (POST/PUT/DELETE) vide ce cache.
 */
export function api(path, opts = {}) {
  if ((opts.method || "GET") !== "GET") { cache.clear(); return request(path, opts); }
  const key = `${session.token}|${session.farm}|${path}`;
  const hit = cache.get(key);
  if (hit && hit.exp > Date.now()) return Promise.resolve(hit.data);
  if (inflight.has(key)) return inflight.get(key);
  const p = request(path, opts).then(d => { if (opts.ttl) cache.set(key, { exp: Date.now() + opts.ttl, data: d }); return d; }).finally(() => inflight.delete(key));
  inflight.set(key, p);
  return p;
}

export const RANK = { agent: 1, manager: 2, admin: 3 };
export const can = (role, min) => (RANK[role] || 0) >= (RANK[min] || 99);
