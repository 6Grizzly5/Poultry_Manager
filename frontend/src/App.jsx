import React, { useEffect, useRef, useState } from "react";
import { flushSync } from "react-dom";
import { Bell, Check, Egg, Feather, Menu, Plus, Settings, X, ArrowRight, Wallet, Boxes } from "lucide-react";

const ar = n => new Intl.NumberFormat("fr-FR").format(n) + " Ar";
const demo = {
  stats: [
    { label: "poules et poulets en vie", value: "286", note: "sur 300 au départ" },
    { label: "œufs ramassés aujourd’hui", value: "82", note: "+5,4 % sur la semaine" },
    { label: "kg d’aliments en réserve", value: "420", note: "à surveiller" },
    { label: "Ar de résultat ce mois-ci", value: "385 000", note: "recettes moins dépenses" },
  ],
  flocks: [
    { code: "CHA-001", name: "Poulets de chair · Lot 01", type: "Chair", count: 186, initial: 190, age: "Jour 28", unit: "Poulailler A", status: "En croissance" },
    { code: "PON-001", name: "Poules pondeuses · Lot 01", type: "Ponte", count: 100, initial: 110, age: "Semaine 32", unit: "Poulailler B", status: "En production" },
  ],
  alerts: [
    { title: "Stock d’aliment croissance faible", detail: "42 kg restants, seuil minimum 50 kg" },
    { title: "Pesée à faire", detail: "Lot CHA-001, dernier relevé il y a 7 jours" },
  ],
};
const still = () => window.matchMedia("(prefers-reduced-motion: reduce)").matches;
/* data-in passe à 1 quand la zone entre à l'écran : les animations de données ne jouent qu'une fois */
function useSeen() {
  const ref = useRef(null); const [seen, setSeen] = useState(false);
  useEffect(() => { const el = ref.current; if (!el || !("IntersectionObserver" in window)) return setSeen(true);
    const io = new IntersectionObserver(([e]) => { if (e.isIntersecting) { setSeen(true); io.disconnect(); } }, { threshold: .25 }); io.observe(el); return () => io.disconnect(); }, []);
  return [ref, seen];
}
/* chiffre qui monte jusqu'à sa vraie valeur (les mots autour restent fixes) */
function Count({ text, run }) {
  const m = String(text).match(/^([\d\s\u00a0\u202f]+)(.*)$/); const target = m ? parseInt(m[1].replace(/\D/g, ""), 10) : null;
  const [n, setN] = useState(target);
  useEffect(() => { if (target === null || !run || still()) return setN(target); let raf, t0;
    const tick = t => { t0 ??= t; const k = Math.min(1, (t - t0) / 1100); setN(Math.round(target * (1 - Math.pow(1 - k, 3)))); if (k < 1) raf = requestAnimationFrame(tick); };
    setN(0); raf = requestAnimationFrame(tick); return () => cancelAnimationFrame(raf); }, [target, run]);
  return target === null ? text : new Intl.NumberFormat("fr-FR").format(n) + m[2];
}
const eggs = [71, 74, 70, 76, 78, 75, 79, 77, 80, 78, 81, 79, 84, 82];

