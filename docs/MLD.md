# MLD — PoultryManager

Types indiqués pour MySQL 8. `PK` = clé primaire, `FK` = clé étrangère, `UQ` = unique.

```text
USERS(
  id BIGINT PK, name VARCHAR(255), email VARCHAR(255) UQ,
  password VARCHAR(255), created_at, updated_at
)

EXPLOITATIONS(
  id BIGINT PK, name VARCHAR(150), location VARCHAR(180),
  type VARCHAR(40), size ENUM('small','medium','large'),
  status VARCHAR(20), manager_name VARCHAR(150), created_at, updated_at
)

EXPLOITATION_USER(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  user_id BIGINT FK -> USERS.id, role ENUM('admin','manager','agent'),
  UQ(exploitation_id,user_id)
)

PRODUCTION_UNITS(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  code VARCHAR(40), name VARCHAR(120), unit_type ENUM('chair','ponte','stockage','mixte'),
  capacity INT UNSIGNED, status VARCHAR(20), UQ(exploitation_id,code)
)

CAMPAIGNS(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  name VARCHAR(120), production_type ENUM('chair','ponte'),
  start_date DATE, planned_end_date DATE NULL,
  status ENUM('planned','active','completed','cancelled')
)

FLOCKS(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  production_unit_id BIGINT FK -> PRODUCTION_UNITS.id,
  campaign_id BIGINT FK -> CAMPAIGNS.id,
  code VARCHAR(40), name VARCHAR(120), production_type ENUM('chair','ponte'),
  initial_count INT UNSIGNED, current_count INT UNSIGNED,
  entry_date DATE, status VARCHAR(20), UQ(exploitation_id,code)
)

WEIGHT_RECORDS(
  id BIGINT PK, flock_id BIGINT FK -> FLOCKS.id,
  recorded_at DATE, sample_count INT UNSIGNED,
  total_weight_kg DECIMAL(10,3), average_weight_kg DECIMAL(8,3), notes TEXT NULL
)

MORTALITY_RECORDS(
  id BIGINT PK, flock_id BIGINT FK -> FLOCKS.id,
  recorded_at DATE, quantity INT UNSIGNED, cause VARCHAR(120) NULL, notes TEXT NULL
)

PRODUCTION_RECORDS(
  id BIGINT PK, flock_id BIGINT FK -> FLOCKS.id,
  recorded_at DATE, product_type ENUM('eggs','live_birds','meat','other'),
  quantity DECIMAL(12,2), unit VARCHAR(20), rejected_quantity INT UNSIGNED
)

INPUTS(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  name VARCHAR(120), category ENUM('feed','vaccine','medicine','vitamin','cleaning','other'),
  unit VARCHAR(20), current_quantity DECIMAL(12,3), minimum_quantity DECIMAL(12,3)
)

STOCK_MOVEMENTS(
  id BIGINT PK, input_id BIGINT FK -> INPUTS.id,
  flock_id BIGINT FK -> FLOCKS.id NULL, user_id BIGINT FK -> USERS.id NULL,
  movement_type ENUM('entry','exit','consumption','adjustment'),
  quantity DECIMAL(12,3), reference VARCHAR(120) NULL, notes TEXT NULL
)

TECHNICAL_ACTIVITIES(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  flock_id BIGINT FK -> FLOCKS.id NULL, user_id BIGINT FK -> USERS.id NULL,
  activity_type VARCHAR(80), performed_at DATETIME, description TEXT NULL, cost DECIMAL(12,2)
)

EXPENSES(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  flock_id BIGINT FK -> FLOCKS.id NULL, category VARCHAR(80),
  description VARCHAR(255), amount DECIMAL(12,2), spent_at DATE
)

REVENUES(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  flock_id BIGINT FK -> FLOCKS.id NULL, category VARCHAR(80),
  description VARCHAR(255), amount DECIMAL(12,2), received_at DATE
)

ALERTS(
  id BIGINT PK, exploitation_id BIGINT FK -> EXPLOITATIONS.id,
  flock_id BIGINT FK -> FLOCKS.id NULL, alert_type VARCHAR(80),
  severity VARCHAR(20), title VARCHAR(160), message TEXT,
  resolved_at TIMESTAMP NULL
)
```

## Notes de conception
- Les tables métier portent `exploitation_id` directement ou indirectement via un parent.
- Les 15 tables ci-dessus comprennent `users`, les 14 tables métier/liaison. Les tables techniques ajoutées par Laravel (sessions, cache, jobs, personal_access_tokens) ne sont pas des entités métier.
- `current_quantity` est un solde matérialisé pour les performances ; chaque changement doit créer un `stock_movements` dans la même transaction SQL.
- `current_count` est un solde matérialisé du lot ; chaque décès/entrée/sortie doit être tracé et mis à jour transactionnellement. Pour une version plus stricte, ajouter une table `flock_movements`.
- Pour empêcher les références croisées entre exploitations, vérifier en service/Policy que `flock.exploitation_id = input.exploitation_id = user's selected exploitation_id` avant d'enregistrer.
