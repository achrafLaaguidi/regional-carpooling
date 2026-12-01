# Validation interne du niveau 2 — phase 5

**Date :** 1er décembre 2026. **Décision : niveau 2 terminé et validé en
interne.** Ce résultat n'est ni une note ni une évaluation officielle EMC.
Aucun défaut critique ou élevé n'a été observé dans le périmètre exécuté.
La phase 6 n'a pas été entamée.

## Exigences officielles et traçabilité

Les originaux Markdown privés (README, `00-demarche` et
`sujet-3-covoiturage`) ont été relus. Le paiement simulé relève du besoin
général ; les scénarios de contention étendus, l'idempotence et la matrice
de runtimes sont des mesures du projet, pas des exigences EMC distinctes.

| Besoin du sujet 3 | Preuve automatisée exécutée | Conclusion |
| --- | --- | --- |
| Disponibilité juste sur une portion | `CapacityOracleTest::testExhaustivePairsOnTwoAndThreeStops`, `AvailabilityOracleTest::testSeededMySqlPortionsAgainstIndependentSeatEnumeration`, `TransactionalBookingTest::testHistoricalOvercapacityBlocksReservationsEvenOnAnotherPortion` | Conforme sur les cas évalués ; les portions contiguës réutilisent les sièges, la surréservation historique interdit une nouvelle confirmation. |
| Pas de surréservation simultanée | `ConcurrentBookingTest::testIndependentWorkersSerializeAvailability`, `BookingStressTest::testConcurrentBookingsHaveConsistentCommittedPayments` et `::testTenSeededRoundsOfSixWorkers` | Aucune occupation au-delà de la capacité dans les écritures committées observées. |
| Annulations distinctes passager/conducteur | `TransactionalCancellationTest::testBoardingBoundaryAndDelayedPublishedStatus`, `::testDriverRefundsActiveRowsButNeverReopensFinalizedCancellation`, `WorkflowRaceTest::testPassengerVersusDriverCancellation`, `DatabaseContentionTest::testDecisionUsesTimeAfterTripLock` | ADR-020 vérifiée : échéances et montants distincts, tranche à 24 h, historique préservé. |
| Avis seulement après trajet effectué | `TripLifecycleReviewTest::testMutualReviewsDeriveRecipientAndProtectUniqueness`, `WorkflowRaceTest::testCompletionRaces`, `::testDuplicateReviewAndOppositeDirection`, `BusinessHardeningTest::testReviewRecipientCannotBeReplacedByAnUnrelatedUser` | Trajet **et** réservation terminés, deux participants, un avis par auteur. |
| Tests automatisés des règles | Suite PHPUnit complète sur PHP 8.5.4 puis PHP 8.2.36 | 135 tests sur chacun, zéro échec, zéro ignoré. |
| Paiement simulé (besoin transversal) | `TransactionalBookingTest::testSimulatedPaymentFailureRollsBackEvenAnExecutedTestProbe`, `TransactionalCancellationTest::testDriverCancellationRollsBackWhenSecondPaymentIsInconsistent`, `BusinessHardeningTest::testPaymentAndFullCancellationAtSupportedPriceBounds` | Confirmation et paiement atomiques, refus sans place consommée, remboursement et historique cohérents. |

## Méthode, oracle et concurrence

Référence reproduite avant modification sur `master` propre : **23 commits**,
tête `c0ffa3b` identique à l'origine ; **90 tests / 1 210 assertions**. Les
deux courses d'origine, exécutées séparément (**76 assertions**), prouvent
une attente du verrou MySQL et une lecture READ COMMITTED à l'intérieur de
la transaction. L'isolation par défaut et de session reste REPEATABLE READ.

L'oracle de test énumère les sièges sur chaque segment et prend le minimum
du restant. Il n'utilise ni le balayage par départs/arrivées du moteur ni
l'agrégation de son repository pour produire les résultats attendus.
**2 040** paires exhaustives (2–3 arrêts, capacité 1–8), avec inversion de
l'ordre et vérification de l'effet de l'ajout d'une réservation ; les cas
de surcapacité doivent lever une erreur, pas exposer un nombre négatif.
Graine **20261201** : **40** trajets de 2 à 6 arrêts, **400** lignes générées
(confirmées payées, en attente et annulées), **280** portions vérifiées
pour la lecture et le calcul sous-jacent à la confirmation. Les réservations
terminées sont vérifiées séparément sur une clôture réelle. Les tests
d'intégration existants couvrent intervalles invalides, arrêts étrangers
et surcapacité hors de la portion demandée.

Les workers réutilisent un lanceur PHP à durée bornée, chacun avec son
processus, sa connexion et son EntityManager. Les départs sont libérés
par pipe ; pour les courses ordonnées, l'observateur attend le SQL bloqué
dans `SHOW FULL PROCESSLIST` avant de libérer le premier détenteur.
Les résultats se lisent sur les écritures committées, via une autre connexion.