/* Pages issues du MLD : colonnes, formulaire d'ajout, lignes de départ */
const pages = {
  "Lots d’élevage": { intro: "Chaque lot est rattaché à un poulailler et à une campagne.", cols: ["code", "name", "type", "count", "unit", "status"], head: ["Code", "Lot", "Production", "Effectif", "Unité", "Statut"],
    form: [["name", "Nom du lot"], ["type", "Production", ["Chair", "Ponte"]], ["count", "Effectif", "number"], ["unit", "Unité", ["Poulailler A", "Poulailler B", "Stockage"]]],
    rows: [["CHA-001", "Poulets de chair · Lot 01", "Chair", 186, "Poulailler A", "En croissance"], ["PON-001", "Poules pondeuses · Lot 01", "Ponte", 100, "Poulailler B", "En production"]],
    make: f => [`${f.type === "Ponte" ? "PON" : "CHA"}-${String(Math.floor(Math.random() * 900) + 100)}`, f.name, f.type, f.count, f.unit, "Nouveau"] },
  "Production": { intro: "Œufs, volailles vivantes et viande, jour après jour.", cols: ["d", "lot", "p", "q", "r"], head: ["Date", "Lot", "Produit", "Quantité", "Rejetés"],
    form: [["lot", "Lot", ["PON-001", "CHA-001"]], ["p", "Produit", ["Œufs", "Poulets vivants", "Viande"]], ["q", "Quantité", "number"], ["r", "Rejetés", "number"]],
    rows: [["12/12", "PON-001", "Œufs", 82, 3], ["11/12", "PON-001", "Œufs", 84, 2], ["10/12", "PON-001", "Œufs", 79, 4]],
    make: f => ["Aujourd’hui", f.lot, f.p, f.q, f.r || 0] },
  "Suivi sanitaire": { intro: "Mortalité, pesées et soins : tout ce qui touche à la santé des lots.", cols: ["d", "lot", "t", "v", "n"], head: ["Date", "Lot", "Relevé", "Valeur", "Note"],
    form: [["lot", "Lot", ["CHA-001", "PON-001"]], ["t", "Relevé", ["Mortalité", "Pesée moyenne", "Vaccin"]], ["v", "Valeur"], ["n", "Note"]],
    rows: [["05/12", "CHA-001", "Pesée moyenne", "1,45 kg", "Échantillon de 20"], ["03/12", "CHA-001", "Mortalité", "2 sujets", "Chaleur"], ["28/11", "PON-001", "Vaccin", "Newcastle", "Rappel fait"]],
    make: f => ["Aujourd’hui", f.lot, f.t, f.v, f.n || "—"] },
  "Stocks & aliments": { intro: "Quand un produit passe sous son seuil, il remonte dans les points à surveiller.", cols: ["name", "cat", "stock", "min"], head: ["Produit", "Catégorie", "En stock", "Seuil"], bar: true,
    form: [["name", "Produit"], ["cat", "Catégorie", ["Aliment", "Vaccin", "Médicament", "Vitamine", "Nettoyage"]], ["stock", "Quantité", "number"], ["min", "Seuil minimum", "number"]],
    rows: [["Aliment croissance", "Aliment", 42, 50], ["Aliment ponte", "Aliment", 378, 120], ["Vaccin Newcastle", "Vaccin", 6, 4], ["Vitamines", "Vitamine", 3, 5]],
    make: f => [f.name, f.cat, f.stock, f.min || 0] },
  "Activités": { intro: "Les gestes techniques de l’équipe : nettoyage, vaccination, réparations.", cols: ["d", "t", "lot", "desc", "cost"], head: ["Date", "Activité", "Lot", "Détail", "Coût"],
    form: [["t", "Activité", ["Nettoyage", "Vaccination", "Réparation", "Livraison"]], ["lot", "Lot", ["—", "CHA-001", "PON-001"]], ["desc", "Détail"], ["cost", "Coût (Ar)", "number"]],
    rows: [["12/12", "Nettoyage", "—", "Désinfection du poulailler A", "15 000 Ar"], ["09/12", "Vaccination", "CHA-001", "Rappel Gumboro", "22 000 Ar"]],
    make: f => ["Aujourd’hui", f.t, f.lot, f.desc || "—", ar(f.cost || 0)] },
  "Finances": { intro: "Dépenses et recettes de l’exploitation, avec le résultat en bas.", cols: ["d", "t", "cat", "desc", "amt"], head: ["Date", "Type", "Catégorie", "Détail", "Montant"], money: true,
    form: [["t", "Type", ["Recette", "Dépense"]], ["cat", "Catégorie"], ["desc", "Détail"], ["amt", "Montant (Ar)", "number"]],
    rows: [["10/12", "Recette", "Œufs", "Vente au marché", 410000], ["08/12", "Dépense", "Aliments", "Sacs croissance", 180000], ["05/12", "Dépense", "Santé", "Vaccins", 45000]],
    make: f => ["Aujourd’hui", f.t, f.cat || "—", f.desc || "—", Number(f.amt) || 0] },
  "Équipe": { intro: "Qui a accès à l’exploitation, et avec quel rôle.", cols: ["name", "mail", "role"], head: ["Nom", "E-mail", "Rôle"],
    form: [["name", "Nom"], ["mail", "E-mail"], ["role", "Rôle", ["Agent", "Gérant", "Admin"]]],
    rows: [["Prosper Andriniaina", "prosper@ivato.mg", "Admin"], ["Hery R.", "hery@ivato.mg", "Agent"]],
    make: f => [f.name, f.mail || "—", f.role] },
};
const top = ["Accueil", "Lots d’élevage", "Production", "Stocks & aliments"];
const topShort = { "Lots d’élevage": "Lots", "Stocks & aliments": "Stocks" };
const drawer = ["Accueil", ...Object.keys(pages)];

