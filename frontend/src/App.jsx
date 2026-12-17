import React, { useCallback, useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { ArrowRight, Bell, Check, Egg, Feather, LogOut, Menu, Pencil, Plus, Search, Sparkles, X } from "lucide-react";
import { api, can, session } from "./api";
import { LEVEL, ar, drawer, lookups, mlHistory, pages, toPayload, top } from "./pages";
import Login from "./Login";
import Logo from "./Logo";

const topShort = { "Lots d’élevage": "Lots", "Stocks & aliments": "Stocks" };
const still = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;

/* data-in passe à 1 quand la zone entre à l'écran : les animations de données ne jouent qu'une fois */
function useSeen(dep) {
  const ref = useRef(null); const [seen, setSeen] = useState(false);
  useEffect(() => {
    const el = ref.current; if (!el || !("IntersectionObserver" in window)) return setSeen(true);
    const io = new IntersectionObserver(([e]) => { if (e.isIntersecting) { setSeen(true); io.disconnect(); } }, { threshold: .25 });
    io.observe(el); return () => io.disconnect();
  }, [dep]);
  return [ref, seen];
}
function Count({ text, run }) {
  const m = String(text).match(/^([\d\s\u00a0\u202f]+)(.*)$/); const target = m ? parseInt(m[1].replace(/\D/g, ""), 10) : null;
  const [n, setN] = useState(target);
  useEffect(() => {
    if (target === null || !run || still()) return setN(target); let raf, t0;
    const tick = t => { t0 ??= t; const k = Math.min(1, (t - t0) / 1100); setN(Math.round(target * (1 - Math.pow(1 - k, 3)))); if (k < 1) raf = requestAnimationFrame(tick); };
    setN(0); raf = requestAnimationFrame(tick); return () => cancelAnimationFrame(raf);
  }, [target, run]);
  return target === null ? text : new Intl.NumberFormat("fr-FR").format(n) + m[2];
}

function Chart({ series }) {
  if (!series || series.length < 2) return <p className="cap">Pas encore assez de relevés d’œufs pour tracer la courbe.</p>;
  const w = 420, h = 110, hi = Math.max(...series), lo = Math.min(...series), span = Math.max(1, hi - lo);
  const pts = series.map((v, i) => [(i / (series.length - 1)) * w, h - ((v - lo) / span) * (h - 14) - 7]);
  const d = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + " " + p[1].toFixed(1)).join(" ");
  return <svg viewBox={`0 -8 ${w} ${h + 16}`} className="chart" role="img" aria-label={`Œufs sur ${series.length} jours`}>
    <path d={`${d} L${w} ${h} L0 ${h} Z`} fill="#E0A83A" opacity=".35" />
    <path className="line" pathLength="1" d={d} fill="none" stroke="#3E2A1A" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
    <circle className="end" cx={pts.at(-1)[0]} cy={pts.at(-1)[1]} r="5" fill="#3E2A1A" /></svg>;
}

const Notice = ({ children, retry }) => <div className="notice" role="alert">{children}{retry && <button className="link-btn" onClick={retry}>Réessayer</button>}</div>;

