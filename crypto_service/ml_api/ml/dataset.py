"""
Jeu de données SYNTHÉTIQUE (aucune donnée réelle n'existe encore). Ne jamais le présenter comme réel.

Principe : on SIMULE des lots de poulets de chair jour par jour, puis on observe chaque lot chaque jour.
  • Chaque ligne = (un lot, un jour d'observation). Les variables ne contiennent QUE le passé de ce jour-là.
  • La cible `mortality_next_7d` = au moins un décès dans les 7 jours SUIVANTS (jamais utilisée comme variable).

Règles de génération (hypothèses, donc limites du modèle) :
  1. Effectif initial 30–500 (log-uniforme, petits élevages). Mortalité de base ≈ 0,04 % par oiseau et par jour,
     plus forte la 1re semaine (×1,8) et en fin de cycle (×1,3 après J28).
  2. Épisodes sanitaires (35 % des lots) : la mortalité est multipliée (×4 à ×15) pendant 6 à 14 jours.
  3. Signaux précurseurs : pendant et ~2 jours avant un épisode, la consommation d'aliment et d'eau baisse
     (15–35 %) et la croissance ralentit. Un soin/vaccin est souvent déclenché 2–4 jours après le début.
  4. Bruit non observable : canicules ponctuelles (×2,5) → une partie du risque est imprévisible, comme en réalité.
  5. Pesées hebdomadaires (la dernière pesée est reportée), mesures d'aliment/eau manquantes dans ~10 % des cas.
  6. Vaccinations de routine (J7, J14) sans lien avec le risque.
"""
import math
from datetime import date, timedelta

import numpy as np
import pandas as pd

from .schema import FEATURES, HORIZON_DAYS, TARGET

OBSERVED_DAYS = range(3, 43)          # jours observés (J3..J42)
SIM_DAYS = 42 + HORIZON_DAYS          # on simule 7 jours de plus pour pouvoir construire la cible
AGE_PTS = [0, 7, 14, 21, 28, 35, 42, 49]
FEED_G = [15, 30, 60, 95, 125, 155, 170, 175]        # g / oiseau / jour
WEIGHT_KG = [0.04, 0.18, 0.45, 0.9, 1.5, 2.1, 2.6, 3.0]
META_COLUMNS = ["lot_id", "start_date", "day"]


def _simulate_lot(rng: np.random.Generator, lot_id: int, start: date) -> list[dict]:
    initial = int(math.exp(rng.uniform(math.log(30), math.log(500))))
    base = rng.lognormal(math.log(0.0004), 0.45)
    outbreak = rng.random() < 0.35
    onset, length, peak = int(rng.integers(8, 36)), int(rng.integers(6, 15)), rng.uniform(4, 15)
    treat_start = onset + int(rng.integers(2, 5))
    treated = rng.random() < 0.8

    def profile(d: int) -> float:  # 0..1 : intensité de l'épisode (rampe montante puis descendante)
        if not outbreak or d < onset or d > onset + length:
            return 0.0
        half = length / 2
        return 1 - abs(d - onset - half) / half if half else 1.0

    def precursor(d: int) -> float:  # signaux visibles ~2 jours avant la hausse de mortalité
        return max(profile(d), profile(d + 1) * 0.8, profile(d + 2) * 0.5)

    alive, deaths, rows = initial, [], []
    feed_day, water_day, health_day, last_weight = {}, {}, {}, None
    for d in range(1, SIM_DAYS + 1):
        age_f = 1.8 if d <= 7 else (1.3 if d > 28 else 1.0)
        heat = 2.5 if rng.random() < 0.05 else 1.0
        hazard = base * age_f * heat * (1 + (peak - 1) * profile(d))
        dead = int(min(alive, rng.poisson(alive * hazard)))
        alive -= dead
        deaths.append(dead)
        drop = 1 - rng.uniform(0.15, 0.35) * precursor(d)
        feed_day[d] = float(np.interp(d, AGE_PTS, FEED_G)) * drop * rng.normal(1, 0.04)
        water_day[d] = feed_day[d] * 1.8 * rng.normal(1, 0.06)
        routine = d in (7, 8, 9, 14, 15, 16)
        health_day[d] = 1 if routine or (outbreak and treated and treat_start <= d <= treat_start + 4) else 0
        if d % 7 == 0:  # pesée hebdomadaire
            last_weight = float(np.interp(d, AGE_PTS, WEIGHT_KG)) * (1 - 0.25 * profile(d)) * rng.normal(1, 0.05)
        if d in OBSERVED_DAYS:
            window = range(max(1, d - 2), d + 1)
            rows.append({
                "lot_id": lot_id, "start_date": start, "day": d,
                "age_days": d, "initial_count": initial, "current_count": alive,
                "mortality_last_3d": sum(deaths[i - 1] for i in window),
                "mortality_last_7d": sum(deaths[i - 1] for i in range(max(1, d - 6), d + 1)),
                "avg_weight": round(last_weight, 3) if last_weight is not None else np.nan,
                "feed_consumption": round(float(np.mean([feed_day[i] for i in range(max(1, d - 2), d + 1)])), 1) if rng.random() > 0.10 else np.nan,
                "water_consumption": round(float(np.mean([water_day[i] for i in range(max(1, d - 2), d + 1)])), 1) if rng.random() > 0.10 else np.nan,
                "recent_health_activity": int(any(health_day[i] for i in range(max(1, d - 6), d + 1))),
            })
    for row in rows:  # cible : décès dans les 7 jours qui SUIVENT l'observation
        d = row["day"]
        row[TARGET] = int(sum(deaths[d:d + HORIZON_DAYS]) > 0)
    return rows


def generate_synthetic_dataset(n_lots: int = 600, seed: int = 42) -> pd.DataFrame:
    rng = np.random.default_rng(seed)
    first = date(2024, 1, 1)
    rows = []
    for lot_id in range(1, n_lots + 1):
        rows += _simulate_lot(rng, lot_id, first + timedelta(days=3 * (lot_id - 1)))  # lots numérotés dans l'ordre chronologique
    df = pd.DataFrame(rows)
    return df[META_COLUMNS + FEATURES + [TARGET]]


def describe(df: pd.DataFrame) -> dict:
    return {
        "source": "synthetic", "rows": int(len(df)), "lots": int(df["lot_id"].nunique()),
        "positive_rate": round(float(df[TARGET].mean()), 4),
        "missing_rate": {c: round(float(df[c].isna().mean()), 4) for c in FEATURES if df[c].isna().any()},
        "note": "Données simulées : les métriques mesurent la capacité à retrouver les règles de la simulation, pas la performance en élevage réel.",
    }
