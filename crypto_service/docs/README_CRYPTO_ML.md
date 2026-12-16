# PoultryManager — Microservice Django : Cryptographie et Machine Learning

Un seul projet Django (`crypto_service/`), deux applications **indépendantes** :
`crypto_api` (Fernet) et `ml_api` (scikit-learn). Il ne contient aucune donnée métier : seul **Laravel** l'appelle (jeton `X-Service-Token`). React ne le contacte jamais.

## 1. Démarrage (Windows PowerShell)
```powershell
cd crypto_service
python -m venv .venv ; .\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
python manage.py init_env                 # crée .env avec une clé Fernet et un jeton neufs (n'écrase jamais un .env existant)
python manage.py test                     # 31 tests
python manage.py train_mortality_model    # entraîne et sauvegarde le modèle ML (quelques secondes)
python manage.py runserver 127.0.0.1:8001
```
`init_env` affiche les deux lignes à copier dans `backend-app/.env` (`CRYPTO_SERVICE_URL`, `CRYPTO_SERVICE_TOKEN`) : **le jeton doit être identique des deux côtés**.

## 2. Cryptographie
### Champs chiffrés (choisis après audit des migrations Laravel)
| Champ | Pourquoi | Pourquoi pas les autres |
|---|---|---|
| `users.phone` | coordonnée personnelle | les montants, dates, quantités, effectifs, statuts, identifiants restent **en clair** : ils servent aux calculs, tris, filtres et totaux |
| `expenses.description` | détails financiers (fournisseur, client…) | |
| `revenues.description` | idem | |

Conséquence assumée : une description chiffrée ne peut plus être recherchée en SQL (la recherche texte des dépenses/recettes porte donc sur la catégorie). Si le besoin apparaît : index HMAC avec une clé distincte (non fait, pas de besoin réel).

### Algorithme
Fernet (bibliothèque `cryptography`) : AES-128-CBC + HMAC-SHA256. Deux chiffrements de la même valeur donnent deux jetons différents ; toute altération est détectée ; une mauvaise clé est rejetée.

### Contrat d'API (en-tête `X-Service-Token` obligatoire)
| Méthode | URL | Requête | Réponse 200 |
|---|---|---|---|
| POST | `/v1/crypto/encrypt/` | `{"value": "0341234567"}` | `{"success": true, "encrypted_value": "gAAAAA…"}` |
| POST | `/v1/crypto/decrypt/` | `{"encrypted_value": "gAAAAA…"}` | `{"success": true, "decrypted_value": "0341234567"}` |
| POST | `/v1/crypto/decrypt-batch/` | `{"items": ["gAAAAA…", …]}` (≤ 200) | `{"success": true, "decrypted_values": [...], "failed_indexes": []}` |
| GET | `/health/` | — | `{"status": "ok"}` (public, sans secret) |

Erreurs : `{"success": false, "error": {"code", "message", "details"?}}` — **401** jeton absent/faux · **405** méthode · **400** JSON invalide ou jeton Fernet invalide/altéré · **422** valeur vide, non texte ou > 10 000 caractères · **503** clé ou jeton de service non configuré. Une valeur vide est refusée (rien à protéger). Le lot (`decrypt-batch`) existe pour lire une page de 50 lignes en un appel ; une valeur illisible devient `null` sans faire échouer les autres.

### Gestion des clés
* La clé vit **uniquement** dans `.env` (jamais dans le code, jamais renvoyée, jamais en base, jamais dans Git : `.env` est dans `.gitignore`).
* **Sauvegardez `FERNET_KEY` hors du dépôt** (gestionnaire de mots de passe). Sans elle, les données chiffrées sont définitivement perdues.
* **Rotation** : 1) générez une nouvelle clé ; 2) mettez-la dans `FERNET_KEY` et déplacez l'ancienne dans `FERNET_OLD_KEYS` ; 3) redémarrez : tout reste lisible, les nouvelles écritures utilisent la nouvelle clé ; 4) (optionnel) rechiffrez l'existant avec `encryption_service.rotate()` puis retirez l'ancienne clé.
* Les logs ne contiennent jamais la donnée (seulement une longueur) — vérifié par un test.

### Côté Laravel (`app/Services/CryptoService.php`)
* **Écriture** : chiffrer **avant** d'enregistrer. Si Django est indisponible → **503**, rien n'est écrit (jamais de valeur en clair « de secours »).
* **Lecture** : valeur déchiffrée pour la réponse seulement (jamais ré-enregistrée). Si Django est indisponible, la liste reste affichée avec les champs protégés à `null` et un champ `warning`.
* Le téléphone n'est visible que par son propriétaire (`/auth/me`) et par les **administrateurs** (`/members`). `User::$hidden` empêche toute sérialisation accidentelle.
* Anciennes valeurs en clair (démo, historique) : reconnues (un jeton Fernet commence par `gAAAA`) puis chiffrées par `php artisan crypto:encrypt-existing` (idempotent, `--dry-run` disponible).

## 3. Machine Learning — risque de mortalité à 7 jours
**Tâche** : classification binaire. Cible `mortality_next_7d` = au moins un décès dans les 7 jours suivant la date d'observation.