function Home({ me, farmName, go }) {
  const [dash, setDash] = useState(null); const [err, setErr] = useState(""); const [done, setDone] = useState([]);
  const load = useCallback(() => { setErr(""); api("/dashboard").then(setDash).catch(e => setErr(e.message)); }, []);
  useEffect(load, [load]);
  const [ref, seen] = useSeen(!!dash);
  const resolve = a => { setDone(d => [...d, a.id]); api(`/alerts/${a.id}/resolve`, { method: "POST" }).catch(e => { setDone(d => d.filter(x => x !== a.id)); setErr(e.message); }); };
  const date = new Date().toLocaleDateString("fr-FR", { weekday: "long", day: "numeric", month: "long" });
  return <>
    <section className="hero">
      <p className="hero-kicker">{farmName} · {date}</p>
      <h1><span className="ln"><span>Fais grandir ton élevage,</span></span><span className="ln"><span>un lot à la fois.</span></span></h1>
      <p className="hero-sub">Lots, œufs, stocks et comptes au même endroit. Simple à ouvrir le matin, simple à fermer le soir.</p>
      <div className="hero-actions"><button className="btn beige" onClick={() => go("Activités")}>Nouvelle activité</button><button className="btn ghost" onClick={() => go("Lots d’élevage")}>Voir les lots</button></div>
    </section>
    <section className="journal" ref={ref} data-in={seen ? 1 : 0}>
      <h2>Bonjour {me.user.name.split(" ")[0]}, voilà la ferme ce matin.</h2>
      {err && <Notice retry={load}>{err}</Notice>}
      {!dash && !err && <p className="cap">Chargement des chiffres…</p>}
      {dash && <>
        <div className="figures">{dash.stats.map(s => <div key={s.label}><b><Count text={s.value + (s.suffix ? "" : "")} run={seen} />{s.suffix && <em className="suffix">{s.suffix}</em>}</b><span>{s.label}</span><small>{s.note}</small></div>)}</div>
        <div className="journal-cols">
          <div>
            <h3>Les lots</h3>
            {dash.flocks.length === 0 && <p className="cap">Aucun lot actif. Créez-en un dans « Lots d’élevage ».</p>}
            {dash.flocks.map(x => { const pct = Math.round((x.count / (x.initial || x.count || 1)) * 100); return <div className="lot" key={x.id}>
              <div className="lot-ico">{x.type === "Ponte" ? <Egg size={18} /> : <Feather size={18} />}</div>
              <div className="lot-body"><div className="lot-line"><b>{x.name}</b><span>{x.count} sujets</span></div><div className="meter"><i style={{ width: pct + "%" }} /></div><small>{x.unit} · {x.age} · {x.status}</small></div></div>; })}
            <button className="link" onClick={() => go("Lots d’élevage")}>Gérer les lots <ArrowRight size={15} /></button>
          </div>
          <div>
            <h3>Œufs des derniers relevés</h3><Chart series={dash.eggs_series} />
            {dash.eggs_series?.length > 1 && <small className="cap">de {Math.min(...dash.eggs_series)} à {Math.max(...dash.eggs_series)} œufs par jour</small>}
            <h3 className="mt">À surveiller</h3>
            {dash.alerts.length === 0 && <p className="cap">Rien à signaler. Tout est en ordre.</p>}
            {dash.alerts.map(a => <button key={a.id} className={`todo ${done.includes(a.id) ? "done" : ""}`} onClick={() => resolve(a)} disabled={done.includes(a.id)}>
              <span className="box">{done.includes(a.id) && <Check size={13} />}</span><span><b>{a.title}</b><small>{a.detail}</small></span></button>)}
          </div>
        </div>
      </>}
    </section>
  </>;
}

function useDebounced(v, ms = 300) {
  const [d, setD] = useState(v);
  useEffect(() => { const t = setTimeout(() => setD(v), ms); return () => clearTimeout(t); }, [v, ms]);
  return d;
}

