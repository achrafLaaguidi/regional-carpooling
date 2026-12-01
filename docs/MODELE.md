# Modèle du covoiturage régional

## Périmètre, acteurs et usages

Le conducteur gère son véhicule et propose un itinéraire. Le passager cherche
une portion, réserve pour son groupe, paie virtuellement et peut annuler. Une
même personne peut remplir les deux rôles sur des trajets différents.
L'administration gérera les objets principaux en phase 3. Les avis sont
échangés après une réservation effectuée. Les parcours publics de phase 7 utilisent ce modèle.

## Schéma relationnel

Clés primaires entières auto-incrémentées ; FK obligatoires ; dates UTC
`DATETIME(0)` lues et écrites comme `DateTimeImmutable`. Les montants sont
des entiers en centimes MAD, bornés à 100 000 000. Les états sont des enums PHP
à valeurs texte, également vérifiées par MySQL. Colonnes optionnelles ci-dessous
marquées « ? ». Noms SQL au singulier sauf le compte `app_user`.

| Table | Attributs en plus de id et des FK du diagramme |
| --- | --- |
| app_user | first_name, last_name (80), email (180), password (hash, 255), roles (JSON), created_at, updated_at |
| city | name (100), slug (100), latitude et longitude ? (DECIMAL(9,6), environ 0,11 m par millionième à l'équateur ; précision de stockage, pas d'exactitude géographique) |
| vehicle | brand, model (80), color (40), registration_number (24), passenger_capacity, created_at |
| trip | seat_capacity, status (16), created_at, updated_at, published_at ?, completed_at ?, cancelled_at ?, itinerary_locked_at ? |
| trip_stop | position, scheduled_arrival_at ?, scheduled_departure_at ? |
| trip_segment | price_cents, distance_meters ? (entier) |
| booking | reference (32), seat_count, unit_price_cents, total_price_cents, status (16), created_at, confirmed_at ?, completed_at ?, cancelled_at ?, cancellation_reason ? (255) |
| booking_request | operation_id (UUID v4 canonique, 36 caractères), fingerprint (SHA-256 hexadécimal, 64 caractères) ; réservation nullable uniquement pendant la transaction applicative |
| payment | amount_cents, refunded_amount_cents, status (24), simulated_reference (32), paid_at ?, refunded_at ?, created_at |
| review | rating (entier), comment ? (1000), created_at |

```mermaid
erDiagram
    app_user ||--o{ vehicle : "possède"
    app_user ||--o{ trip : "conduit"
    vehicle ||--o{ trip : "est affecté"
    trip ||--o{ trip_stop : "ordonne"
    city ||--o{ trip_stop : "localise"
    trip ||--o{ trip_segment : "contient"
    trip_stop ||--o| trip_segment : "est le départ"
    trip_stop ||--o| trip_segment : "est la destination"
    trip ||--o{ booking : "reçoit"
    app_user ||--o{ booking : "réserve"
    trip_stop ||--o{ booking : "embarquement"
    trip_stop ||--o{ booking : "débarquement"
    app_user ||--o{ booking_request : "soumet"
    booking o|--o| booking_request : "est liée à"
    booking ||--o| payment : "est payé"
    booking ||--o{ review : "autorise"
    app_user ||--o{ review : "rédige"
    app_user ||--o{ review : "reçoit"
    app_user {
        int id PK
        string email UK
    }
    city {
        int id PK
        string slug UK
    }
    vehicle {
        int id PK
        int owner_id FK
        string registration_number UK
    }
    trip {
        int id PK
        int driver_id FK
        int vehicle_id FK
    }
    trip_stop {
        int id PK
        int trip_id FK
        int city_id FK
        int position
    }
    trip_segment {
        int id PK
        int trip_id FK
        int from_stop_id FK, UK
        int to_stop_id FK, UK
    }
    booking {
        int id PK
        int trip_id FK
        int passenger_id FK
        int boarding_stop_id FK
        int alighting_stop_id FK
        string reference UK
    }
    booking_request {
        int passenger_id PK, FK
        string operation_id PK
        string fingerprint
        int booking_id FK, UK
    }
    payment {
        int id PK
        int booking_id FK, UK
        string simulated_reference UK
    }
    review {
        int id PK
        int booking_id FK
        int author_id FK
        int recipient_id FK
    }
```

