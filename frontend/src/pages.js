// Une page = un endpoint Laravel : colonnes, formulaire d'ajout, droit minimum (l'API reste l'arbitre final).
const dd = s => (s ? `${String(s).slice(8, 10)}/${String(s).slice(5, 7)}` : "—");
export const ar = n => new Intl.NumberFormat("fr-FR").format(Math.round(n)) + " Ar";
export const today = () => new Date().toISOString().slice(0, 10);
const TYPE = { chair: "Chair", ponte: "Ponte" };
const UNIT = { chair: "Chair", ponte: "Ponte", stockage: "Stockage", mixte: "Mixte" };
const STATUS = { active: "Actif", completed: "Terminé", suspended: "Suspendu", planned: "Prévu", cancelled: "Annulé" };
const PROD = { eggs: "Œufs", live_birds: "Volailles vivantes", meat: "Viande", other: "Autre" };
const CAT = { feed: "Aliment", vaccine: "Vaccin", medicine: "Médicament", vitamin: "Vitamine", cleaning: "Nettoyage", other: "Autre" };
const MOVE = { entry: "Entrée", exit: "Sortie", consumption: "Consommation", adjustment: "Ajustement", initial: "Stock initial" };
const ROLE = { admin: "Admin", manager: "Gérant", agent: "Agent" };
const o = m => Object.entries(m);
const f = (k, label, t = "text", extra = {}) => ({ k, label, t, ...extra });
const flock = f("flock_id", "Lot", "lookup", { from: "flocks" });
const trunc = (s, n = 38) => (s && s.length > n ? s.slice(0, n) + "…" : s || "—");

export const lookups = {
  flocks: ["/flocks?per_page=100", x => [x.id, `${x.code} · ${x.name}`]],
  units: ["/production-units?per_page=100", x => [x.id, `${x.code} · ${x.name}`]],
  cycles: ["/production-cycles?per_page=100", x => [x.id, x.name]],
  inputs: ["/products?per_page=100", x => [x.id, `${x.name} (${x.unit})`]],
};