| Course de réservation dédiée | Observé sur PHP 8.5.4 (suite finale) |
| --- | --- |
| 8 demandes, capacité 3 | 3 confirmations / paiements, 5 refus, occupation [3,0]. |
| Quantités 3 et 2, capacité 4 | 1 confirmation / paiement, 1 refus ; occupation [2,0] dans cette exécution, ordre non imposé. |
| Agadir–Marrakech et Marrakech–Casablanca, capacité 1 | 2 confirmations / paiements, occupation [1,1]. |
| Portions imbriquées et chevauchantes, 4 arrêts | 2 confirmations / paiements, 2 refus, occupation [1,3,1] sur cette exécution. |
| Deux trajets indépendants | Le second committe avant libération du premier ; pas de verrou global constaté. |

Stress dédié : `CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit --group stress`,
graine **20261205**, **10 tours × 6 workers = 60 demandes**, **29** confirmations,
**31** refus de capacité, **0** conflit temporaire, **0** échec inattendu,
**0** anomalie d'intégrité, **6,455 s** mesurées pour les tours (6,584 s par
PHPUnit). L'ordre des workers varie : la suite complète PHP 8.5 a observé
30/30, et PHP 8.2 29/31 ; les invariants restent identiques. Aucun résultat
n'est un indicateur de débit de production.

## Courses entre annulations, cycle de vie et administration

- `WorkflowRaceTest::testBookingVersusDriverCancellation` : réservation
  d'abord → 7 500 centimes remboursés, une ligne annulée, verrou permanent ;
  conducteur d'abord → aucune réservation ni paiement ultérieur.
- `WorkflowRaceTest::testPassengerVersusDriverCancellation` et
  `::testDuplicateCancellations` : sur 7 501 centimes, passager d'abord
  → 3 750 centimes conservés ; conducteur d'abord → 7 501 centimes.
  Pas de second remboursement, motif et timestamp du premier conservés.
- `WorkflowRaceTest::testBookingOrDriverCancellationVersusTripStart` et
  `::testCompletionRaces` : deux ordres au départ, annulation intermédiaire
  face à la clôture, avis en attente du commit de clôture, et refus de
  seconde clôture. Annulation conservée après achèvement ; pas de réouverture
  ni de mutation du paiement d'une réservation terminée.
- `WorkflowRaceTest::testDraftModificationVersusPublication` : capacité
  modifiée seulement si le brouillon gagne ; une mutation de prix attend la
  première réservation et est refusée. Les tests HTTP
  `AdminManagementTest::testStaleItineraryFormCannotChangePriceAfterFirstBooking`
  et `::testStaleDeleteFormCannotRemoveCityReferencedByNewBooking` vérifient
  les formulaires déjà ouverts (403 et 422). `WorkflowRaceTest::testConcurrentDeleteCannotRemoveANewlyReferencedCity`
  vérifie séparément le créneau entre lecture et suppression : le
  contrôleur n'est pas instrumenté et le moteur MySQL refuse réellement
  le DELETE, code 1451, après commit de la nouvelle référence.

## Contention, intégrité financière et autorisation

Les tests `DatabaseContentionTest::testRealReservationLockTimeoutRollsBackAndRecovers`
et `::testRealDeadlockInsidePaymentSimulationRollsBackAndRecovers` ont levé
respectivement `LockWaitTimeoutException` (2 s de session) et
`DeadlockException` DBAL. Les deux passent par une réservation réelle et
`TripTransaction` ; pas de réservation, paiement ni verrou permanent
partiel, pas de réessai automatique, nouvelle réservation réussie dans un
contexte neuf. La sonde SQL du simulateur est annulée dans le deadlock.
Les quatre jeux d'horloge montrent la décision après acquisition, dont
l'embarquement intermédiaire et le passage de 86 400 à 86 399 s.
Voir [Transactions](TRANSACTIONS.md) pour le montage et ses limites.

`BusinessHardeningTest` et les tests P4 vérifient le prix gratuit, le
centime minimal, 100 000 000 centimes, le produit hors borne sans paiement,
le prix négatif, un demi-remboursement impair, le remboursement nul, des
états financiers impossibles et un paiement incohérent. Un refus simulé
annule une vraie écriture témoin. Une annulation conducteur avec un paiement
manquant est refusée sans modifier l'historique du premier passager.

`BusinessHardeningTest::testUnrelatedAdministratorAndUnknownIdsCannotMutateBusinessState`,
`TransactionalBookingTest::testBadActorQuantityAndEndpointsAreRejected` et
`TripLifecycleReviewTest` vérifient les acteurs, la propriété, les transitions
et les arrêts, y compris le rôle administrateur sans dérogation métier. Les
services ne prennent ni montant de réservation, ni remboursement, ni
destinataire fourni par le client. Les requêtes applicatives relues utilisent
des paramètres/associations Doctrine ; les erreurs métier utilisent un code
stable, pas le texte SQL. Les contrôles EasyAdmin existants (login, CSRF,
limitation, accès et rendu échappé) ont été rejoués.

