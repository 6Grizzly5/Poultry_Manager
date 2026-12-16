"""Logique cryptographique (Fernet = AES-128-CBC + HMAC-SHA256 : chiffrement authentifié). Aucune dépendance aux vues HTTP."""
import logging

from cryptography.fernet import Fernet, InvalidToken, MultiFernet
from django.conf import settings

log = logging.getLogger("poultry")


class EncryptionError(Exception):
    """Base des erreurs du service."""


class KeyNotConfigured(EncryptionError):
    """FERNET_KEY absente ou invalide."""


class InvalidCiphertext(EncryptionError):
    """Valeur altérée, tronquée, ou chiffrée avec une autre clé."""


def _fernet() -> MultiFernet:
    """Clé active en premier (sert à chiffrer), anciennes clés ensuite (servent seulement à déchiffrer)."""
    keys = [k for k in [settings.FERNET_KEY, *settings.FERNET_OLD_KEYS] if k]
    if not settings.FERNET_KEY:
        raise KeyNotConfigured("FERNET_KEY n'est pas configurée.")
    try:
        return MultiFernet([Fernet(k.encode()) for k in keys])
    except (ValueError, TypeError) as exc:
        raise KeyNotConfigured("FERNET_KEY invalide (attendu : clé Fernet base64 de 32 octets).") from exc


def encrypt(value: str) -> str:
    return _fernet().encrypt(value.encode("utf-8")).decode("ascii")


def decrypt(token: str) -> str:
    try:
        return _fernet().decrypt(token.encode("ascii")).decode("utf-8")
    except (InvalidToken, UnicodeError) as exc:  # le message ne contient jamais la donnée
        raise InvalidCiphertext("Donnée chiffrée invalide, altérée ou chiffrée avec une autre clé.") from exc


def rotate(token: str) -> str:
    """Rechiffre un jeton avec la clé active (étape de la rotation de clé)."""
    try:
        return _fernet().rotate(token.encode("ascii")).decode("ascii")
    except (InvalidToken, UnicodeError) as exc:
        raise InvalidCiphertext("Donnée chiffrée invalide, altérée ou chiffrée avec une autre clé.") from exc