### Variables (unités fixées dans `ml_api/ml/schema.py`)
`age_days` · `initial_count` · `current_count` · `mortality_last_3d` · `mortality_last_7d` · `avg_weight` (kg) · `feed_consumption` (g/oiseau/jour) · `water_consumption` (mL/oiseau/jour) · `recent_health_activity` (0/1). Les 5 premières sont obligatoires ; les autres peuvent manquer (imputées par la médiane apprise, avec indicateur « manquant »). Variables dérivées calculées dans le pipeline : taux de perte, taux de décès 3 j / 7 j, accélération. **Aucune variable n'utilise le futur.**

### ⚠️ Données SYNTHÉTIQUES
Aucune donnée réelle n'existe encore. `ml_api/ml/dataset.py` simule 600 lots de poulets de chair jour par jour (règles documentées en tête du fichier : mortalité de base, épisodes sanitaires, signaux précurseurs, canicules imprévisibles, pesées hebdomadaires, mesures manquantes). **Les métriques ci-dessous mesurent la capacité à retrouver les règles de la simulation, pas la performance en élevage réel.** Le modèle est étiqueté `data_source: synthetic` partout (API, historique, interface).

### Méthode
* **Découpage chronologique par lots** : 60 % des lots les plus anciens entraînent, 20 % suivants valident, 20 % les plus récents testent. Un lot n'est jamais dans deux ensembles.
* Comparaison : `DummyClassifier` (plancher) · `LogisticRegression` · `RandomForestClassifier` (régularisé : `min_samples_leaf=40`, `max_depth=8`, réglé **sur la validation uniquement**).
* Sélection sur la **validation** (PR-AUC puis F1) ; métriques finales sur le **test**, jamais vu.
* Niveaux de risque fixés **après** évaluation, sur la validation : *moyen* à partir du taux de base (0,40) ; *élevé* dès que la précision observée atteint 70 % sur ≥ 5 % des cas (0,68).

### Résultats réels (graine 42, 600 lots, 24 000 lignes dont 40,8 % positives ; jeu de test : 120 lots, 4 800 lignes, 43,8 % positives ; seuil de décision 0,5)
| Modèle | Accuracy | Precision | Recall | F1 | PR-AUC |
|---|---|---|---|---|---|
| Dummy (référence) | 0,562 | 0,000 | 0,000 | 0,000 | 0,438 |
| Régression logistique | 0,702 | 0,669 | 0,630 | 0,649 | 0,700 |
| **Random Forest (retenu)** | 0,694 | 0,649 | 0,654 | 0,651 | 0,703 |

Matrice de confusion du modèle retenu (test) : **TN 1954 · FP 745 · FN 726 · TP 1375**. PR-AUC de validation : RF 0,681 · LR 0,669 (écart faible : les deux modèles se valent ici).
Importance des variables : `initial_count` et `current_count` dominent (~63 %) car, par définition de la cible, un grand lot a mécaniquement plus de chances de connaître **au moins un** décès. Avec des données réelles, envisager une cible en **taux** de mortalité.
Limites : un bruit non observable (canicules) plafonne volontairement les performances ; un seul type d'élevage (chair) est simulé.

### Contrat d'API ML (jeton obligatoire)
| Méthode | URL | Rôle |
|---|---|---|
| POST | `/v1/ml/mortality/predict/` | prédiction (corps : les 9 variables ; seules 5 sont obligatoires) |
| GET | `/v1/ml/model/status/` | modèle présent ? version, date, source des données, compatibilité |
| GET | `/v1/ml/model/metrics/` | métriques réelles de l'entraînement (validation et test, matrices de confusion, seuils, importances) |
| POST | `/v1/ml/train/` | réentraîne (`{"n_lots": 600, "seed": 42}`), opération d'administration |

Réponse de prédiction : `{"success": true, "prediction": {"risk_probability": 0.78, "risk_level": "high", "horizon_days": 7}, "model": {"name", "version", "data_source"}, "missing_features": [...]}`.
Erreurs : **422** (détails par champ : valeur hors plage, `current_count > initial_count`, etc.) · **503** `model_unavailable` avec `reason` = `not_trained` (lancez `train_mortality_model`) ou `sklearn_mismatch` (modèle entraîné avec une autre version de scikit-learn : réentraînez).
Le modèle est entraîné **une fois** (commande ou endpoint), sauvegardé (`ml_api/models/*.joblib` + `*.json` + dataset `.csv`), puis seulement **chargé** (avec cache) pour prédire. Chaque réentraînement incrémente la version (1.0.0 → 1.1.0…).

### Côté Laravel
`FlockFeatureService` reconstruit les variables **à partir des tables existantes** (mortalité, pesées, activités techniques, registre des stocks) et de la table `flock_daily_metrics` (aliment et eau mesurés par jour, seul ajout nécessaire). `ml_predictions` conserve chaque analyse (probabilité, niveau, version du modèle, variables envoyées) ; `observed_result` est rempli automatiquement 7 jours plus tard d'après les mortalités réellement saisies, pour juger le modèle sur le terrain. Aucune fausse prédiction : si Django ou le modèle est indisponible, Laravel répond 503 et n'enregistre rien.

## 4. Structure
```
crypto_service/
├── crypto_service/ (settings, urls, security.py)      ├── crypto_api/ (views, serializers, services/encryption_service.py, tests)
├── ml_api/ (views, serializers, ml/{schema,dataset,preprocessing,trainer,evaluator,predictor,training}.py,
│            management/commands/train_mortality_model.py, models/, tests)
├── docs/README_CRYPTO_ML.md   ├── requirements.txt   ├── .env.example   └── manage.py
```
