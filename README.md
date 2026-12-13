# PoultryManager — Aviculture d'Ivato

Starter full-stack pour une petite exploitation avicole mixte (poulets de chair + poules pondeuses).

## Architecture
- `frontend/` : React + Vite, interface responsive.
- `backend/` : API REST Laravel 12 + MySQL + Sanctum.
- `crypto_service/` : microservice Django REST pour chiffrement/déchiffrement de données sensibles.
- `docs/` : MCD et MLD de départ.

## Prérequis
- PHP >= 8.2, Composer, MySQL 8+
- Node.js >= 20 et npm
- Python >= 3.10 et pip

## 1. Backend Laravel
Le dossier `backend/` contient les fichiers applicatifs et migrations à intégrer dans un squelette Laravel 12. Depuis le dossier parent du projet, crée d'abord le squelette :

```bash
composer create-project laravel/laravel:^12.0 backend-base
```

Copie ensuite le contenu de `PoultryManager/backend/` dans `backend-base/` (en fusionnant `app/`, `routes/`, `database/` et en remplaçant `composer.json` seulement si nécessaire). Renomme `backend-base` en `backend`, puis depuis `backend/` :

```bash
composer require laravel/sanctum
cp .env.example .env
php artisan key:generate
php artisan install:api
```

Configurer dans `.env` la connexion MySQL (`DB_DATABASE=poultry_manager`, utilisateur et mot de passe), puis :

```bash
php artisan migrate --seed
php artisan serve
```

API : `http://127.0.0.1:8000/api`

> Le dashboard et les lots nécessitent un jeton Sanctum. La route `POST /api/login` renvoie un token ; envoie-le ensuite dans `Authorization: Bearer <token>`. Pour sélectionner une exploitation autorisée, envoie aussi `X-Exploitation-Id`.

## 2. Frontend React
Depuis `frontend/` :

```bash
npm install
npm run dev
```

Le frontend utilise `VITE_API_URL` (par défaut `http://127.0.0.1:8000/api`). Copie `.env.example` vers `.env` si nécessaire.

## 3. Service cryptographique Django
Depuis `crypto_service/` :

```bash
python -m venv .venv
# Windows : .venv\Scripts\activate
# Linux/macOS : source .venv/bin/activate
pip install -r requirements.txt
python manage.py migrate
```

Définir `CRYPTO_SERVICE_TOKEN` et `FERNET_KEY` dans l'environnement. Générer une clé Fernet :

```bash
python -c "from cryptography.fernet import Fernet; print(Fernet.generate_key().decode())"
```

Puis lancer :

```bash
python manage.py runserver 127.0.0.1:8001
```

Laravel pourra appeler Django côté serveur. Ne jamais exposer le token ni la clé dans React.

## 4. Première connexion / données
Le frontend contient des données de démonstration pour rendre la maquette visible immédiatement. Les endpoints Laravel sont préparés pour brancher les données réelles. Le seeder crée un compte de démonstration `admin@aviculture-ivato.test` avec le mot de passe `ChangeMe123!` : change-le immédiatement. L'API métier est protégée par Sanctum ; il reste à développer le flux de connexion/token et à renforcer les Policies et scopes multi-exploitations avant utilisation réelle.

## Sécurité à terminer avant soutenance
- Activer Sanctum et protéger toutes les routes métier.
- Appliquer Policies et filtrage `exploitation_id` sur chaque requête.
- Ne jamais accepter `exploitation_id` librement depuis le client sans vérifier l'appartenance de l'utilisateur.
- Ajouter transactions SQL et verrouillage `lockForUpdate()` lors des sorties de stock.
- Garder `FERNET_KEY`, `CRYPTO_SERVICE_TOKEN` et `APP_KEY` uniquement dans les variables d'environnement.
- Ajouter tests Feature (isolation multi-exploitations, stock non négatif, permissions, API).

## Couleurs
- Vert forêt : `#1F3D2B`
- Beige sable : `#E8DCC4`

## Commandes Windows PowerShell (résumé)

```powershell
# Frontend
cd frontend
npm install
npm run dev

# Backend (dans un autre terminal, après intégration au squelette Laravel)
cd backend
php artisan migrate --seed
php artisan serve

# Django (dans un troisième terminal)
cd crypto_service
py -m venv .venv
.venv\Scripts\Activate.ps1
pip install -r requirements.txt
py manage.py runserver 127.0.0.1:8001
```

## État réel de ce starter
La maquette React et le tableau de bord de démonstration sont présents. Laravel possède le schéma initial, le seeder, l'authentification par token, un endpoint dashboard et le CRUD de base des lots. Django expose les endpoints de chiffrement/déchiffrement. Ce n'est pas encore la version finale du devoir : il reste les écrans métier, les opérations de stock transactionnelles, les pesées/mortalités/collectes, les alertes calculées, les Events/Listeners, Jobs/Queues, Notifications, Cache, API Resources, Policies complètes et les tests automatisés.