L'unicité globale d'un arrêt dans chaque rôle de segment est plus forte
qu'une unicité par trajet ; elle est équivalente pour un segment valide. SQL
autorise un brouillon sans arrêts et plusieurs avis par réservation. La
publication exige au moins deux arrêts et tous les segments consécutifs ;
les participants admissibles et l'unicité de l'auteur limitent les avis à
deux dans l'application. Les arrêts définissent le départ et la destination,
sans champ dupliqué. Un trajet ne repasse pas par la même ville (MVP).

## Contraintes, index et conservation

- Unicités : courriel normalisé, slug, immatriculation normalisée,
  `(trip_id, position)`, `(trip_id, city_id)`, extrémités de segment dans
  leur rôle, références de réservation et de paiement, paiement par
  réservation, `(booking_id, author_id)`, et un identifiant de registre par réservation. La clé primaire de demande est `(passenger_id, operation_id)`.
- CHECK : capacités et quantités positives, positions non négatives,
  coordonnées dans leurs bornes et présentes par paire, temps locaux
  cohérents par arrêt, distances positives si renseignées, bornes
  monétaires et produit prix × quantité, remboursements bornés, notes 1–5,
  extrémités et auteur/destinataire distincts, états autorisés.
- Index de lecture : véhicule par propriétaire (FK), trajet par statut seul et
  par conducteur/statut, arrêt par ville/départ et par trajet/position,
  réservation par trajet/statut et par passager/statut, arrêts de réservation
  (FK), paiement par réservation (unique), avis par destinataire (FK).
  Les index uniques ou composites servent aussi d'index FK lorsque leur
  préfixe le permet ; pas de doublon volontaire.
- Aucune suppression en cascade. Toute FK interdit la suppression du parent
  référencé : utilisateurs référencés par véhicules, trajets, réservations ou
  avis ; villes utilisées par des arrêts ; véhicules affectés ; trajets avec
  arrêts, segments ou réservations ; arrêts référencés par segments/réservations ;
  réservations avec paiement ou avis. Annuler conserve l'historique ; un enfant
  n'est pas automatiquement supprimé de la base par une collection Doctrine.
- Les FK simples vérifient l'existence des références, pas l'appartenance au même
  trajet, l'ordre, le rôle effectif des utilisateurs ni l'égalité entre le
  paiement et la réservation. Les constructeurs et transitions vérifient ces
  relations ; un SQL hors ORM peut contourner ces règles. Toute commande
  d'écriture future doit valider les références sous verrou. Les CHECK
  MySQL nommés vivent dans la migration, pas dans le comparateur Doctrine ;
  vérifier leur présence et leurs effets séparément après chaque évolution.

## Cycles de vie

```mermaid
stateDiagram-v2
    state "Trajet" as Trip {
        [*] --> DRAFT
        DRAFT --> PUBLISHED
        DRAFT --> CANCELLED
        PUBLISHED --> CANCELLED
        PUBLISHED --> IN_PROGRESS
        IN_PROGRESS --> COMPLETED
    }
    state "Réservation" as Booking {
        [*] --> PENDING
        PENDING --> CONFIRMED
        PENDING --> BK_CANCELLED
        CONFIRMED --> BK_CANCELLED
        CONFIRMED --> BK_COMPLETED
    }
    state "Paiement simulé" as Payment {
        [*] --> PAY_PENDING
        PAY_PENDING --> PAID
        PAY_PENDING --> FAILED
        PAID --> PARTIALLY_REFUNDED
        PAID --> REFUNDED
        PARTIALLY_REFUNDED --> REFUNDED
    }
```

Les préfixes du diagramme différencient les nœuds Mermaid ; les états stockés
n'en ont pas. Les transitions locales ne constituent pas un workflow atomique.

## Scénarios, prix et disponibilité

Agadir → Marrakech → Casablanca comporte deux segments à positions 0 et 1.
Une réservation `[embarquement, débarquement)` occupe chacun des segments
dont la position `i` vérifie `début ≤ i < fin`.

| Scénario | Comportement |
| --- | --- |
| A — Complet | `[0,2)` débite les deux segments. |
| B — Partiel | `[0,1)` ne débite que le premier. |
| C — Réutilisation | `[0,1)` et `[1,2)` ne partagent aucun segment. |
| D — Recouvrement | Avec capacité 3, A `[0,1)` de 2 places, B `[1,2)` d'une place et C `[0,2)` d'une place : occupé 3 puis 2, disponible 0 puis 1, donc 0 sur le parcours complet. |
| E — Concurrence | La dernière place est allouée au plus une fois si tous les écrivains respectent le verrou de trajet (phase 4). |
| F — Annulation | La réservation annulée ne compte plus sur ses segments ; l'historique et le remboursement simulé sont conservés. |
| G — Avis | Seuls les deux participants d'une réservation terminée du trajet terminé peuvent se noter ; une réservation annulée ne donne aucun droit. |

