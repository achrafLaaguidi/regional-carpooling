# Règles métier — phase 4

## Disponibilité par portion

Les arrêts ordonnés définissent des segments. Une réservation de la position
2 à la position 4 occupe les segments 2 et 3, sur l’intervalle **[2,4)**.
Des réservations qui se touchent à un arrêt peuvent utiliser les mêmes places.
Pour chaque segment, soustraire la somme des quantités **confirmées** qui le
couvrent de la capacité. Le minimum sur la portion fixe sa disponibilité.

Exemple : capacité 4 sur Agadir → Marrakech → Casablanca. Deux places
Agadir → Marrakech, une Marrakech → Casablanca et une de bout en bout
laissent respectivement 1 et 2 places. Il reste 1 place de bout en bout.
Une réservation en attente ne bloque pas de siège ; une annulation libère
sa portion ; les réservations terminées restent des données historiques.
Un segment passé ou un trajet clos n’offre aucune nouvelle disponibilité.
La capacité résiduelle d’un segment futur d’un trajet en cours reste
informative, sans rouvrir la réservation. En cas de données incohérentes,
le service signale une erreur d’intégrité, sans correction automatique.

## Prix, réservation et paiement simulé

Le prix unitaire est la somme des segments contigus. Le total est ce prix
multiplié par une quantité positive, en centimes MAD entiers. 7 500 + 6 000,
pour deux places, donne 27 000 centimes. Zéro est autorisé ; les bornes
SQL et métier sont vérifiées avant multiplication. Les deux montants
persistés deviennent des instantanés.

Les demandes de réservation sont acceptées sur un trajet **publié avant
son départ initial**. Un compte ne réserve pas son propre trajet. Les
identifiants d’arrêts sont résolus depuis le trajet, jamais depuis des
positions fournies par le client. L’autorité finale est le recalcul sous
verrou ; un résultat consulté plus tôt ne réserve rien. Le service
confirme seulement après paiement simulé réussi. Le refus du simulateur
annule toute la transaction, sans attente persistante, paiement orphelin
ni verrou causé par un échec. La première confirmation verrouille
l’itinéraire pour toute sa durée de vie, même si tous les passagers annulent.

## Annulations et remboursements

**Passager** : propriétaire d’une réservation confirmée, trajet PUBLISHED
ou IN_PROGRESS, strictement avant le départ de **son arrêt d’embarquement**.
Au moins 86 400 secondes restantes : remboursement complet ; de 1 à
86 399 secondes : `intdiv(totalCentimes, 2)`. À l’heure exacte ou après :
refus. Par exemple, 10 001 centimes donnent 5 000 centimes de remboursement
partiel. Les calculs utilisent le prix historique, vérifié contre le paiement.
Un remboursement calculé à zéro ne change pas le paiement.

**Conducteur** : propriétaire du trajet, qui peut annuler un trajet publié
strictement avant le départ initial. À partir de cette heure, refus même si
le statut est encore PUBLISHED. Un brouillon sans réservation
active peut être annulé selon son cycle existant. Toutes les réservations
actives (confirmées, ou en attente héritées) sont annulées dans la même
transaction, avec remboursement intégral des paiements valides. Une
annulation passagère déjà finalisée reste inchangée. Les demandes répétées
sont refusées, sans déplacer de centimes ni modifier le motif ou la date.

À 10 h, après un départ initial à 8 h et avant un embarquement à 11 h,
une annulation à Marrakech est permise pour ce passager, sans annuler le
trajet ni autoriser une nouvelle réservation. Seule sa capacité future
est libérée ; le verrou de l’itinéraire reste posé.

## Cycle et avis

Le conducteur propriétaire publie un brouillon qui comporte un véhicule
à lui, une capacité valide, des horaires ordonnés, deux arrêts ou plus et
des segments contigus dont le prix est valide. Le départ doit être futur.
Il peut démarrer à l’heure du départ et terminer à l’arrivée finale, ou
après, si le trajet est en cours. La clôture rend terminées les réservations
confirmées et payées dans la même transaction. On suppose que ces passagers
ont effectué leur portion ; il n’y a pas de pointage. Les annulations et
les éventuelles attentes héritées ne deviennent jamais des trajets effectués.

Une fois trajet et réservation terminés, chacun des deux participants
peut déposer un avis de 1 à 5 pour l’autre. La cible est déduite de la
réservation. Un tiers, même administrateur, ne peut pas le faire. Le texte
facultatif est limité à 1 000 caractères et affiché échappé. Un auteur ne
peut donner qu’un avis par réservation ; la contrainte SQL reste la
dernière protection si une écriture contourne le service.

| Opération | Acteur |
| --- | --- |
| Consulter la disponibilité ou le prix | Lecture seule ; politique de visibilité publique à définir |
| Réserver | Compte existant, autre que le conducteur |
| Annuler une réservation | Passager titulaire |
| Publier, démarrer, terminer, annuler le trajet | Conducteur propriétaire |
| Déposer un avis | L’un des deux participants d’une réservation terminée |

Toutes les heures sont stockées en UTC à la seconde ; l’affichage utilise
Africa/Casablanca. Les services reçoivent une horloge injectable. Les futures
routes devront dériver l’acteur de la session authentifiée et non du corps de
la requête. Il n’existe ni endpoint public de mutation ni garantie
d’idempotence de la demande : une nouvelle référence aléatoire n’empêche
pas un double clic de réserver deux fois si la capacité le permet.

### Démonstration reproductible sur la base de test

```bash
php bin/phpunit --filter 'testAdjacentReservationsAndApprovedIntermediateCancellationScenario|testMutualReviewsDeriveRecipientAndProtectUniqueness'
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit tests/Integration/ConcurrentBookingTest.php
```

Voir [Transactions](TRANSACTIONS.md) pour la preuve concurrentielle et les
limites de mise à l’échelle.
