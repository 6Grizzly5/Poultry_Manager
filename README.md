# PoultryManager — Aviculture d'Ivato

Application web de gestion d'une exploitation avicole (poulets de chair et poules pondeuses) : lots, mortalité, pesées, production d'œufs, stocks, activités techniques, finances et équipe, sur plusieurs exploitations.

Trois applications séparées, chacune avec une seule responsabilité :

| Application | Technologie | Rôle |
|---|---|---|
| `frontend/` | React 18 + Vite | Interface utilisateur (aucune règle métier) |
| `backend-app/` | Laravel 12 (PHP 8.4) + MySQL | Logique métier, sécurité, API REST |
| `crypto_service/` | Django 5 (Python) | Chiffrement des données sensibles (Fernet) et module d'analyse (machine learning) |

```
  Navigateur ──► React (5173) ──► Laravel (8000) ──► MySQL (3306)
                                      │
                                      └──► Django (8001)   chiffrement · analyse ML
```

**Règle d'or** : React ne parle qu'à Laravel. Laravel est le seul à appeler Django (jeton interne). Django ne stocke aucune donnée métier.

---

## Sommaire
1. [Fonctionnalités](#fonctionnalités)
2. [Prérequis](#prérequis)
3. [Démarrage rapide (Windows, un clic)](#démarrage-rapide-windows-un-clic)
4. [Démarrage manuel](#démarrage-manuel)
5. [Configuration](#configuration)
6. [Comptes de démonstration et rôles](#comptes-de-démonstration-et-rôles)
7. [Ouvrir l'application sur un téléphone](#ouvrir-lapplication-sur-un-téléphone)
8. [API](#api)
9. [Sécurité](#sécurité)
10. [Cryptographie](#cryptographie)
11. [Analyse intelligente (machine learning)](#analyse-intelligente-machine-learning)
12. [Modèle de données](#modèle-de-données)
13. [Tests](#tests)
14. [Dépannage](#dépannage)
15. [Structure du dépôt](#structure-du-dépôt)
16. [Identité visuelle](#identité-visuelle)
17. [Documentation complémentaire](#documentation-complémentaire)

---

## Fonctionnalités

- **Compte et équipe** : inscription (qui crée aussi l'exploitation), connexion, trois rôles (agent, responsable, administrateur), plusieurs exploitations par compte.
- **Élevage** : unités (poulaillers, magasins), cycles de production, lots.
- **Suivi sanitaire** : mortalité (qui met à jour l'effectif du lot), pesées (poids moyen calculé), relevés quotidiens d'aliment et d'eau.
- **Production** : œufs, volailles vivantes, viande.
- **Stocks** : produits, seuils minimum, registre des mouvements (entrée, sortie, consommation, ajustement), stock jamais négatif, alertes et notifications de stock bas.
- **Activités techniques** : nettoyage, vaccination, réparations, avec leur coût.
- **Finances** : dépenses et recettes, résultat sur une période.
- **Pilotage** : tableau de bord (mis en cache), rapport mensuel produit en différé, notifications.
- **Recherche, filtres et modification** (CRUD complet) sur chaque page.
- **Protection des données sensibles** : téléphone et descriptions financières chiffrés dans la base.
- **Analyse intelligente** : estimation du risque de mortalité d'un lot sur 7 jours.

## Prérequis

| Outil | Version | Remarque |
|---|---|---|
| PHP | **8.4** | Le dossier `backend-app/vendor/` fourni exige PHP ≥ 8.4.1. Extensions : `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`. |
| Composer | 2.x | Seulement si `vendor/` est absent. |
| MySQL | 8 (ou MariaDB récent) | Moteur **InnoDB** (forcé par la configuration). |
| Node.js | 20 ou plus | Avec npm. |
| Python | 3.10 ou plus | Avec `venv` et `pip`. |

Le tout fonctionne en local avec XAMPP, WAMP ou Laragon pour MySQL.

## Démarrage rapide (Windows, un clic)

1. Démarrez **MySQL** (XAMPP, WAMP ou Laragon).
2. Double-cliquez sur **`LANCER_POULTRYMANAGER.bat`** (à la racine du projet).
3. Le navigateur s'ouvre sur `http://localhost:5173`. Au premier lancement, comptez quelques minutes (installation des dépendances).

Ce que fait le lanceur : vérifie PHP, Node et Python ; crée l'environnement Python et les clés de sécurité ; copie le jeton de service dans le `.env` de Laravel ; applique les migrations ; propose les données de démonstration (une seule fois) ; entraîne le modèle d'analyse s'il n'existe pas ; ouvre quatre fenêtres (Django, Laravel, file d'attente, front) ; chiffre les anciennes valeurs en clair ; ouvre le navigateur et affiche l'adresse pour un téléphone.

Pour tout arrêter : **`ARRETER_POULTRYMANAGER.bat`**.
Réglage : `PHONE_MODE=0` en haut du lanceur limite Laravel à ce PC.
Évitez un chemin de dossier contenant des parenthèses.

## Démarrage manuel

À faire dans quatre terminaux, depuis la racine du projet. Créez d'abord la base : `CREATE DATABASE poultry_manager CHARACTER SET utf8mb4;`

**1. Django** (port 8001)
```powershell
cd crypto_service
python -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
python manage.py init_env                           # crée .env : clé Fernet + jeton de service neufs
python manage.py sync_laravel_env ..\backend-app\.env   # copie le jeton dans le .env de Laravel
python manage.py train_mortality_model              # entraîne le modèle d'analyse (quelques secondes)
python manage.py runserver 127.0.0.1:8001
```

**2. Laravel** (port 8000)
```powershell
cd backend-app
copy .env.example .env          # si .env n'existe pas, puis : php artisan key:generate
composer install                # seulement si vendor/ est absent
php artisan migrate --seed      # tables + données de démonstration (fictives)
php artisan crypto:encrypt-existing   # chiffre les anciennes valeurs en clair (Django doit tourner)
php artisan serve
```

**3. File d'attente Laravel** (notifications et rapports différés)
```powershell
cd backend-app
php artisan queue:work
```

**4. React** (port 5173)
```powershell
cd frontend
npm install
npm run dev
```

## Configuration

Les secrets ne sont **jamais** dans le code ni dans Git : seuls les fichiers `.env.example` sont versionnés.

**`backend-app/.env`**

| Variable | Rôle |
|---|---|
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_HOST`, `DB_PORT` | Connexion MySQL (base `poultry_manager`) |
| `QUEUE_CONNECTION=database` | File d'attente en base (nécessite `queue:work`) |
| `FRONTEND_URL` | Origines React autorisées par CORS (séparées par des virgules) |
| `CRYPTO_SERVICE_URL` | Adresse de Django (`http://127.0.0.1:8001`) |
| `CRYPTO_SERVICE_TOKEN` | Jeton interne, **identique** à celui de Django |
| `APP_ENV=local` | Autorise aussi les réseaux privés (192.168.x.x…) dans CORS, pour tester sur téléphone. **Ne jamais** l'utiliser en production. |

**`crypto_service/.env`** (créé par `python manage.py init_env`)

| Variable | Rôle |
|---|---|
| `FERNET_KEY` | Clé de chiffrement active. **À sauvegarder hors du dépôt : sans elle, les données chiffrées sont perdues.** |
| `FERNET_OLD_KEYS` | Anciennes clés (rotation) |
| `CRYPTO_SERVICE_TOKEN` | Jeton partagé avec Laravel (`INTERNAL_SERVICE_TOKEN` est accepté comme synonyme) |
| `DJANGO_SECRET_KEY`, `DJANGO_ALLOWED_HOSTS` | Réglages Django |

**`frontend/.env`** (facultatif) : `VITE_API_URL=http://127.0.0.1:8000/api`. Si la page est ouverte depuis une autre adresse que `localhost` (un téléphone, par exemple), `127.0.0.1` est automatiquement remplacé par l'adresse utilisée pour ouvrir la page. La session est gardée par onglet ; la case « Rester connecté sur cet appareil » la conserve après fermeture.

## Comptes de démonstration et rôles

Données **fictives**, créées par `php artisan db:seed`. Mot de passe de tous les comptes : `ChangeMe123!` (à changer avant tout usage réel).

| Compte | Rôle | Exploitation |
|---|---|---|
| `admin@aviculture-ivato.test` | Administrateur | Aviculture d'Ivato |
| `manager@aviculture-ivato.test` | Responsable | Aviculture d'Ivato |
| `agent@aviculture-ivato.test` | Agent | Aviculture d'Ivato |
| `autre@ferme-tamatave.test` | Administrateur | Ferme de Tamatave (sert à tester l'isolation) |

| Action | Agent | Responsable | Admin |
|---|:--:|:--:|:--:|
| Consulter toutes les données | ✔ | ✔ | ✔ |
| Saisir mortalité, pesées, productions, activités, relevés quotidiens | ✔ | ✔ | ✔ |
| Consommer du stock, résoudre une alerte, lancer une analyse | ✔ | ✔ | ✔ |
| Modifier ou supprimer un relevé | | ✔ | ✔ |
| Unités, cycles, lots, produits, dépenses, recettes, rapports | | ✔ | ✔ |
| Entrées, sorties et ajustements de stock | | ✔ | ✔ |
| Gérer l'équipe (rôles, téléphones) et l'exploitation | | | ✔ |

Les droits sont contrôlés **côté serveur** : masquer un bouton ne protège rien, l'API refuse (403).

## Ouvrir l'application sur un téléphone

Le PC et le téléphone doivent être sur le même Wi-Fi.

1. Laravel doit écouter sur le réseau : le lanceur le fait par défaut (`--host=0.0.0.0`).
2. Ouvrez le pare-feu Windows une seule fois (PowerShell **en administrateur**) :
   ```powershell
   New-NetFirewallRule -DisplayName "PoultryManager dev" -Direction Inbound -Protocol TCP -LocalPort 5173,8000 -Action Allow -Profile Private
   ```
3. Sur le téléphone, ouvrez `http://ADRESSE_IPv4_DU_PC:5173` (commande `ipconfig` pour la connaître).

Réservé au développement : ne jamais exposer `--host=0.0.0.0` ni `APP_ENV=local` sur un vrai serveur.

## API

Toutes les routes sont préfixées par `/api` (environ 90 routes). Détail complet : `backend-app/README.md`.

- **Authentification** : `Authorization: Bearer <jeton>` (Laravel Sanctum). **Exploitation active** : en-tête `X-Exploitation-Id` (sinon la première du compte) ; elle doit appartenir à l'utilisateur, sinon 403.
- **Format** : succès `{ "data": … }` ; liste `{ data, links, meta }` avec `?page=`, `?per_page=`, `?q=` et des filtres ; suppression `204` ; erreurs `{ message, errors? }` (401, 403, 404, 409, 422, 503). Le tableau de bord garde son format `{ stats, flocks, alerts, eggs_series }`.

| Domaine | Routes principales |
|---|---|
| Authentification | `POST /auth/register`, `/auth/login`, `/auth/logout`, `GET` et `PUT /auth/me` |
| Exploitations et équipe | `/farms`, `/members` |
| Élevage | `/production-units`, `/production-cycles`, `/flocks` |
| Suivi | `/mortalities`, `/weights`, `/productions`, `/activities`, `/daily-metrics` |
| Stocks | `/products`, `/stocks`, `/stock-movements` |
| Finances | `/expenses`, `/revenues`, `/finance/summary` |
| Pilotage | `/dashboard`, `/alerts`, `/notifications`, `/reports/monthly` |
| Analyse | `/ml/mortality/predict`, `/ml/predictions`, `/ml/model/status`, `/ml/summary` |

## Sécurité

- **Isolation entre exploitations** : l'exploitation active est déduite du compte connecté, jamais crue sur parole ; une référence vers un élément d'une autre ferme est refusée (422).
- **Authentification** : mots de passe hachés, jetons Sanctum révocables, 10 tentatives de connexion par minute et par adresse.
- **Intégrité des données** : stock jamais négatif (transaction et verrou), effectif du lot mis à jour avec la mortalité, suppressions protégées (409) quand un historique existe, unicités (code par exploitation, un relevé par lot et par jour), validations sur chaque champ.
- **Entre services** : Django n'accepte que les appels portant le jeton de service ; React ne le connaît pas.
- **Secrets** : uniquement dans les `.env` (exclus de Git).
- **CORS** : limité à `FRONTEND_URL`, plus les réseaux privés seulement si `APP_ENV=local`.

## Cryptographie

**Champs chiffrés dans MySQL** (Fernet : AES + signature HMAC) : `users.phone`, `expenses.description`, `revenues.description`. Les montants, dates, quantités, effectifs et statuts restent en clair, car on les calcule, les trie et les filtre. Conséquence : une description chiffrée n'est pas recherchable en SQL (la recherche des dépenses et recettes porte sur la catégorie).

**Comportement**
- **Écriture** : Laravel chiffre via Django avant d'enregistrer. Si Django est indisponible, l'API répond 503 et **rien** n'est enregistré en clair.
- **Lecture** : la valeur claire n'existe que dans la réponse. Si Django est indisponible, la liste s'affiche quand même, champs protégés vides, avec un avertissement.
- **Visibilité** : le téléphone n'est visible que par son propriétaire et par les administrateurs.

**Le vérifier**
```sql
SELECT id, LEFT(description, 30) AS description, amount FROM expenses ORDER BY id DESC LIMIT 3;
SELECT email, LEFT(phone, 30) AS phone FROM users;
```
Les valeurs protégées commencent par `gAAAAA…` alors que `amount` est lisible. Dans l'application, les mêmes lignes s'affichent en clair. Pour s'assurer qu'aucune valeur n'est restée en clair : `php artisan crypto:encrypt-existing --dry-run` doit annoncer 0 valeur à chiffrer.

Gestion des clés, rotation et contrat d'API : `crypto_service/docs/README_CRYPTO_ML.md`.

## Analyse intelligente (machine learning)

La page **Analyse intelligente** estime, pour un lot, la probabilité d'au moins un décès dans les 7 prochains jours (niveau faible, moyen ou élevé). Laravel prépare les variables à partir des mortalités, pesées, activités et relevés quotidiens, Django calcule, Laravel enregistre l'historique et, 7 jours plus tard, le résultat réellement constaté.

> **Important** : le modèle est entraîné sur des données **simulées** (aucune donnée réelle n'existe encore). Il est étiqueté « simulé » partout dans l'application. C'est une aide à la décision, qui ne remplace pas l'avis d'un vétérinaire.

Entraînement : `python manage.py train_mortality_model` (comparaison d'un modèle de référence, d'une régression logistique et d'un Random Forest ; métriques réelles dans `crypto_service/docs/README_CRYPTO_ML.md`). Le fichier du modèle dépend de la version de scikit-learn installée : en cas de message « réentraînez », relancez cette commande.

## Modèle de données

Tables métier : `users`, `exploitations`, `exploitation_user` (rôle), `production_units`, `campaigns` (cycles), `flocks`, `weight_records`, `mortality_records`, `production_records`, `inputs` (produits), `stock_movements`, `technical_activities`, `expenses`, `revenues`, `alerts`, `flock_daily_metrics` (aliment et eau par jour), `ml_predictions` (historique des analyses).
Tables techniques Laravel : `personal_access_tokens`, `notifications`, `jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks`.

Toutes les tables métier se rattachent à une exploitation, directement (`exploitation_id`) ou par leur lot ou produit.

## Tests

```powershell
cd backend-app ; php artisan test                 # 26 tests : API, rôles, isolation, stocks, chiffrement, analyse (SQLite en mémoire, Django simulé)
cd crypto_service ; python manage.py test         # 33 tests : chiffrement, jetons, analyse
cd frontend ; npm run build                       # le front compile
```

Les tests Laravel n'utilisent pas votre base MySQL et ne nécessitent pas que Django tourne.

## Dépannage

| Symptôme | Cause et solution |
|---|---|
| `SQLSTATE 1071 La clé est trop longue` à la migration | Votre MySQL crée les tables en MyISAM. La configuration force InnoDB : relancez `php artisan migrate:fresh --seed` (supprime et recrée les tables). |
| `php artisan queue:work` n'affiche rien | Normal : il attend. Une ligne `DONE` apparaît quand un job est traité. |
| Les notifications ou le rapport restent vides | La file d'attente ne tourne pas : lancez `php artisan queue:work`. |
| Erreur 503 « service de chiffrement indisponible » | Django n'est pas lancé, ou `CRYPTO_SERVICE_TOKEN` diffère entre les deux `.env` (relancez `python manage.py sync_laravel_env ..\backend-app\.env`). |
| Analyse : « Aucun modèle entraîné » ou « réentraînez » | Lancez `python manage.py train_mortality_model` dans `crypto_service`. |
| Retour automatique à la page de connexion | La session est par onglet : cochez « Rester connecté sur cet appareil ». |
| Le téléphone n'atteint pas l'application | Même Wi-Fi, réseau classé « Privé » dans Windows, règle de pare-feu créée, bonne adresse IPv4 (`ipconfig`). |
| « Aucune exploitation » après connexion | Le compte n'est rattaché à aucune ferme : demandez à un administrateur de l'ajouter, ou créez-en une à l'inscription. |
| Port déjà utilisé | Fermez l'ancienne fenêtre (ou `ARRETER_POULTRYMANAGER.bat`) : les ports sont 5173, 8000 et 8001. |

## Structure du dépôt

```
PoultryManager/
├── frontend/                 React + Vite
│   ├── src/  api.js · pages.js · App.jsx · Login.jsx · Logo.jsx · style.css
│   └── public/               logo et favicon
├── backend-app/              Laravel 12
│   ├── app/Http/Controllers/Api/   une classe par ressource (CRUD générique + règles propres)
│   ├── app/Http/Middleware/        ResolveFarm (exploitation) · EnsureRole (rôle)
│   ├── app/Services/               Stock · Production · Finance · Dashboard · Crypto · ML · DjangoClient
│   ├── app/Events · Listeners · Notifications · Jobs
│   ├── database/migrations · seeders
│   └── tests/Feature/
├── crypto_service/           Django
│   ├── crypto_api/           chiffrement (services/encryption_service.py)
│   ├── ml_api/               analyse : ml/{dataset, preprocessing, trainer, evaluator, predictor}.py
│   └── docs/README_CRYPTO_ML.md
├── docs/                     MCD.md · MLD.md
├── LANCER_POULTRYMANAGER.bat · ARRETER_POULTRYMANAGER.bat
└── README.md
```

## Identité visuelle

Thème « Œuf et paille » : brun `#3E2A1A` (principal), crème `#F4E9D0` (secondaire), jaune maïs `#E0A83A` (accent), brique `#B83A26` (alertes), vert `#5F8A3E` (tout va bien). Polices Manrope (titres) et DM Sans (texte), chargées depuis Google Fonts (police système de repli hors connexion). Le logo est une poule et son œuf, en SVG (`frontend/public/logo.svg`). Les animations sont sobres et se désactivent si le système demande de réduire les animations.

## Documentation complémentaire

- `backend-app/README.md` : API en détail, règles métier, conventions.
- `crypto_service/docs/README_CRYPTO_ML.md` : cryptographie (contrat, clés, rotation) et machine learning (données, méthode, métriques, limites).
- `docs/MCD.md` et `docs/MLD.md` : modèle conceptuel et logique de données.

---

*Projet réalisé à ESMIA Innovation, filière SIO — Génie Logiciel. Données de démonstration fictives.*