function DataPage({ name, cfg, role }) {
  const [rows, setRows] = useState(null); const [total, setTotal] = useState(0); const [err, setErr] = useState(""); const [busyList, setBusyList] = useState(false);
  const [ctx, setCtx] = useState({}); const [open, setOpen] = useState(false); const [f, setF] = useState({}); const [fresh, setFresh] = useState(null);
  const [formErr, setFormErr] = useState(""); const [busy, setBusy] = useState(false); const [sum, setSum] = useState(null); const [gone, setGone] = useState(null);
  const [q, setQ] = useState(""); const [flt, setFlt] = useState({}); const [range, setRange] = useState({}); const [first, setFirst] = useState(true);
  const dq = useDebounced(q); const seq = useRef(0); const [editing, setEditing] = useState(null); const formRef = useRef(null);
  const active = !!(dq || Object.values(flt).some(Boolean) || range.from || range.to);

  const load = useCallback(() => {
    const n = ++seq.current; setErr(""); setBusyList(true);
    const qs = new URLSearchParams();
    if (!cfg.client) { qs.set("per_page", "50"); if (dq) qs.set("q", dq); Object.entries(flt).forEach(([k, v]) => v && qs.set(k, v)); if (range.from) qs.set("from", range.from); if (range.to) qs.set("to", range.to); }
    api(`${cfg.path}${qs.size ? "?" + qs : ""}`).then(r => { if (n !== seq.current) return; setRows(r.data); setTotal(r.total ?? r.data.length); })
      .catch(e => n === seq.current && setErr(e.message)).finally(() => n === seq.current && setBusyList(false));
    if (cfg.summary) { const sq = new URLSearchParams(); if (range.from) sq.set("from", range.from); if (range.to) sq.set("to", range.to); api(`/finance/summary${sq.size ? "?" + sq : ""}`).then(r => setSum(r.data)).catch(() => {}); }
  }, [cfg, dq, flt, range]);
  useEffect(load, [load]);
  useEffect(() => { const t = setTimeout(() => setFirst(false), 1100); return () => clearTimeout(t); }, []);
  useEffect(() => { // listes déroulantes alimentées par l'API (formulaire ET filtres)
    const need = [...new Set([...cfg.fields, ...(cfg.filters || [])].filter(x => x.t === "lookup" || x.from).map(x => x.from))];
    need.forEach(k => api(lookups[k][0], { ttl: 15000 }).then(r => setCtx(c => ({ ...c, [k]: r.data.map(lookups[k][1]) }))).catch(() => {}));
  }, [cfg]);

  const shown = rows && (cfg.client ? rows.filter(r => (!dq || `${r.name} ${r.email}`.toLowerCase().includes(dq.toLowerCase())) && (!flt.role || r.role === flt.role)) : rows);
  const submit = async e => {
    e.preventDefault(); setFormErr(""); setBusy(true);
    try {
      if (editing) await api(cfg.editPath ? cfg.editPath(editing) : `${cfg.path}/${editing.id}`, { method: "PUT", body: toPayload(fields, f, true) });
      else await api(cfg.path, { method: "POST", body: toPayload(cfg.fields, f) });
      setF({}); setOpen(false); setEditing(null); setFresh(editing ? editing.id : Date.now()); setTimeout(() => setFresh(null), 1800); load();
    } catch (x) { setFormErr(x.message); } finally { setBusy(false); }
  };
  const remove = async r => {
    if (!window.confirm("Supprimer cette ligne ?")) return;
    try { await api(cfg.delPath ? cfg.delPath(r) : `${cfg.path}/${r.id}`, { method: "DELETE" }); setGone(r.id); setTimeout(() => { setGone(null); load(); }, 320); } catch (x) { setErr(x.message); }
  };
  const fields = editing ? (cfg.edit === true ? cfg.fields : cfg.edit) : cfg.fields;
  const startEdit = r => { // préremplit le formulaire avec les valeurs de la ligne
    const v = {}; for (const fl of (cfg.edit === true ? cfg.fields : cfg.edit)) { const x = r[fl.k]; v[fl.k] = x == null ? "" : fl.t === "date" ? String(x).slice(0, 10) : String(x); }
    setF(v); setEditing(r); setFormErr(""); setOpen(true); setTimeout(() => formRef.current?.scrollIntoView({ behavior: "smooth", block: "center" }), 60);
  };
  const closeForm = () => { setOpen(false); setEditing(null); setF({}); setFormErr(""); };
  const reset = () => { setQ(""); setFlt({}); setRange({}); };
  const canDel = can(role, cfg.delMin || "none"); const canEdit = !!cfg.edit && can(role, cfg.editMin || "manager");
  const toolbar = cfg.search || cfg.filters || cfg.range;

  return <section className="page">
    {name && <h1 className="reveal-h"><span>{name}</span></h1>}{cfg.intro && <p className="page-intro rise" style={{ "--d": "120ms" }}>{cfg.intro}</p>}
    {sum && <p className="result rise" style={{ "--d": "180ms" }}>{range.from || range.to ? "Sur la période" : "Ce mois-ci"} : <b className={sum.balance < 0 ? "neg" : ""}>{sum.balance < 0 ? "−" : ""}<Count text={ar(Math.abs(sum.balance))} run /></b> <span className="cap inline">({ar(sum.revenues)} de recettes, {ar(sum.expenses)} de dépenses)</span></p>}
    {toolbar && <div className="toolbar rise" style={{ "--d": "220ms" }} role="search">
      {cfg.search && <label className="search"><Search size={15} /><input type="search" placeholder="Rechercher…" aria-label="Rechercher" value={q} onChange={e => setQ(e.target.value)} /></label>}
      {(cfg.filters || []).map(fl => <select key={fl.k} aria-label={fl.label} className={flt[fl.k] ? "set" : ""} value={flt[fl.k] ?? ""} onChange={e => setFlt({ ...flt, [fl.k]: e.target.value })}>
        <option value="">{fl.label} : tous</option>{(fl.opts || ctx[fl.from] || []).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>)}
      {cfg.range && <><label className="date">Du <input type="date" value={range.from ?? ""} onChange={e => setRange({ ...range, from: e.target.value })} /></label><label className="date">au <input type="date" value={range.to ?? ""} onChange={e => setRange({ ...range, to: e.target.value })} /></label></>}
      {active && <button className="link-btn reset" onClick={reset}>Réinitialiser</button>}
    </div>}
    {err && <Notice retry={load}>{err}</Notice>}
    {!rows && !err && <div className="skeleton" aria-label="Chargement">{[0, 1, 2, 3].map(i => <i key={i} style={{ "--i": i }} />)}</div>}
    {rows && <div className={`table-wrap ${busyList ? "dim" : ""}`} data-in={busyList && first ? 0 : 1}>
      <table><thead><tr>{cfg.head.map(h => <th key={h}>{h}</th>)}{cfg.bar && <th>Niveau</th>}{(canDel || canEdit) && <th />}</tr></thead>
        <tbody className={first ? "enter" : ""}>{shown.map((r, i) => <tr key={r.id ?? i} style={{ "--i": Math.min(i, 12) }} className={`${(i === 0 && fresh && !editing) || fresh === r.id ? "fresh" : ""} ${gone === r.id ? "gone" : ""}`}>{cfg.row(r).map((c, j) => <td key={j}>{c}</td>)}
          {cfg.bar && (() => { const b = cfg.bar(r); return <td><div className={`meter ${b.v <= b.min ? "low" : ""}`}><i style={{ width: Math.min(100, (b.v / Math.max(b.min * 2, 1)) * 100) + "%" }} /></div></td>; })()}
          {(canDel || canEdit) && <td className="acts">{canEdit && <button className="x" onClick={() => startEdit(r)} aria-label="Modifier"><Pencil size={14} /></button>}{canDel && <button className="x" onClick={() => remove(r)} aria-label="Supprimer"><X size={15} /></button>}</td>}</tr>)}</tbody></table>
      {shown.length === 0 && <p className="cap empty">{active ? "Aucun résultat pour ces critères." : "Rien ici pour l’instant."} {active && <button className="link-btn" onClick={reset}>Tout afficher</button>}</p>}
      {!cfg.client && total > shown.length && <p className="cap">{shown.length} lignes affichées sur {total}.</p>}
      {shown.length > 0 && active && <p className="cap">{cfg.client ? shown.length : total} résultat{(cfg.client ? shown.length : total) > 1 ? "s" : ""}.</p>}
    </div>}
    {cfg.readOnly ? null : can(role, cfg.min) ? <>
      {!open && <button className="btn green" onClick={() => { setEditing(null); setF({}); setOpen(true); }}><Plus size={16} /> Ajouter</button>}
      <div className="expand" data-open={open ? 1 : 0} ref={formRef}><div className="expand-in" inert={open ? undefined : ""}>
        <form className="form" onSubmit={submit} key={editing ? `e${editing.id}` : "new"}>
          <h3 className="form-title wide">{editing ? "Modifier la ligne" : "Nouvelle ligne"}</h3>
          {fields.map(fl => <label key={fl.k}>{fl.label}
            {fl.t === "select" || fl.t === "lookup" ? <select value={f[fl.k] ?? ""} required={!fl.optional} onChange={e => setF({ ...f, [fl.k]: e.target.value })}>
                <option value="" disabled={!fl.optional}>{fl.optional ? "—" : "Choisir…"}</option>
                {(fl.t === "select" ? fl.opts : ctx[fl.from] || []).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
              : <input type={fl.t} step={fl.step} min={fl.t === "number" ? 0 : undefined} required={!fl.optional} value={f[fl.k] ?? (typeof fl.def === "function" ? fl.def() : "")} onChange={e => setF({ ...f, [fl.k]: e.target.value })} />}</label>)}
          {formErr && <div className="auth-err wide" role="alert">{formErr}</div>}
          <div className="form-actions"><button className="btn green" disabled={busy}>{busy ? "Enregistrement…" : editing ? "Enregistrer les modifications" : "Enregistrer"}</button><button type="button" className="btn plain" onClick={closeForm}>Annuler</button></div>
        </form></div></div>
    </> : <p className="cap">Votre rôle ne permet pas d’ajouter ici.</p>}
  </section>;
}

const MISSING = { avg_weight: "le poids moyen (aucune pesée enregistrée)", feed_consumption: "la consommation d’aliment", water_consumption: "la consommation d’eau" };

function Analysis({ role, go }) {
  const [status, setStatus] = useState(null); const [sum, setSum] = useState(null); const [flocks, setFlocks] = useState([]);
  const [flockId, setFlockId] = useState(""); const [busy, setBusy] = useState(false); const [err, setErr] = useState(""); const [result, setResult] = useState(null); const [refresh, setRefresh] = useState(0);
  useEffect(() => {
    api("/ml/model/status").then(r => setStatus(r.data)).catch(e => setStatus({ available: false, message: e.message }));
    api("/flocks?per_page=100&status=active").then(r => setFlocks(r.data)).catch(() => {});
  }, []);
  useEffect(() => { api("/ml/summary").then(r => setSum(r.data)).catch(() => {}); }, [refresh]);
  const [ref, seen] = useSeen(!!sum);
  const run = async e => {
    e.preventDefault(); setErr(""); setResult(null); setBusy(true);
    try { const r = await api("/ml/mortality/predict", { method: "POST", body: { flock_id: Number(flockId) } }); setResult(r); setRefresh(x => x + 1); }
    catch (x) { setErr(x.message); } finally { setBusy(false); }
  };
  const p = result?.data;
  return <section className="page">
    <h1 className="reveal-h"><span>Analyse intelligente</span></h1>
    <p className="page-intro rise" style={{ "--d": "120ms" }}>Estime, lot par lot, le risque d’au moins un décès dans les 7 prochains jours. C’est une aide à la décision : elle ne remplace pas l’avis d’un vétérinaire.</p>
    {status && !status.available && <Notice>Analyse indisponible : {status.message || "le modèle n’est pas prêt."}</Notice>}
    {status?.available && status.data_source === "synthetic" && <p className="ml-tag rise" style={{ "--d": "160ms" }}><Sparkles size={14} /> Modèle {status.version} entraîné sur des données <b>simulées</b> : les résultats servent à valider la méthode, pas encore à décider sur le terrain.</p>}
    <div className="figures ml-figures" ref={ref} data-in={seen ? 1 : 0}>
      <div><b><Count text={String(sum?.flocks_analyzed ?? 0)} run={seen} /></b><span>lots analysés</span></div>
      <div><b className="risk-high"><Count text={String(sum?.high_risk ?? 0)} run={seen} /></b><span>à risque élevé</span></div>
      <div><b><Count text={String(sum?.medium_risk ?? 0)} run={seen} /></b><span>à risque moyen</span></div>
    </div>
    {can(role, "agent") && <form className="ml-form rise" style={{ "--d": "220ms" }} onSubmit={run}>
      <select required value={flockId} onChange={e => setFlockId(e.target.value)} aria-label="Lot à analyser"><option value="" disabled>Choisir un lot…</option>{flocks.map(x => <option key={x.id} value={x.id}>{x.code} · {x.name}</option>)}</select>
      <button className="btn green" disabled={busy || !flockId || status?.available === false}>{busy ? "Analyse en cours…" : "Analyser ce lot"}</button>
    </form>}
    {err && <Notice>{err}</Notice>}
    {p && <div className={`ml-result level-${p.risk_level}`} key={p.id} aria-live="polite">
      <div className="ml-gauge"><i style={{ "--w": Math.round(p.risk_probability * 100) + "%" }} /></div>
      <div className="ml-line"><b className="ml-pct"><Count text={`${Math.round(p.risk_probability * 100)} %`} run /></b><span className="ml-level">Risque {LEVEL[p.risk_level].toLowerCase()}</span></div>
      <p>Probabilité d’au moins un décès sur le lot <b>{p.flock?.code}</b> dans les {p.horizon_days} prochains jours.</p>
      <small>Modèle {p.model_name} v{p.model_version}{p.data_source === "synthetic" ? " · données simulées" : ""} · analysé le {new Date().toLocaleDateString("fr-FR")}</small>
      {result.missing_features?.length > 0 && <p className="ml-partial">Analyse partielle : {result.missing_features.map(k => MISSING[k] || k).join(", ")} {result.missing_features.length > 1 ? "n’ont pas été mesurés" : "n’a pas été mesuré"}. <button className="link-btn" onClick={() => go("Relevés quotidiens")}>Saisir les relevés quotidiens</button></p>}
    </div>}
    <h2 className="ml-h2 rise" style={{ "--d": "260ms" }}>Historique des analyses</h2>
    <DataPage key={`h${refresh}`} name="" cfg={mlHistory} role={role} />
  </section>;
}

export default function App() {
  const [auth, setAuth] = useState(session.token ? "checking" : "out");
  const [me, setMe] = useState(null); const [active, setActive] = useState("Accueil"); const [open, setOpen] = useState(false); const [unread, setUnread] = useState(0);
  const boot = useCallback(() => {
    api("/auth/me").then(({ data }) => {
      if (!data.exploitations.some(x => String(x.id) === session.farm)) session.setFarm(data.exploitations[0]?.id);
      setMe(data); setAuth("in");
      api("/notifications").then(r => setUnread(r.unread)).catch(() => {});
    }).catch(() => { session.clear(); setAuth("out"); });
  }, []);
  useEffect(() => { if (session.token) boot(); const out = () => { setMe(null); setAuth("out"); }; window.addEventListener("pm:logout", out); return () => window.removeEventListener("pm:logout", out); }, [boot]);
  useEffect(() => { document.body.style.overflow = open ? "hidden" : ""; window.scrollTo(0, 0); }, [open, active]);

  const go = p => {
    const swap = () => { setActive(p); setOpen(false); };
    if (p === active) return setOpen(false);
    if (document.startViewTransition && !still()) document.startViewTransition(() => flushSync(swap)); else swap();
  };
  const logout = async () => { await api("/auth/logout", { method: "POST" }).catch(() => {}); session.clear(); setMe(null); setOpen(false); setActive("Accueil"); setAuth("out"); };
  const switchFarm = id => { session.setFarm(id); setActive("Accueil"); setOpen(false); setMe({ ...me }); };

  if (auth === "checking") return <div className="auth"><p className="auth-wait">Connexion en cours…</p></div>;
  if (auth === "out") return <Login onDone={() => { setAuth("checking"); boot(); }} />;
  const farm = me.exploitations.find(x => String(x.id) === session.farm);
  if (!farm) return <div className="auth"><div className="auth-card"><h1>Aucune exploitation.</h1><p>Ce compte n’est rattaché à aucune exploitation. Demandez à un administrateur de vous ajouter, ou déconnectez-vous et créez-en une.</p><button className="btn beige" onClick={logout}>Se déconnecter</button></div></div>;
  const home = active === "Accueil";

  return <div className={`shell ${home ? "is-home" : "is-page"}`}>
    <header className="nav">
      <button className="brand" onClick={() => go("Accueil")}><Logo size={32} /> PoultryManager</button>
      <nav className="nav-links">{top.map(t => <button key={t} className={active === t ? "on" : ""} onClick={() => go(t)}>{topShort[t] || t}</button>)}</nav>
      <div className="nav-right"><button className="burger" onClick={() => setOpen(true)} aria-label="Ouvrir le menu"><Menu size={22} /></button></div>
    </header>
    {open && <button className="scrim" onClick={() => setOpen(false)} aria-label="Fermer le menu" />}
    <aside className={`drawer ${open ? "open" : ""}`} aria-hidden={!open}>
      <div className="drawer-head"><b>{farm.name}</b><button onClick={() => setOpen(false)} aria-label="Fermer"><X size={20} /></button></div>
      {me.exploitations.length > 1 && <select className="farm-select" value={farm.id} onChange={e => switchFarm(e.target.value)}>{me.exploitations.map(x => <option key={x.id} value={x.id}>{x.name}</option>)}</select>}
      <div className="drawer-list">{drawer.map((p, i) => <button key={p} style={{ "--i": i }} className={`${active === p ? "on" : ""} ${top.includes(p) ? "dup" : ""}`} onClick={() => go(p)}>{p}</button>)}</div>
      <div className="drawer-foot">
        <button onClick={() => api("/notifications/read", { method: "POST" }).then(() => setUnread(0))}><Bell size={16} /> {unread} notification{unread > 1 ? "s" : ""} non lue{unread > 1 ? "s" : ""}</button>
        <button className="logout" onClick={logout}><LogOut size={16} /> Se déconnecter</button>
        <div className="me"><span>{me.user.name.split(" ").map(w => w[0]).slice(0, 2).join("")}</span><div><b>{me.user.name}</b><small>{{ admin: "Administrateur", manager: "Responsable", agent: "Agent" }[farm.role]}</small></div></div>
      </div>
    </aside>
    <main key={farm.id}>{home ? <Home me={me} farmName={farm.name} go={go} /> : active === "Analyse intelligente" ? <Analysis role={farm.role} go={go} /> : <DataPage key={active} name={active} cfg={pages[active]} role={farm.role} />}</main>
    <footer className="foot">© 2026 PoultryManager · {farm.name}</footer>
  </div>;
}