Deux intervalles se recouvrent si `existantDébut < demandéFin` et
`existantFin > demandéDébut`. Ce prédicat ne suffit pas pour agréger une
portion. La disponibilité de chaque segment est la capacité moins la somme
des quantités des réservations **confirmées** couvrant ce segment ; la
disponibilité d'une portion est leur **minimum**. À capacité 3, deux
réservations de 2 places sur deux segments contigus laissent 1 place de bout
en bout, pas −1. Les réservations terminées conservent l'occupation historique ;
les états en attente et annulé ne réservent aucune place.

Les segments matérialisent le prix et la distance route facultative. Le prix
unitaire d'une portion est leur somme ; le prix total est le produit par la
quantité. Le montant de réservation est un instantané ; pas de nombre flottant
pour les montants. La confirmation recalcule ce prix sous verrou et ne prend
aucun prix du client. La publication contrôle aussi la contiguïté de tous les
segments et la validité du prix unitaire de bout en bout. Un paiement simulé par réservation
(volume et remboursements cumulés), pas de tentatives ni de journal financier
multi-opérations. Les valeurs géographiques et distances de démonstration
ne proviennent d'aucune API.

## Concurrence et transitions

Le verrou partagé `Trip` est utilisé pour les écritures qui modifient les
états, l’itinéraire ou la capacité. Le marqueur `itinerary_locked_at` reste
permanent. L’[architecture transactionnelle](TRANSACTIONS.md) détaille la
relecture sous READ COMMITTED, l’atomicité et les tests concurrents.
Les [règles métier](REGLES_METIER.md) précisent les nouveaux contrôles, dont
l’échéance d’annulation à l’embarquement individuel. La phase 7 ajoute le registre d’idempotence ci-dessous ; la phase 8 ajoute uniquement l’état technique des quotas cartographiques.

### Registre d’idempotence

La migration additive `Version20261201170000` crée `booking_request` :
deux FK restrictives et unicité de la réservation associée. Le schéma compte
10 tables métier, 18 FK, 12 contraintes UNIQUE hors clés primaires et 18
CHECK inchangés. L’empreinte versionnée utilise trajet, origine, destination
et quantité. Sous la même transaction, le registre est verrouillé avant le
trajet et sa réservation est liée après le flush du paiement ; tout échec
annule aussi la clé. Les réservations antérieures n’ont pas été modifiées
ni associées à un registre. Les clés committées restent conservées avec
leur réservation et ne sont pas purgées.

### État des fournisseurs de cartes (phase 8)

La migration `Version20261201180000` ajoute `map_provider_quota` (clé
`provider`, prochain appel permis en microsecondes Unix) avec une ligne pour
Nominatim et une pour OSRM. Ce n’est pas une table de données de démonstration.
Les 18 FK, 12 UNIQUE métier et 18 CHECK existants sont inchangés. Les
coordonnées et distances réutilisent `city` et `trip_segment`. Aucune
géométrie ni durée de routage n’est persistée dans MySQL.

## Traçabilité

| Besoin EMC | Entités | Protection SQL | Protection applicative | État | Suite |
| --- | --- | --- | --- | --- | --- |
| Trajets, villes, étapes, prix/capacité | City, Vehicle, Trip, TripStop, TripSegment | FK, unicités, CHECK | Publication protégée | Back-office et services | Interface conducteur |
| Réservations de portions sans surréservation | Booking, Trip, TripSegment | FK, quantité positive, index | Bornes, appartenance, verrou et calcul | Acceptation essentielle | Stress P5 |
| Annulations distinctes, paiement simulé | Booking, Payment | FK, unicité, bornes | Propriété, échéance et remboursement atomique | Implémenté | Vérifications étendues P5 |
| Avis après trajet | Review, Booking, User | FK, note, auteur unique | Participants et achèvement vérifiés | Implémenté | Interface publique |
| Comptes, recherche et tableaux de bord | User, Trip, TripStop, Booking | Courriel et index de recherche | Rôles techniques ; interfaces non livrées | Préparé | P3 et suivantes |
| Prix routier et carte | City, TripSegment | Coordonnées bornées, distance facultative | Nominatim, OSRM, barème indicatif et carte | Implémenté | Services publics sans SLA |
| Livraison reproductible | Schéma MySQL | Migrations Doctrine | Compose MySQL dev seulement | Partiel | Phase livraison |
