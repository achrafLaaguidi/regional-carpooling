# Transactions MySQL — phase 4

## Frontière et ordre de verrouillage

La base reste MySQL/InnoDB. `TripTransaction` possède la transaction :
il refuse une transaction déjà ouverte, applique `SET TRANSACTION
ISOLATION LEVEL READ COMMITTED` pour la prochaine transaction seulement,
ouvre celle-ci et acquiert `SELECT id FROM trip WHERE id = ? FOR UPDATE`.
Il réinitialise ensuite le contexte ORM et relit le trajet et les lignes
nécessaires depuis la connexion d’écriture. Les appelants passent des
identifiants et ne doivent pas préparer d’autres changements ORM en amont.
Un simple verrou sur une entité déjà hydratée ne suffirait pas à relire ses
arrêts, segments et réservations.

Toutes les écritures métier et les modifications EasyAdmin d’un itinéraire
existant entrent par le même verrou. Avant une annulation ou un avis, la
recherche en lecture seule du `trip_id` ne verrouille pas la réservation
et son rattachement est revérifié une fois le trajet verrouillé. Les
réservations d’une annulation ou d’une clôture sont traitées par identifiant
croissant ; les paiements sont chargés ensemble. Il n’y a pas de verrou
explicite indépendant sur une réservation ou un paiement : la sérialisation
du trajet couvre ces écritures, et InnoDB verrouille les lignes modifiées
lors du flush. Une horloge injectable est lue après le verrou.

- Le service applicatif appelle la frontière et renvoie son résultat après
  commit. `PaymentService` ne committe jamais seul. Le flush Doctrine peut
  utiliser une transaction interne DBAL (savepoint), sans commit autonome
  des écritures métier.
- Les rejets métier donnent un code stable. Les anomalies historiques
  remontent comme erreurs d’intégrité. Les violations FK annulent
  l’opération ; une collision de référence est un conflit contrôlé. La
  contrainte unique de l’avis est préservée et son échec est contrôlé.
- Deadlock ou attente expirée : rollback, conflit temporaire et pas de
  réessai silencieux. Si Doctrine ferme l’EntityManager après un échec de
  flush, il faut un nouveau contexte avant de rejouer. Si InnoDB a déjà
  annulé une transaction et que le rollback DBAL échoue, la connexion est
  fermée. Il n’y a pas encore d’idempotence de demande.

## Réservation et paiement

```mermaid
sequenceDiagram
    participant S as BookingService
    participant T as TripTransaction
    participant DB as MySQL
    participant P as Simulateur
    S->>T: Identifiants et quantité
    T->>DB: SET TRANSACTION READ COMMITTED, BEGIN
    T->>DB: Trip SELECT FOR UPDATE
    Note over T: Nouveau contexte ORM
    T->>DB: Relire les données
    T->>S: Trajet frais sous verrou
    S->>DB: Intervalles confirmés et segments
    S->>P: Autoriser le montant en centimes
    alt Règles et paiement valides
        S->>T: Préparer paiement, réservation et verrou permanent
        T->>DB: Flush puis COMMIT
        T-->>S: Réservation confirmée
    else Refus ou erreur
        T->>DB: ROLLBACK
        T-->>S: Rejet ou erreur d’intégrité
    end
```

L’annulation utilise le même ordre : constater l’état, le délai et les
montants historiques sous verrou, écrire les annulations et remboursements,
puis un seul commit. En cas de paiement incohérent sur une réservation
active, l’annulation du conducteur entière est refusée. Il n’existe pas
de colonne de places disponibles à synchroniser.

## Deux processus sur un trajet

```mermaid
sequenceDiagram
    participant A as Processus A / connexion A
    participant B as Processus B / connexion B
    participant O as Observateur / connexion C
    participant DB as MySQL
    A->>DB: Verrou Trip
    A-->>O: Barrière dans le simulateur de test
    B->>DB: Tente le même verrou Trip
    O->>DB: Observe B dans SHOW FULL PROCESSLIST
    O-->>A: Libère la barrière par pipe
    A->>DB: Confirme et committe
    DB-->>B: Verrou accordé
    B->>DB: Relit les réservations committées
    Note over B,DB: Rejet sans place ou commit sur portion adjacente
    O->>DB: Vérifie réservations, paiements et occupation
```

Le test prépare et committe ses fixtures sur le **schéma test**, puis lance
deux vrais processus PHP avec leur EntityManager et leur connexion. Un
simulateur de paiement de test bloque A, déjà sous verrou, sur un pipe.
Le coordinateur attend de voir le SQL en cours de B avant de libérer A.
La troisième connexion écrit aussi sur une ville témoin ; la seconde lecture
d’A voit cet update committé au sein de la même transaction, ce qui valide
le comportement READ COMMITTED par contraste avec la lecture instantanée
du défaut REPEATABLE READ. Les variables d’isolation de session avant et
après sont égales. Les attentes ont des délais bornés et les enfants sont
terminés en cas d’échec. Les assertions finales utilisent la connexion
observatrice, pas les entités en mémoire. Les recherches de verrou ne
demandent pas de privilège global : seul le compte de test est utilisé.

## Cycle du trajet

```mermaid
stateDiagram-v2
    [*] --> DRAFT
    DRAFT --> PUBLISHED: publication valide
    DRAFT --> CANCELLED: annulation du brouillon
    PUBLISHED --> IN_PROGRESS: départ atteint
    PUBLISHED --> CANCELLED: avant départ initial
    IN_PROGRESS --> COMPLETED: arrivée atteinte
    COMPLETED --> [*]
    CANCELLED --> [*]
```

Le verrou à la ligne sérialise intentionnellement toutes les mutations
pour le même trajet, y compris des portions disjointes. Il n’y a pas de
verrou global pour deux trajets indépendants. Ce choix privilégie une
preuve de cohérence simple, pas les très forts débits. Les cas de contention
prolongée, les courses avec les annulations et les deadlocks induits font
partie des validations étendues de la phase 5.
