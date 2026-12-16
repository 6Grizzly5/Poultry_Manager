"""Outils communs aux deux applications : authentification inter-services et réponses JSON homogènes."""
import json
import logging
import secrets
from functools import wraps

from django.conf import settings
from django.http import JsonResponse
from django.views.decorators.csrf import csrf_exempt

log = logging.getLogger("poultry")


def error(status: int, code: str, message: str, details=None) -> JsonResponse:
    body = {"success": False, "error": {"code": code, "message": message}}
    if details:
        body["error"]["details"] = details
    return JsonResponse(body, status=status)


class BadRequest(Exception):
    """Corps de requête illisible ou invalide."""


def read_json(request) -> dict:
    try:
        data = json.loads(request.body or b"{}")
    except (ValueError, UnicodeDecodeError) as exc:
        raise BadRequest("Corps JSON invalide.") from exc
    if not isinstance(data, dict):
        raise BadRequest("Le corps doit être un objet JSON.")
    return data


def internal_endpoint(*methods: str):
    """Endpoint réservé à Laravel : méthode HTTP vérifiée, jeton de service obligatoire, jamais de CSRF (API machine à machine)."""
    allowed = {m.upper() for m in methods}

    def decorator(view):
        @csrf_exempt
        @wraps(view)
        def wrapper(request, *args, **kwargs):
            if request.method not in allowed:
                return error(405, "method_not_allowed", "Méthode non autorisée.")
            expected = settings.SERVICE_TOKEN
            if not expected:  # un service sans jeton configuré refuse tout plutôt que de s'ouvrir
                return error(503, "service_not_configured", "Jeton de service non configuré.")
            supplied = request.headers.get("X-Service-Token", "")
            if not secrets.compare_digest(supplied.encode(), expected.encode()):
                log.warning("Appel refusé : jeton de service invalide (%s %s)", request.method, request.path)
                return error(401, "unauthorized", "Jeton de service invalide ou absent.")
            try:
                return view(request, *args, **kwargs)
            except BadRequest as exc:
                return error(400, "bad_request", str(exc))
        return wrapper
    return decorator
