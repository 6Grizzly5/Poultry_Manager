import secrets

from cryptography.fernet import Fernet
from django.conf import settings
from django.core.management.base import BaseCommand


class Command(BaseCommand):
    help = "Crée .env avec une clé Fernet et un jeton de service neufs (ne remplace jamais un .env existant)."

    def handle(self, *args, **opts):
        path = settings.BASE_DIR / ".env"
        if path.exists():
            self.stdout.write(self.style.WARNING(f"{path} existe déjà : rien n'a été modifié (une clé écrasée = données illisibles)."))
            return
        token, key = secrets.token_urlsafe(48), Fernet.generate_key().decode()
        example = (settings.BASE_DIR / ".env.example").read_text(encoding="utf-8")
        values = {"DJANGO_SECRET_KEY": secrets.token_urlsafe(50), "CRYPTO_SERVICE_TOKEN": token, "FERNET_KEY": key}
        lines = [f"{l.split('=')[0]}={values[l.split('=')[0]]}" if l.split("=")[0] in values else l for l in example.splitlines()]
        path.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.stdout.write(self.style.SUCCESS(f".env créé : {path}"))
        self.stdout.write("\nÀ copier dans backend-app/.env (même jeton des deux côtés) :\n")
        self.stdout.write(f"CRYPTO_SERVICE_URL=http://127.0.0.1:8001\nCRYPTO_SERVICE_TOKEN={token}\n")
        self.stdout.write(self.style.WARNING("\nSAUVEGARDEZ FERNET_KEY (gestionnaire de mots de passe) : sans elle, les données chiffrées sont perdues."))