export const pages = {
  "Lots d’élevage": { path: "/flocks", min: "manager", intro: "Chaque lot est rattaché à un poulailler et à un cycle.",
    head: ["Code", "Lot", "Production", "Effectif", "Unité", "Statut"],
    row: x => [x.code, x.name, TYPE[x.production_type], `${x.current_count} / ${x.initial_count}`, x.production_unit?.name ?? "—", STATUS[x.status] ?? x.status],
    fields: [f("name", "Nom du lot"), f("code", "Code"), f("production_type", "Production", "select", { opts: o(TYPE) }), f("initial_count", "Effectif de départ", "number"),
      f("production_unit_id", "Unité", "lookup", { from: "units" }), f("campaign_id", "Cycle", "lookup", { from: "cycles" }), f("entry_date", "Date d’arrivée", "date", { def: today })] },
  "Unités": { path: "/production-units", min: "manager", intro: "Les poulaillers et magasins de l’exploitation.",
    head: ["Code", "Nom", "Type", "Capacité", "Statut"], row: x => [x.code, x.name, UNIT[x.unit_type], x.capacity, x.status],
    fields: [f("code", "Code"), f("name", "Nom"), f("unit_type", "Type", "select", { opts: o(UNIT) }), f("capacity", "Capacité", "number")] },
  "Cycles": { path: "/production-cycles", min: "manager", intro: "Un cycle regroupe les lots d’une même campagne d’élevage.",
    head: ["Cycle", "Production", "Début", "Fin prévue", "Statut"], row: x => [x.name, TYPE[x.production_type], dd(x.start_date), dd(x.planned_end_date), STATUS[x.status] ?? x.status],
    fields: [f("name", "Nom"), f("production_type", "Production", "select", { opts: o(TYPE) }), f("start_date", "Début", "date", { def: today }), f("planned_end_date", "Fin prévue", "date", { optional: true })] },
  "Production": { path: "/productions", min: "agent", delMin: "manager", intro: "Œufs, volailles vivantes et viande, jour après jour.",
    head: ["Date", "Lot", "Produit", "Quantité", "Rejetés"], row: x => [dd(x.recorded_at), x.flock?.code ?? "—", PROD[x.product_type], `${x.quantity} ${x.unit}`, x.rejected_quantity],
    fields: [flock, f("product_type", "Produit", "select", { opts: o(PROD) }), f("quantity", "Quantité", "number", { step: "0.01" }), f("unit", "Unité", "text", { def: () => "œufs" }),
      f("rejected_quantity", "Rejetés", "number", { optional: true }), f("recorded_at", "Date", "date", { def: today })] },
  "Mortalité": { path: "/mortalities", min: "agent", delMin: "manager", intro: "Chaque décès diminue l’effectif du lot ; supprimer un relevé le rétablit.",
    head: ["Date", "Lot", "Nombre", "Cause", "Note"], row: x => [dd(x.recorded_at), x.flock?.code ?? "—", x.quantity, x.cause ?? "—", trunc(x.notes)],
    fields: [flock, f("quantity", "Nombre de sujets", "number"), f("cause", "Cause", "text", { optional: true }), f("recorded_at", "Date", "date", { def: today })] },
  "Pesées": { path: "/weights", min: "agent", delMin: "manager", intro: "Poids moyen calculé à partir de l’échantillon pesé.",
    head: ["Date", "Lot", "Échantillon", "Poids total", "Moyenne"], row: x => [dd(x.recorded_at), x.flock?.code ?? "—", x.sample_count, `${x.total_weight_kg} kg`, `${x.average_weight_kg} kg`],
    fields: [flock, f("sample_count", "Sujets pesés", "number"), f("total_weight_kg", "Poids total (kg)", "number", { step: "0.001" }), f("recorded_at", "Date", "date", { def: today })] },
  "Stocks & aliments": { path: "/products", min: "manager", delMin: "manager", intro: "Sous son seuil, un produit passe en alerte sur l’accueil.",
    head: ["Produit", "Catégorie", "En stock", "Seuil"], bar: x => ({ v: x.current_quantity, min: x.minimum_quantity }),
    row: x => [x.name, CAT[x.category], `${x.current_quantity} ${x.unit}`, `${x.minimum_quantity} ${x.unit}`],
    fields: [f("name", "Produit"), f("category", "Catégorie", "select", { opts: o(CAT) }), f("unit", "Unité", "text", { def: () => "kg" }),
      f("minimum_quantity", "Seuil minimum", "number", { step: "0.001", optional: true }), f("initial_quantity", "Stock de départ", "number", { step: "0.001", optional: true })] },
  "Mouvements": { path: "/stock-movements", min: "agent", intro: "Registre des entrées, sorties et consommations. On corrige par un ajustement, jamais par effacement.",
    head: ["Date", "Produit", "Mouvement", "Quantité", "Par"], row: x => [dd(x.created_at), x.input?.name ?? "—", MOVE[x.movement_type], `${x.quantity} ${x.input?.unit ?? ""}`, x.user?.name ?? "—"],
    fields: [f("input_id", "Produit", "lookup", { from: "inputs" }), f("movement_type", "Mouvement", "select", { opts: o(MOVE).filter(([k]) => k !== "initial") }),
      f("quantity", "Quantité", "number", { step: "0.001" }), f("reference", "Référence", "text", { optional: true })] },
  "Relevés quotidiens": { path: "/daily-metrics", min: "agent", delMin: "manager", intro: "Aliment et eau consommés par le lot dans la journée. Ils nourrissent l’analyse intelligente.",
    head: ["Date", "Lot", "Aliment", "Eau"], row: x => [dd(x.recorded_at), x.flock?.code ?? "—", x.feed_consumption_kg == null ? "—" : `${x.feed_consumption_kg} kg`, x.water_consumption_l == null ? "—" : `${x.water_consumption_l} L`],
    fields: [flock, f("recorded_at", "Date", "date", { def: today }), f("feed_consumption_kg", "Aliment (kg, tout le lot)", "number", { step: "0.001", optional: true, nullable: true }), f("water_consumption_l", "Eau (litres, tout le lot)", "number", { step: "0.01", optional: true, nullable: true })] },
  "Activités": { path: "/activities", min: "agent", delMin: "manager", intro: "Les gestes techniques de l’équipe : nettoyage, vaccination, réparations.",
    head: ["Date", "Activité", "Lot", "Détail", "Coût"], row: x => [dd(x.performed_at), x.activity_type, x.flock?.code ?? "—", trunc(x.description), ar(x.cost)],
    fields: [f("activity_type", "Activité"), f("performed_at", "Date", "date", { def: today }), { ...flock, optional: true }, f("description", "Détail", "text", { optional: true }), f("cost", "Coût (Ar)", "number", { optional: true })] },
  "Dépenses": { path: "/expenses", min: "manager", summary: true, intro: "Tout ce que l’exploitation dépense. Le détail de chaque ligne est chiffré dans la base.",
    head: ["Date", "Catégorie", "Détail", "Montant"], row: x => [dd(x.spent_at), x.category, trunc(x.description), ar(x.amount)],
    fields: [f("category", "Catégorie"), f("description", "Détail"), f("amount", "Montant (Ar)", "number"), f("spent_at", "Date", "date", { def: today })] },
  "Recettes": { path: "/revenues", min: "manager", summary: true, intro: "Tout ce que l’exploitation encaisse. Le détail de chaque ligne est chiffré dans la base.",
    head: ["Date", "Catégorie", "Détail", "Montant"], row: x => [dd(x.received_at), x.category, trunc(x.description), ar(x.amount)],
    fields: [f("category", "Catégorie"), f("description", "Détail"), f("amount", "Montant (Ar)", "number"), f("received_at", "Date", "date", { def: today })] },
  "Équipe": { path: "/members", min: "admin", delMin: "admin", delPath: x => `/members/${x.id}`, intro: "Qui a accès à l’exploitation, et avec quel rôle. Les téléphones sont chiffrés et visibles des administrateurs seulement.",
    head: ["Nom", "E-mail", "Téléphone", "Rôle"], row: x => [x.name, x.email, x.phone ?? "—", ROLE[x.role]],
    fields: [f("email", "E-mail", "email"), f("role", "Rôle", "select", { opts: o(ROLE) }), f("name", "Nom (nouveau compte)", "text", { optional: true }), f("phone", "Téléphone (facultatif)", "tel", { optional: true }), f("password", "Mot de passe (nouveau compte)", "password", { optional: true })] },
};
// ===== Recherche et filtres : mêmes noms que les paramètres de l'API (?q=, ?production_type=, ?from=, ...) =====
const flt = (k, label, opts) => ({ k, label, opts });
const fl2 = (k, label, from) => ({ k, label, from });
Object.assign(pages["Lots d’élevage"], { search: true, filters: [flt("production_type", "Production", o(TYPE)), flt("status", "Statut", o({ active: "Actif", completed: "Terminé", suspended: "Suspendu" })), fl2("production_unit_id", "Unité", "units")] });
Object.assign(pages["Unités"], { search: true, filters: [flt("unit_type", "Type", o(UNIT))] });
Object.assign(pages["Cycles"], { search: true, filters: [flt("production_type", "Production", o(TYPE)), flt("status", "Statut", o({ planned: "Prévu", active: "Actif", completed: "Terminé", cancelled: "Annulé" }))] });
Object.assign(pages["Production"], { filters: [fl2("flock_id", "Lot", "flocks"), flt("product_type", "Produit", o(PROD))] });
Object.assign(pages["Mortalité"], { filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Pesées"], { filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Stocks & aliments"], { search: true, filters: [flt("category", "Catégorie", o(CAT)), flt("low", "Niveau", [["1", "Sous le seuil"]])] });
Object.assign(pages["Mouvements"], { filters: [fl2("input_id", "Produit", "inputs"), flt("movement_type", "Mouvement", o(MOVE)), fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Activités"], { search: true, filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Dépenses"], { search: true, range: true, filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Recettes"], { search: true, range: true, filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Équipe"], { search: true, client: true, filters: [flt("role", "Rôle", o(ROLE))] }); // /members n'est pas paginé : filtré côté navigateur

// ===== Modification (PUT) : mêmes champs que l'ajout, sauf ce que l'API interdit de changer =====
const field = (page, k) => pages[page].fields.find(x => x.k === k);
["Mortalité:cause", "Activités:description", "Activités:flock_id", "Cycles:planned_end_date"].forEach(x => { const [p, k] = x.split(":"); field(p, k).nullable = true; });
const without = (page, ...ks) => pages[page].fields.filter(x => !ks.includes(x.k));
Object.assign(pages["Lots d’élevage"], { edit: [f("name", "Nom du lot"), f("status", "Statut", "select", { opts: o({ active: "Actif", completed: "Terminé", suspended: "Suspendu" }) })] }); // l'effectif ne se change que par la mortalité
Object.assign(pages["Unités"], { edit: true });
Object.assign(pages["Cycles"], { edit: [...pages["Cycles"].fields, f("status", "Statut", "select", { opts: o({ planned: "Prévu", active: "Actif", completed: "Terminé", cancelled: "Annulé" }) })] });
Object.assign(pages["Production"], { edit: true });
Object.assign(pages["Mortalité"], { edit: without("Mortalité", "flock_id") });
Object.assign(pages["Pesées"], { edit: without("Pesées", "flock_id") });
Object.assign(pages["Relevés quotidiens"], { edit: without("Relevés quotidiens", "flock_id") });
Object.assign(pages["Relevés quotidiens"], { filters: [fl2("flock_id", "Lot", "flocks")] });
Object.assign(pages["Stocks & aliments"], { edit: without("Stocks & aliments", "initial_quantity") }); // le stock change par mouvements, jamais à la main
Object.assign(pages["Activités"], { edit: true });
Object.assign(pages["Dépenses"], { edit: true });
Object.assign(pages["Recettes"], { edit: true });
Object.assign(pages["Équipe"], { edit: [f("role", "Rôle", "select", { opts: o(ROLE) })], editMin: "admin", editPath: x => `/members/${x.id}` });
// « Mouvements » n'a volontairement pas de modification : c'est un registre, on corrige par un ajustement.

export const drawer = ["Accueil", "Analyse intelligente", ...Object.keys(pages)];

/** Historique des analyses ML (lecture seule) : affiché dans « Analyse intelligente ». */
export const LEVEL = { low: "Faible", medium: "Moyen", high: "Élevé" };
export const mlHistory = { path: "/ml/predictions", readOnly: true, fields: [], intro: "",
  head: ["Date", "Lot", "Probabilité", "Niveau", "Modèle", "Résultat constaté"],
  row: x => [dd(x.prediction_date), x.flock?.code ?? "—", `${Math.round(x.risk_probability * 100)} %`, LEVEL[x.risk_level], `v${x.model_version}${x.data_source === "synthetic" ? " · simulé" : ""}`, x.observed_result == null ? "En attente" : x.observed_result ? "Décès constaté" : "Aucun décès"],
  filters: [fl2("flock_id", "Lot", "flocks"), flt("risk_level", "Niveau", o(LEVEL))] };
export const top = ["Accueil", "Lots d’élevage", "Production", "Stocks & aliments"];

/** Valeurs du formulaire → corps JSON (vides ignorés, nombres convertis). */
export function toPayload(fields, values, editing = false) {
  const out = {};
  for (const fl of fields) {
    const v = values[fl.k] ?? (typeof fl.def === "function" ? fl.def() : fl.opts?.[0]?.[0]);
    if (v === undefined || v === "") { if (editing && fl.nullable) out[fl.k] = null; continue; } // en modification, vider un champ facultatif l'efface
    out[fl.k] = fl.t === "number" || fl.t === "lookup" ? Number(v) : v;
  }
  return out;
}
