import React, { useState } from "react";
import { Feather } from "lucide-react";
import { api, session } from "./api";

export default function Login({ onDone }) {
  const [mode, setMode] = useState("login");
  const [v, setV] = useState({});
  const [err, setErr] = useState("");
  const [busy, setBusy] = useState(false);
  const set = k => e => setV({ ...v, [k]: e.target.value });
  const submit = async e => {
    e.preventDefault(); setErr(""); setBusy(true);
    try {
      const body = mode === "login" ? { email: v.email, password: v.password }
        : { name: v.name, email: v.email, password: v.password, password_confirmation: v.password, exploitation_name: v.farm, location: v.location, phone: v.phone || undefined };
      const { data } = await api(mode === "login" ? "/auth/login" : "/auth/register", { method: "POST", body });
      session.setToken(data.token, !!v.remember); session.setFarm(data.exploitations[0]?.id);
      onDone();
    } catch (x) { setErr(x.message); } finally { setBusy(false); }
  };
  return <div className="auth">
    <form className="auth-card" onSubmit={submit}>
      <div className="brand"><Feather size={19} /> PoultryManager</div>
      <h1>{mode === "login" ? "Content de vous revoir." : "Créez votre exploitation."}</h1>
      <p>{mode === "login" ? "Connectez-vous pour retrouver vos lots." : "Un compte, une ferme, et vous en êtes l’administrateur."}</p>
      {mode === "register" && <label>Votre nom<input required value={v.name || ""} onChange={set("name")} autoComplete="name" /></label>}
      <label>E-mail<input required type="email" value={v.email || ""} onChange={set("email")} autoComplete="email" /></label>
      <label>Mot de passe<input required type="password" minLength={mode === "register" ? 8 : undefined} value={v.password || ""} onChange={set("password")} autoComplete={mode === "login" ? "current-password" : "new-password"} /></label>
      {mode === "register" && <><label>Nom de l’exploitation<input required value={v.farm || ""} onChange={set("farm")} /></label><label>Lieu<input value={v.location || ""} onChange={set("location")} /></label><label>Téléphone (facultatif, stocké chiffré)<input type="tel" value={v.phone || ""} onChange={set("phone")} autoComplete="tel" /></label></>}
      <label className="check"><input type="checkbox" checked={!!v.remember} onChange={e => setV({ ...v, remember: e.target.checked })} /> Rester connecté sur cet appareil</label>
      {err && <div className="auth-err" role="alert">{err}</div>}
      <button className="btn beige" disabled={busy}>{busy ? "Un instant…" : mode === "login" ? "Se connecter" : "Créer mon compte"}</button>
      <button type="button" className="link-btn" onClick={() => { setMode(mode === "login" ? "register" : "login"); setErr(""); }}>{mode === "login" ? "Pas de compte ? Créer une exploitation" : "J’ai déjà un compte"}</button>
    </form>
  </div>;
}
