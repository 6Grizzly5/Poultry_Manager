"""Validation des requêtes ML (Python pur, sans dépendance supplémentaire)."""
import math

from .ml.schema import FEATURE_SPEC


class ValidationFailed(Exception):
    def __init__(self, errors: dict):
        super().__init__("Données invalides.")
        self.errors = errors


def _number(value, integer: bool):
    if isinstance(value, bool) or not isinstance(value, (int, float)):
        raise ValueError("doit être un nombre")
    if isinstance(value, float) and not math.isfinite(value):
        raise ValueError("doit être un nombre fini")
    if integer and float(value) != int(value):
        raise ValueError("doit être un entier")
    return int(value) if integer else float(value)


def prediction_payload(data: dict) -> dict:
    """Retourne les variables nettoyées (None = non mesurée). Lève ValidationFailed avec TOUTES les erreurs d'un coup."""
    errors, clean = {}, {}
    for name, (required, lo, hi, _unit) in FEATURE_SPEC.items():
        value = data.get(name)
        if value is None:
            if required:
                errors[name] = "obligatoire"
            clean[name] = None
            continue
        try:
            number = _number(value, integer=name in {"age_days", "initial_count", "current_count", "mortality_last_3d", "mortality_last_7d", "recent_health_activity"})
        except ValueError as exc:
            errors[name] = str(exc)
            continue
        if not lo <= number <= hi:
            errors[name] = f"doit être compris entre {lo} et {hi}"
            continue
        clean[name] = number
    if not errors:  # cohérence entre variables
        if clean["current_count"] > clean["initial_count"]:
            errors["current_count"] = "ne peut pas dépasser l'effectif initial"
        if clean["mortality_last_3d"] > clean["mortality_last_7d"]:
            errors["mortality_last_3d"] = "ne peut pas dépasser les décès des 7 derniers jours"
        if clean["mortality_last_7d"] > clean["initial_count"]:
            errors["mortality_last_7d"] = "ne peut pas dépasser l'effectif initial"
    if errors:
        raise ValidationFailed(errors)
    return clean


def train_payload(data: dict) -> dict:
    errors, out = {}, {"n_lots": 600, "seed": 42}
    for key, lo, hi in (("n_lots", 50, 3000), ("seed", 0, 2**31 - 1)):
        if key in data:
            try:
                out[key] = _number(data[key], integer=True)
                if not lo <= out[key] <= hi:
                    raise ValueError(f"doit être compris entre {lo} et {hi}")
            except ValueError as exc:
                errors[key] = str(exc)
    if errors:
        raise ValidationFailed(errors)
    return out