`DatabaseIntegrityAuditTest::testReadOnlyIntegrityAuditOfIsolatedDemonstrationData`
exécute neuf contrôles SQL de lecture sur la copie fictive isolée
(11 réservations, 11 paiements, 2 avis) : frontières, contiguïté, capacité,
paiements, annulations, achèvement, avis, verrou historique. Zéro anomalie.
La fixture est annulée après audit. Les deux schémas conservent 16 FK
restrictives, 11 UNIQUE et 18 CHECK ; seule la migration
`Version20261130233548` est appliquée. Les neuf tables métier du schéma de
test sont vides après exécution. Empreinte du dump des données de
développement identique avant/après, et toujours 11 réservations de démo.

## Exécutions observées et reproduction

| Vérification | Résultat |
| --- | --- |
| Baseline PHP 8.5.4 | 90 tests, 1 210 assertions ; courses d'origine isolées : 2 tests, 76 assertions. |
| Suite finale PHP 8.5.4 | **135 tests, 13 034 assertions**, 0 échec, 0 ignoré, 32,269 s. |
| Suite finale PHP 8.2.36 en conteneur | **135 tests, 13 033 assertions**, 0 échec, 0 ignoré, 36,069 s ; vérification de la version des workers ajoutés. |
| Concurrence hors groupe stress | 31 tests, 1 611 assertions ; stress dédié séparé : 1 test, 1 206 assertions. |
| Régression EasyAdmin (ciblée sur les deux runtimes) | 14 tests, 590 assertions, aucun échec. |
| Composer, Symfony et Doctrine | Validation stricte, exigences plateforme, audit verrouillé sans avis au moment du test, lint conteneur dev/test, 16 YAML et 9 Twig valides, mappings et schémas dev/test valides. |
| Couverture de code | **NON EXÉCUTÉE** ; pas de pilote Xdebug/PCOV disponible. |

Exécuter exclusivement sur le schéma de test dédié et vide ; ne pas
lancer deux suites PHPUnit MySQL simultanément sur ce même schéma.

```bash
php bin/phpunit
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit --group concurrency --exclude-group stress
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit --group stress
php bin/phpunit tests/Integration/DatabaseIntegrityAuditTest.php
php bin/phpunit tests/Functional/Admin
composer validate --strict
composer check-platform-reqs
composer audit --locked --no-interaction
php bin/console doctrine:schema:validate --env=test
```

PHP 8.2 : image temporaire dérivée de `php:8.2-cli` avec `pdo_mysql` et
`intl` (compilé avec `libicu-dev`), Composer 2.11.3 issu de `composer:2`,
même `composer.lock` et répertoire `vendor`. Sous Linux, lancer la suite
dans le conteneur avec le projet monté et `--network host` pour joindre
MySQL local ; les testeurs vérifient le compte et le schéma avant écriture.
Les workers sont lancés via `PHP_BINARY`, pas le PHP de l'hôte. Les images
et conteneurs temporaires nommés ont été retirés après validation.

## Défaut corrigé, limites et suite

**P5-01 — Moyen, prérequis Intl non déclaré.** Sur PHP 8.2 sans Intl,
Composer acceptait la plateforme, mais trois tests HTTP EasyAdmin ont
échoué : `testProfileUpdatesOnlyNamedFieldsAndNeverRendersHash`,
`testAdminCanReadAllEntitiesAndDatabaseMetrics`, `testReviewCommentIsShownAsText`.
Le configurateur EasyAdmin de champs date exige l'extension native, qui
était seulement recommandée dans le guide. Déclaration dans Composer et
dans le guide ; mise à jour du hash et de la section plateforme du lock
sans changement des versions verrouillées. Contrôle négatif :
`composer check-platform-reqs --lock` sans Intl échoue désormais (code 2).
Contrôle positif : régression HTTP et suite complète PHP 8.2 avec Intl
réussies. Aucun changement de schéma, de règle métier ou de protocole
transactionnel.

**Idempotence non implémentée.**
`BusinessHardeningTest::testIdenticalServiceCallsAreDistinctBookingsWhenCapacityPermits`
montre deux appels identiques donnant deux réservations payées lorsque
la capacité le permet, puis un refus de capacité au troisième appel.
La proposition [ADR-025](DECISIONS.md#adr-025--idempotence-avant-réservation-publique)
est un **prérequis de phase 7**, pas une garantie de ce moteur.

Non exécutés : deadlock spécifiquement au flush/commit, couverture et
essais multi-instance/charge de production. La phase 6 est **prête avec
limites** : développement de l'authentification et de l'autorisation
publiques possible ; aucune mutation publique de réservation avant la
mise en œuvre de l'idempotence et des contrôles côté serveur.
