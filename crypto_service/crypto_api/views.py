"""Endpoints Crypto. Règles : jamais de clé dans une réponse, jamais de donnée en clair dans les logs."""
import logging

from crypto_service.security import error, internal_endpoint, read_json
from django.http import JsonResponse

from . import serializers as sz
from .services import encryption_service as enc

log = logging.getLogger("poultry")


def _fail(exc: Exception):
    if isinstance(exc, sz.ValidationFailed):
        return error(422, "validation_error", str(exc), {"field": exc.field})
    if isinstance(exc, enc.KeyNotConfigured):
        log.error("Clé Fernet non configurée ou invalide")
        return error(503, "key_not_configured", "Le service de chiffrement n'est pas configuré.")
    if isinstance(exc, enc.InvalidCiphertext):
        return error(400, "invalid_ciphertext", str(exc))
    raise exc


@internal_endpoint("POST")
def encrypt_view(request):
    try:
        value = sz.encrypt_payload(read_json(request))
        token = enc.encrypt(value)
    except (sz.ValidationFailed, enc.EncryptionError) as exc:
        return _fail(exc)
    log.info("encrypt ok (%d caractères)", len(value))  # longueur seulement, jamais le contenu
    return JsonResponse({"success": True, "encrypted_value": token})


@internal_endpoint("POST")
def decrypt_view(request):
    try:
        token = sz.decrypt_payload(read_json(request))
        value = enc.decrypt(token)
    except (sz.ValidationFailed, enc.EncryptionError) as exc:
        return _fail(exc)
    return JsonResponse({"success": True, "decrypted_value": value})


@internal_endpoint("POST")
def decrypt_batch_view(request):
    """Déchiffre une page de résultats en un seul appel. Un élément illisible devient null (il ne fait pas échouer les autres)."""
    try:
        items = sz.decrypt_batch_payload(read_json(request))
        enc._fernet()  # échoue tout de suite si la clé est absente
    except (sz.ValidationFailed, enc.EncryptionError) as exc:
        return _fail(exc)
    values, failed = [], []
    for i, token in enumerate(items):
        try:
            values.append(enc.decrypt(token))
        except enc.InvalidCiphertext:
            values.append(None)
            failed.append(i)
    return JsonResponse({"success": True, "decrypted_values": values, "failed_indexes": failed})
