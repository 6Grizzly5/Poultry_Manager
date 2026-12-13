# MCD — PoultryManager / Aviculture d'Ivato

## Entités et associations

- **EXPLOITATION** (1,N) — possède — (1,1) **UNITE_PRODUCTION**
- **EXPLOITATION** (1,N) — organise — (1,1) **CAMPAGNE**
- **EXPLOITATION** (1,N) — référence — (1,1) **INTRANT**
- **EXPLOITATION** (1,N) — enregistre — (1,1) **ACTIVITE_TECHNIQUE**, **DEPENSE**, **RECETTE**, **ALERTE**
- **UTILISATEUR** (0,N) — participe via **EXPLOITATION_UTILISATEUR** (rôle : admin, manager, agent) — (0,N) **EXPLOITATION**
- **UNITE_PRODUCTION** (1,N) — accueille — (1,1) **LOT**
- **CAMPAGNE** (1,N) — regroupe — (1,1) **LOT**
- **LOT** (1,N) — possède — **PESEE**, **MORTALITE**, **PRODUCTION**, **ACTIVITE_TECHNIQUE**
- **INTRANT** (1,N) — reçoit — **MOUVEMENT_STOCK**
- **LOT** (0,N) — consomme — **MOUVEMENT_STOCK** (facultatif pour les entrées et ajustements)
- **LOT** (0,N) — est concerné par — **DEPENSE**, **RECETTE**, **ALERTE**

## Diagramme Mermaid

```mermaid
erDiagram
  USERS ||--o{ EXPLOITATION_UTILISATEUR : rejoint
  EXPLOITATIONS ||--o{ EXPLOITATION_UTILISATEUR : autorise
  EXPLOITATIONS ||--o{ PRODUCTION_UNITS : possede
  EXPLOITATIONS ||--o{ CAMPAIGNS : organise
  EXPLOITATIONS ||--o{ INPUTS : gere
  EXPLOITATIONS ||--o{ TECHNICAL_ACTIVITIES : enregistre
  EXPLOITATIONS ||--o{ EXPENSES : comptabilise
  EXPLOITATIONS ||--o{ REVENUES : comptabilise
  EXPLOITATIONS ||--o{ ALERTS : genere
  PRODUCTION_UNITS ||--o{ FLOCKS : accueille
  CAMPAIGNS ||--o{ FLOCKS : regroupe
  FLOCKS ||--o{ WEIGHT_RECORDS : pese
  FLOCKS ||--o{ MORTALITY_RECORDS : subit
  FLOCKS ||--o{ PRODUCTION_RECORDS : produit
  INPUTS ||--o{ STOCK_MOVEMENTS : trace
  FLOCKS o|--o{ STOCK_MOVEMENTS : consomme
  FLOCKS o|--o{ TECHNICAL_ACTIVITIES : concerne
  FLOCKS o|--o{ EXPENSES : concerne
  FLOCKS o|--o{ REVENUES : concerne
  FLOCKS o|--o{ ALERTS : concerne
```

## Règles métier structurantes
1. Un lot appartient à une seule exploitation, une unité et une campagne de cette même exploitation.
2. `current_count` ne peut jamais être négatif. Une mortalité doit être inférieure ou égale à l'effectif vivant restant.
3. Une pesée a `sample_count > 0` et `average_weight_kg = total_weight_kg / sample_count`.
4. Une production d'œufs est enregistrée uniquement sur un lot de type `ponte`.
5. Un mouvement de consommation/sortie ne peut pas dépasser le stock disponible.
6. Toutes les lectures/écritures sont filtrées par les exploitations auxquelles l'utilisateur appartient.
7. Les unités, campagnes et lots référencés lors d'une création doivent appartenir à la même exploitation.

> Le diagramme est une base de conception : les contraintes inter-exploitations devront être garanties par validation applicative/Policies et tests, pas seulement par les clés étrangères simples.
