"""Sauvegarde, chargement (avec cache) et utilisation du modèle. L'entraînement n'a JAMAIS lieu pendant une prédiction."""
import json
import logging
import threading
from datetime import datetime, timezone
from pathlib import Path

import joblib
import sklearn
from django.conf import settings

from . import evaluator
from .preprocessing import frame_from_features
from .schema import HORIZON_DAYS, MODEL_NAME

log = logging.getLogger("poultry")
_cache = {"mtime": None, "bundle": None}
_lock = threading.Lock()


class ModelUnavailable(Exception):
    """Modèle absent ou inutilisable ; `code` distingue « jamais entraîné » de « version de scikit-learn différente »."""
    def __init__(self, code: str, message: str):
        super().__init__(message)
        self.code = code


def _dir() -> Path:
    path = Path(settings.ML_ARTIFACT_DIR)
    path.mkdir(parents=True, exist_ok=True)
    return path


def model_path() -> Path: return _dir() / "mortality_model.joblib"
def metadata_path() -> Path: return _dir() / "mortality_metadata.json"
def dataset_path() -> Path: return _dir() / "synthetic_mortality_dataset.csv"


def next_version() -> str:
    """1.0.0 au premier entraînement, puis 1.1.0, 1.2.0… (chaque réentraînement est une nouvelle version)."""
    try:
        major, minor, _ = json.loads(metadata_path().read_text(encoding="utf-8"))["version"].split(".")
        return f"{major}.{int(minor) + 1}.0"
    except (OSError, ValueError, KeyError):
        return "1.0.0"


def save(pipeline, metadata: dict) -> dict:
    metadata = {**metadata, "version": next_version(), "trained_at": datetime.now(timezone.utc).isoformat(timespec="seconds"),
                "sklearn_version": sklearn.__version__, "horizon_days": HORIZON_DAYS}
    joblib.dump({"pipeline": pipeline, "metadata": metadata}, model_path())
    metadata_path().write_text(json.dumps(metadata, indent=2, ensure_ascii=False), encoding="utf-8")
    with _lock:
        _cache.update(mtime=None, bundle=None)
    return metadata


def read_metadata() -> dict | None:
    try:
        return json.loads(metadata_path().read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return None


def status() -> dict:
    meta = read_metadata()
    if not meta or not model_path().exists():
        return {"trained": False, "available": False, "reason": "not_trained",
                "message": "Aucun modèle entraîné. Lancez : python manage.py train_mortality_model"}
    compatible = meta.get("sklearn_version") == sklearn.__version__
    return {"trained": True, "available": compatible, "reason": None if compatible else "sklearn_mismatch",
            "name": meta["name"], "version": meta["version"], "trained_at": meta["trained_at"], "data_source": meta["data"]["source"],
            "horizon_days": meta["horizon_days"], "risk_thresholds": meta["risk_thresholds"],
            "message": None if compatible else f"Modèle entraîné avec scikit-learn {meta.get('sklearn_version')} (installé : {sklearn.__version__}). Réentraînez-le."}


def _bundle() -> dict:
    st = status()
    if not st["trained"]:
        raise ModelUnavailable("not_trained", st["message"])
    if not st["available"]:
        raise ModelUnavailable("sklearn_mismatch", st["message"])
    mtime = model_path().stat().st_mtime
    with _lock:
        if _cache["bundle"] is None or _cache["mtime"] != mtime:
            _cache.update(bundle=joblib.load(model_path()), mtime=mtime)  # fichier écrit par notre propre commande d'entraînement
        return _cache["bundle"]


def predict(features: dict) -> dict:
    bundle = _bundle()
    meta = bundle["metadata"]
    probability = float(bundle["pipeline"].predict_proba(frame_from_features(features))[0, 1])
    return {
        "risk_probability": round(probability, 4),
        "risk_level": evaluator.risk_level(probability, meta["risk_thresholds"]),
        "horizon_days": meta["horizon_days"],
        "model": {"name": meta["name"], "version": meta["version"], "data_source": meta["data"]["source"]},
    }