function Chart() {
  const w = 420, h = 110, max = 90, min = 60;
  const pts = eggs.map((v, i) => [(i / (eggs.length - 1)) * w, h - ((v - min) / (max - min)) * h]);
  const d = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + " " + p[1].toFixed(1)).join(" ");
  return <svg viewBox={`0 -8 ${w} ${h + 16}`} className="chart" role="img" aria-label="Œufs ramassés sur 14 jours">
    <path d={`${d} L${w} ${h} L0 ${h} Z`} fill="#A9B88F" opacity=".35" /><path className="line" pathLength="1" d={d} fill="none" stroke="#1F3D2B" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" />
    <circle className="end" cx={pts.at(-1)[0]} cy={pts.at(-1)[1]} r="5" fill="#1F3D2B" /></svg>;
}

function Home({ stats, flocks, alerts, go }) {
  const [done, setDone] = useState([]);
  const [ref, seen] = useSeen();
  return <>
    <section className="hero">
      <p className="hero-kicker">Aviculture d’Ivato · samedi 12 décembre</p>
      <h1><span className="ln"><span>Fais grandir ton élevage,</span></span><span className="ln"><span>un lot à la fois.</span></span></h1>
      <p className="hero-sub">Lots, œufs, stocks et comptes au même endroit. Simple à ouvrir le matin, simple à fermer le soir.</p>
      <div className="hero-actions"><button className="btn beige" onClick={() => go("Activités")}>Nouvelle activité</button><button className="btn ghost" onClick={() => go("Lots d’élevage")}>Voir les lots</button></div>
    </section>
    <section className="journal" ref={ref} data-in={seen ? 1 : 0}>
      <h2>Bonjour Prosper, voilà la ferme ce matin.</h2>
      <div className="figures">{stats.map(s => <div key={s.label}><b><Count text={s.value} run={seen} /></b><span>{s.label}</span><small>{s.note}</small></div>)}</div>
      <div className="journal-cols">
        <div>
          <h3>Les lots</h3>
          {flocks.map(f => { const pct = Math.round((f.count / (f.initial || f.count)) * 100); return <div className="lot" key={f.code}>
            <div className="lot-ico">{f.type === "Ponte" ? <Egg size={18} /> : <Feather size={18} />}</div>
            <div className="lot-body"><div className="lot-line"><b>{f.name}</b><span>{f.count} sujets</span></div><div className="meter"><i style={{ width: pct + "%" }} /></div><small>{f.unit} · {f.age} · {f.status}</small></div></div>; })}
          <button className="link" onClick={() => go("Lots d’élevage")}>Gérer les lots <ArrowRight size={15} /></button>
        </div>
        <div>
          <h3>Œufs des deux dernières semaines</h3><Chart />
          <small className="cap">de 71 à 82 œufs par jour, la pente monte doucement</small>
          <h3 className="mt">À faire aujourd’hui</h3>
          {alerts.map((a, i) => <button key={i} className={`todo ${done.includes(i) ? "done" : ""}`} onClick={() => setDone(d => d.includes(i) ? d.filter(x => x !== i) : [...d, i])}>
            <span className="box">{done.includes(i) && <Check size={13} />}</span><span><b>{a.title}</b><small>{a.detail}</small></span></button>)}
        </div>
      </div>
    </section>
  </>;
}

function DataPage({ name, cfg, rows, setRows }) {
  const [f, setF] = useState({});
  const [open, setOpen] = useState(false);
  const [fresh, setFresh] = useState(0);
  const sum = cfg.money ? rows.reduce((s, r) => s + (r[1] === "Recette" ? 1 : -1) * r[4], 0) : null;
  const submit = e => { e.preventDefault(); const v = { ...f }; cfg.form.forEach(([k, , o]) => { if (Array.isArray(o) && !v[k]) v[k] = o[0]; }); setRows([cfg.make(v), ...rows]); setFresh(x => x + 1); setF({}); setOpen(false); };
  return <section className="page">
    <h1>{name}</h1><p className="page-intro">{cfg.intro}</p>
    {sum !== null && <p className="result">Résultat : <b className={sum < 0 ? "neg" : ""}>{ar(sum)}</b></p>}
    <div className="table-wrap"><table><thead><tr>{cfg.head.map(h => <th key={h}>{h}</th>)}{cfg.bar && <th>Niveau</th>}</tr></thead>
      <tbody>{rows.map((r, i) => <tr key={rows.length - i} className={i === 0 && fresh ? "fresh" : ""}>{r.map((c, j) => <td key={j}>{cfg.money && j === 4 ? ar(c) : c}</td>)}
        {cfg.bar && <td><div className={`meter ${r[2] < r[3] ? "low" : ""}`}><i style={{ width: Math.min(100, (r[2] / (r[3] * 2)) * 100) + "%" }} /></div></td>}</tr>)}</tbody></table></div>
    {!open ? <button className="btn green" onClick={() => setOpen(true)}><Plus size={16} /> Ajouter</button> :
      <form className="form" onSubmit={submit}>{cfg.form.map(([k, label, t]) => <label key={k}>{label}
        {Array.isArray(t) ? <select value={f[k] || t[0]} onChange={e => setF({ ...f, [k]: e.target.value })}>{t.map(o => <option key={o}>{o}</option>)}</select> :
          <input type={t || "text"} value={f[k] || ""} onChange={e => setF({ ...f, [k]: e.target.value })} required={k === "name" || k === "q" || k === "count"} />}</label>)}
        <div className="form-actions"><button className="btn green">Enregistrer</button><button type="button" className="btn plain" onClick={() => setOpen(false)}>Annuler</button></div></form>}
  </section>;
}

