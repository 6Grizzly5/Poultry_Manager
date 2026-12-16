"""Réglages du microservice PoultryManager (crypto_api + ml_api). Aucun secret dans le code : tout vient de l'environnement ou de .env."""
import os
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent


def _load_dotenv(path: Path) -> None:
    """Charge .env sans dépendance externe (les variables déjà définies dans l'environnement gardent la priorité)."""
    if not path.exists():
        return
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            key, value = line.split("=", 1)
            os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))


_load_dotenv(BASE_DIR / ".env")

SECRET_KEY = os.getenv("DJANGO_SECRET_KEY", "dev-only-change-this-secret-key")
DEBUG = os.getenv("DJANGO_DEBUG", "false").lower() == "true"
ALLOWED_HOSTS = [h.strip() for h in os.getenv("DJANGO_ALLOWED_HOSTS", "127.0.0.1,localhost").split(",") if h.strip()]

INSTALLED_APPS = ["django.contrib.contenttypes", "crypto_api", "ml_api"]
MIDDLEWARE = ["django.middleware.security.SecurityMiddleware", "django.middleware.common.CommonMiddleware"]
ROOT_URLCONF = "crypto_service.urls"
TEMPLATES = []
WSGI_APPLICATION = "crypto_service.wsgi.application"
DATABASES = {"default": {"ENGINE": "django.db.backends.sqlite3", "NAME": BASE_DIR / "db.sqlite3"}}  # inutilisée : le service ne stocke aucune donnée métier
DEFAULT_AUTO_FIELD = "django.db.models.BigAutoField"

# --- Sécurité inter-services : Laravel est le seul appelant autorisé (en-tête X-Service-Token) ---
SERVICE_TOKEN = os.getenv("INTERNAL_SERVICE_TOKEN") or os.getenv("CRYPTO_SERVICE_TOKEN", "")

# --- Cryptographie : clé active + anciennes clés (rotation : on chiffre avec la nouvelle, on sait encore lire les anciennes) ---
FERNET_KEY = os.getenv("FERNET_KEY", "")
FERNET_OLD_KEYS = [k.strip() for k in os.getenv("FERNET_OLD_KEYS", "").split(",") if k.strip()]
CRYPTO_MAX_VALUE_LENGTH = 10_000
CRYPTO_MAX_BATCH = 200

# --- Machine Learning : dossier des artefacts (modèle .joblib, métadonnées .json, dataset .csv) ---
ML_ARTIFACT_DIR = Path(os.getenv("ML_ARTIFACT_DIR", BASE_DIR / "ml_api" / "models"))

LOGGING = {
    "version": 1, "disable_existing_loggers": False,
    "handlers": {"console": {"class": "logging.StreamHandler"}},
    "loggers": {"poultry": {"handlers": ["console"], "level": "INFO"}},
}
