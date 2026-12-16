"""Contrat des données du modèle de mortalité : variables, unités, horizon, cible. Une seule source de vérité (dataset, API, Laravel)."""

HORIZON_DAYS = 7
TARGET = "mortality_next_7d"
MODEL_NAME = "mortality"

# nom: (obligatoire, minimum, maximum, unité / description)
FEATURE_SPEC = {
    "age_days": (True, 0, 400, "jours depuis l'arrivée du lot"),
    "initial_count": (True, 1, 1_000_000, "effectif à l'arrivée"),
    "current_count": (True, 0, 1_000_000, "effectif vivant (≤ effectif initial)"),
    "mortality_last_3d": (True, 0, 1_000_000, "décès sur les 3 derniers jours (jour courant inclus)"),
    "mortality_last_7d": (True, 0, 1_000_000, "décès sur les 7 derniers jours (≥ ceux des 3 derniers jours)"),
    "avg_weight": (False, 0.0, 10.0, "kg, dernier poids moyen pesé (manquant si aucune pesée)"),
    "feed_consumption": (False, 0.0, 1_000.0, "g d'aliment / oiseau / jour (moyenne récente)"),
    "water_consumption": (False, 0.0, 5_000.0, "mL d'eau / oiseau / jour (moyenne récente)"),
    "recent_health_activity": (False, 0, 1, "1 si vaccination ou soin dans les 7 derniers jours, sinon 0"),
}
FEATURES = list(FEATURE_SPEC)
REQUIRED = [k for k, v in FEATURE_SPEC.items() if v[0]]
OPTIONAL = [k for k in FEATURES if k not in REQUIRED]