export default function App() {
  const [active, setActive] = useState("Accueil");
  const [open, setOpen] = useState(false);
  const [api, setApi] = useState("demo");
  const [stats, setStats] = useState(demo.stats);
  const [flocks, setFlocks] = useState(demo.flocks);
  const [alerts, setAlerts] = useState(demo.alerts);
  const [data, setData] = useState(() => Object.fromEntries(Object.entries(pages).map(([k, v]) => [k, v.rows])));

  useEffect(() => {
    const base = import.meta.env.VITE_API_URL || "http://127.0.0.1:8000/api";
    fetch(`${base}/dashboard`, { headers: { Accept: "application/json" } })
      .then(async r => { if (!r.ok) throw new Error("API indisponible"); return r.json(); })
      .then(d => { setApi("connected"); if (d.stats) setStats(d.stats.map(s => ({ ...s, label: s.label, value: s.value + (s.suffix || "") }))); if (d.flocks) setFlocks(d.flocks); if (d.alerts) setAlerts(d.alerts); })
      .catch(() => setApi("demo"));
  }, []);
  useEffect(() => { document.body.style.overflow = open ? "hidden" : ""; window.scrollTo(0, 0); }, [open, active]);
  /* changement de page : fondu natif (View Transitions) si le navigateur le gère, sinon changement direct */
  const go = p => { const swap = () => { setActive(p); setOpen(false); };
    if (p === active) return setOpen(false);
    if (document.startViewTransition && !still()) document.startViewTransition(() => flushSync(swap)); else swap(); };
  const home = active === "Accueil";

  return <div className={`shell ${home ? "is-home" : "is-page"}`}>
    <header className="nav">
      <button className="brand" onClick={() => go("Accueil")}><Feather size={19} /> PoultryManager</button>
      <nav className="nav-links">{top.map(t => <button key={t} className={active === t ? "on" : ""} onClick={() => go(t)}>{topShort[t] || t}</button>)}</nav>
      <div className="nav-right"><span className={`dot ${api}`} title={api === "connected" ? "API connectée" : "Mode aperçu"} /><button className="burger" onClick={() => setOpen(true)} aria-label="Ouvrir le menu"><Menu size={22} /></button></div>
    </header>
    {open && <button className="scrim" onClick={() => setOpen(false)} aria-label="Fermer le menu" />}
    <aside className={`drawer ${open ? "open" : ""}`} aria-hidden={!open}>
      <div className="drawer-head"><b>Aviculture d’Ivato</b><button onClick={() => setOpen(false)} aria-label="Fermer"><X size={20} /></button></div>
      <div className="drawer-list">{drawer.map((p, i) => <button key={p} style={{ "--i": i }} className={active === p ? "on" : ""} onClick={() => go(p)}>{p}</button>)}</div>
      <div className="drawer-foot"><button><Settings size={16} /> Paramètres</button><button><Bell size={16} /> {alerts.length} points à surveiller</button><div className="me"><span>PA</span><div><b>Prosper Andriniaina</b><small>Responsable · {api === "connected" ? "API connectée" : "mode aperçu"}</small></div></div></div>
    </aside>
    <main>{home ? <Home stats={stats} flocks={flocks} alerts={alerts} go={go} /> : <DataPage key={active} name={active} cfg={pages[active] || pages["Lots d’élevage"]} rows={data[active] || []} setRows={r => setData({ ...data, [active]: r })} />}</main>
    <footer className="foot">© 2026 PoultryManager · Aviculture d’Ivato</footer>
  </div>;
}
