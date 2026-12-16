from pathlib import Path

from django.conf import settings
from django.core.management.base import BaseCommand, CommandError


class Command(BaseCommand):
    help = "Copie le jeton de service (et l'URL si absente) dans le .env de Laravel : les deux côtés restent d'accord sans copier-coller."

    def add_arguments(self, parser):
        parser.add_argument("laravel_env", help="Chemin du .env de Laravel (ex. ..\\backend-app\\.env)")

    def handle(self, *args, **opts):
        path = Path(opts["laravel_env"]).resolve()
        if not settings.SERVICE_TOKEN:
            raise CommandError("CRYPTO_SERVICE_TOKEN est vide dans crypto_service/.env (lancez : python manage.py init_env).")
        if not path.exists():
            raise CommandError(f"Fichier introuvable : {path}")
        lines = path.read_text(encoding="utf-8").splitlines()
        wanted = {"CRYPTO_SERVICE_URL": "http://127.0.0.1:8001", "CRYPTO_SERVICE_TOKEN": settings.SERVICE_TOKEN}
        seen, changed = set(), False
        for i, line in enumerate(lines):
            key = line.split("=", 1)[0].strip()
            if key in wanted and not line.lstrip().startswith("#"):
                seen.add(key)
                new = line if key == "CRYPTO_SERVICE_URL" else f"{key}={wanted[key]}"   # l'URL déjà réglée par l'utilisateur est conservée
                if new != line:
                    lines[i], changed = new, True
        for key, value in wanted.items():
            if key not in seen:
                lines.append(f"{key}={value}")
                changed = True
        if changed:
            path.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.stdout.write("Laravel .env mis à jour." if changed else "Laravel .env déjà à jour.")
