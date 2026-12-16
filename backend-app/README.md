# PoultryManager — API Laravel 12 (PHP 8.4)

API REST du projet PoultryManager (Aviculture d'Ivato). React appelle cette API ; Laravel appellera le microservice Django (crypto) — jamais React.

## Démarrage

```powershell
cd backend-app
composer install            # seulement si vendor/ est absent ; sinon: composer dump-autoload
copy .env.example .env      # déjà fait si .env existe ; puis: php artisan key:generate
# MySQL : créer la base  ->  CREATE DATABASE poultry_manager CHARACTER SET utf8mb4;
php artisan migrate --seed  # tables + données de démonstration
php artisan serve           # http://127.0.0.1:8000
php artisan queue:work      # (2e terminal) traite les notifications et rapports différés
php artisan test            # 26 tests (Django simulé), base SQLite en mémoire (aucune donnée MySQL touchée)
```

Comptes de démo (mot de passe `ChangeMe123!`) : `admin@aviculture-ivato.test`, `manager@aviculture-ivato.test`, `agent@aviculture-ivato.test`, et `autre@ferme-tamatave.test` (autre exploitation, pour tester l'isolation).

## Tester depuis un téléphone (même Wi-Fi que le PC)
1. Adresse du PC : `ipconfig` → « Adresse IPv4 » (ex. `192.168.1.20`).
2. Laravel doit écouter sur tout le réseau : `php artisan serve --host=0.0.0.0 --port=8000`.
3. Front : `npm run dev` (déjà configuré pour le réseau). Vite affiche `Network: http://192.168.1.20:5173/`.
4. Pare-feu Windows (PowerShell **en administrateur**, une seule fois) :
   `New-NetFirewallRule -DisplayName "PoultryManager dev" -Direction Inbound -Protocol TCP -LocalPort 5173,8000 -Action Allow -Profile Private`
5. Sur le téléphone, ouvrir `http://192.168.1.20:5173`. Le front appelle alors automatiquement `http://192.168.1.20:8000/api`.
CORS autorise les réseaux privés uniquement quand `APP_ENV=local`. En production, ne JAMAIS exposer `--host=0.0.0.0` ni mettre `APP_ENV=local`.

## Conventions
- Authentification : `Authorization: Bearer <token>` (Sanctum). Token obtenu par `POST /api/auth/login`.
- Exploitation active : en-tête `X-Exploitation-Id` (optionnel : sinon la première du compte). Elle doit appartenir à l'utilisateur, sinon **403**. Aucun `exploitation_id` envoyé par React n'est cru.
- Succès : `{ "data": ... }` · liste : `{ data, links, meta }` (`?page=`, `?per_page=`, `?q=`, filtres) · suppression : 204 · erreurs : `{ message, errors? }` (401, 403, 404, 409, 422).
- `GET /api/dashboard` garde son format historique : `{ stats, flocks, alerts, eggs_series }` (mis en cache 60 s par exploitation, invalidé à chaque écriture).
- Rôles : `agent` < `manager` < `admin`. L'agent lit tout, enregistre mortalité, pesées, productions, activités et **consommations** de stock, résout les alertes. Le manager gère le reste (unités, cycles, lots, produits, finances, rapports, entrées/sorties/ajustements de stock). L'admin gère l'équipe et l'exploitation.

## Endpoints
| Ressource | Routes |
|---|---|
| Auth | `POST /auth/register` · `POST /auth/login` · `POST /auth/logout` · `GET /auth/me` (anciens `/login` `/logout` conservés) |
| Exploitations | `apiResource /farms` |
| Unités / cycles / lots | `apiResource /production-units` · `/production-cycles` · `/flocks` |
| Suivi | `/mortalities` · `/weights` (CRUD complet ; modifier une mortalité réajuste l'effectif du lot) · `/productions` · `/activities` |
| Stocks | `apiResource /products` · `GET /stocks[?low=1]` · `/stock-movements` (index, show, store) |
| Finances | `apiResource /expenses` · `/revenues` · `GET /finance/summary?from&to` |
| Pilotage | `GET /dashboard` · `GET /alerts[?open=1]` · `POST /alerts/{id}/resolve` · `GET /notifications` · `POST /notifications/read` |
| Équipe | `GET/POST /members` · `PUT/DELETE /members/{user}` (admin) |
| Rapports | `POST /reports/monthly {month: "2026-12"}` (202, via file d'attente) · `GET /reports/monthly?month=2026-12` |

## Règles métier garanties côté serveur
- Stock : un seul point d'entrée (`StockService`), transaction + `lockForUpdate()`, **stock négatif refusé (422)**, chaque variation tracée dans `stock_movements`. Stock sous le seuil → événement `StockLow` → alerte + notification (une par épisode) ; stock reconstitué → alerte résolue.
- Effectif : la mortalité décrémente `current_count` dans une transaction ; dépasser l'effectif est refusé ; supprimer un relevé restitue l'effectif.
- Références croisées interdites : un lot, un produit, etc. ne peut pointer que vers des éléments de la même exploitation (validation `exists` filtrée).
- Suppressions protégées (409) : unité/cycle contenant des lots, lot avec historique, produit avec mouvements, dernier administrateur.

## Structure
`app/Services` (Stock, Production, Finance, Dashboard, Crypto) · `app/Http/Controllers/Api` · `app/Http/Middleware` (ResolveFarm, EnsureRole) · `app/Events` + `app/Listeners` + `app/Notifications` + `app/Jobs` · `tests/Feature/ApiTest.php`.

## Django : cryptographie et ML (voir `crypto_service/docs/README_CRYPTO_ML.md`)
Démarrer les trois applications : Django `python manage.py runserver 127.0.0.1:8001`, Laravel `php artisan serve` (+ `queue:work`), React `npm run dev`.
Dans `.env` : `CRYPTO_SERVICE_URL=http://127.0.0.1:8001` et `CRYPTO_SERVICE_TOKEN=` (même valeur que dans `crypto_service/.env`, générée par `python manage.py init_env`).
Puis : `php artisan migrate` (ajoute `users.phone`, `flock_daily_metrics`, `ml_predictions`) et `php artisan crypto:encrypt-existing` (chiffre les anciennes valeurs en clair, Django doit tourner).
* **Chiffrés dans MySQL** : `users.phone`, `expenses.description`, `revenues.description`. Écriture refusée (503) si Django est indisponible ; lecture dégradée (champs `null` + `warning`).
* **ML** : `POST /ml/mortality/predict {flock_id}` · `GET /ml/predictions` (+ `/{id}`) · `GET /ml/model/status` · `GET /ml/summary` · relevés `apiResource /daily-metrics`.
* `PUT /auth/me {name?, phone?}` modifie son profil ; `GET /members` affiche les téléphones aux administrateurs seulement.
