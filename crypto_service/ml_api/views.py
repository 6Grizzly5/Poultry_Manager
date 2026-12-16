"""Endpoints ML (réservés à Laravel via le jeton de service)."""
import logging

from crypto_service.security import error, internal_endpoint, read_json
from django.http import JsonResponse

from . import serializers as sz
from .ml import predictor, training

log = logging.getLogger("poultry")


def _unavailable(exc: predictor.ModelUnavailable):
    return error(503, "model_unavailable", str(exc), {"reason": exc.code})


@internal_endpoint("POST")
def predict_view(request):
    try:
        features = sz.prediction_payload(read_json(request))
    except sz.ValidationFailed as exc:
        return error(422, "validation_error", "Caractéristiques invalides.", exc.errors)
    try:
        prediction = predictor.predict(features)
    except predictor.ModelUnavailable as exc:
        return _unavailable(exc)
    missing = [k for k, v in features.items() if v is None]
    return JsonResponse({"success": True, "prediction": {k: prediction[k] for k in ("risk_probability", "risk_level", "horizon_days")},
                         "model": prediction["model"], "missing_features": missing})


@internal_endpoint("GET")
def status_view(request):
    return JsonResponse({"success": True, "model": predictor.status()})


@internal_endpoint("GET")
def metrics_view(request):
    meta = predictor.read_metadata()
    st = predictor.status()
    if not meta:
        return error(503, "model_unavailable", st["message"], {"reason": st["reason"]})
    keep = ("name", "version", "trained_at", "algorithm", "data", "split", "risk_thresholds", "metrics", "selected_on", "feature_importance", "sklearn_version")
    return JsonResponse({"success": True, "metrics": {k: meta.get(k) for k in keep}})


@internal_endpoint("POST")
def train_view(request):
    try:
        params = sz.train_payload(read_json(request))
        result = training.run_training(**params)
    except sz.ValidationFailed as exc:
        return error(422, "validation_error", "Paramètres invalides.", exc.errors)
    except training.AlreadyRunning as exc:
        return error(409, "training_in_progress", str(exc))
    log.info("Modèle entraîné : %s v%s", result["metadata"]["name"], result["metadata"]["version"])
    return JsonResponse({"success": True, "model": {"name": result["metadata"]["name"], "version": result["metadata"]["version"]},
                         "test_metrics": result["test"]}, status=201)
