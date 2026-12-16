"""Validation des requêtes Crypto. Chaque fonction retourne la donnée propre ou lève ValidationFailed."""
from django.conf import settings


class ValidationFailed(Exception):
    def __init__(self, message: str, field: str):
        super().__init__(message)
        self.field = field


def _text(data: dict, field: str, *, label: str) -> str:
    value = data.get(field)
    if not isinstance(value, str):
        raise ValidationFailed(f"« {field} » est obligatoire et doit être une chaîne de caractères.", field)
    if not value.strip():
        raise ValidationFailed(f"« {field} » ne peut pas être vide : il n'y a rien à {label}.", field)
    if len(value) > settings.CRYPTO_MAX_VALUE_LENGTH:
        raise ValidationFailed(f"« {field} » dépasse {settings.CRYPTO_MAX_VALUE_LENGTH} caractères.", field)
    return value


def encrypt_payload(data: dict) -> str:
    return _text(data, "value", label="chiffrer")


def decrypt_payload(data: dict) -> str:
    return _text(data, "encrypted_value", label="déchiffrer")


def decrypt_batch_payload(data: dict) -> list:
    items = data.get("items")
    if not isinstance(items, list) or not items:
        raise ValidationFailed("« items » doit être une liste non vide.", "items")
    if len(items) > settings.CRYPTO_MAX_BATCH:
        raise ValidationFailed(f"« items » est limité à {settings.CRYPTO_MAX_BATCH} éléments par appel.", "items")
    if not all(isinstance(i, str) for i in items):
        raise ValidationFailed("« items » ne doit contenir que des chaînes.", "items")
    return items
