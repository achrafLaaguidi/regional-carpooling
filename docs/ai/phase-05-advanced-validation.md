# Trace IA — Phase 5 : validation avancée

**Date :** 1er décembre 2026. Objectif : refaire la référence avant de
vérifier les invariants du moteur niveau 2, sans commencer la phase 6.
Le prompt original a été extrait de la session courante dans
`.ai-local/phase-05-prompt.md`, ignoré par Git ; les trois documents
officiels Markdown restent dans le répertoire privé exclu.

## Stratégie proposée et vérifications

- Utiliser l'oracle le plus simple possible (énumération des sièges par
  segment), séparé du balayage et de la requête SQL du moteur. Combiner des
  petits cas exhaustifs (2 040) et des jeux MySQL seedés (20261201, 280
  portions).
- Ne pas simuler la concurrence par des appels séquentiels. Barrières par
  pipe, requête d'attente observable dans MySQL, connexions et
  EntityManagers distincts ; comparer l'état committé indépendamment.
  Tester les deux ordres des annulations et l'absence de verrou global.
- Forcer un vrai timeout et un vrai deadlock sans action en production :
  délai de session restauré ; cycle de deux lignes dans un simulateur
  de test ; aucune modification du code métier pour injecter une panne.
  Rejouer une opération dans un nouveau contexte seulement après avoir
  vérifié le rollback, sans réessai caché du service.
- Préserver les décisions humaines déjà approuvées : ADR-020, phase 5
  sans routes publiques, réservations volontairement distinctes possibles.
  Ne pas introduire le stockage d'idempotence avant la phase prévue.

## Commandes réellement exécutées (extraits)

- Git : `git status -sb`, `git log --oneline`, `git ls-remote origin refs/heads/master`,
  `git diff --check`, commits ciblés et push normal.
- PHPUnit : `php bin/phpunit` avant et après ; `CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit tests/Integration/ConcurrentBookingTest.php`,
  `php bin/phpunit tests/Integration/WorkflowRaceTest.php`,
  `php bin/phpunit tests/Integration/DatabaseContentionTest.php`,
  `php bin/phpunit --group concurrency --exclude-group stress`,
  `php bin/phpunit --group stress`, `php bin/phpunit tests/Functional/Admin`.
  Le binaire PHP 8.5.4 local existant a été utilisé ; PHP 8.2.36 a été
  exécuté dans un conteneur temporaire, y compris les workers et l'admin.
- Composer : `validate --strict`, `check-platform-reqs`,
  `check-platform-reqs --lock`, `audit --locked --no-interaction` et
  `update --lock --no-install --no-scripts --no-interaction` pour le
  correctif Intl sans mise à jour des paquets.
- Symfony/Doctrine : `lint:container` (dev/test), `lint:yaml config/`,
  `lint:twig templates/`, `doctrine:mapping:info`,
  `doctrine:schema:validate` et `doctrine:migrations:status` (dev/test).
  Métadonnées MySQL lues sur comptes distincts ; seul un condensat du
  dump ordonné des données de développement a été conservé localement.

Référence : 90 tests, 1 210 assertions. Final : 135 tests, 13 034
assertions sur PHP 8.5.4 ; 135 tests, 13 033 assertions sur PHP 8.2.36.
Stress dédié : 60 opérations, 29 confirmations, 31 refus attendus,
aucun conflit temporaire ni anomalie. Voir le
[rapport](../VALIDATION_NIVEAU_2.md) pour les points de preuve précis.

## Corrections et enseignements

- **P5-01 :** PHP 8.2 sans Intl satisfaisait les exigences Composer
  initiales mais déclenchait trois erreurs HTTP EasyAdmin. Correction
  du manifeste et du guide, puis vérifications de plateforme négative
  et positive. Ce défaut confirme qu'une résolution de dépendances
  n'est pas une preuve de compatibilité d'exécution.
- Les premières sondes ont également révélé des erreurs de **montage de
  test**, pas des défauts métier : un slug de fixture accentué, un
  `SET SESSION` non compatible avec le paramètre préparé natif et une
  horloge de réservation antérieure à sa publication dans une course.
  Fixtures, syntaxe de session (entier contrôlé) et chronologie ont été
  corrigées avant de compter des preuves.
- Approches écartées : SQLite à la place de MySQL, délais réels longs,
  confirmation de concurrence par ordre des logs seul, option Composer
  ignorant les extensions, changements d'isolation globale et purge
  de la base de développement. L'audit de fixtures ne répare aucune ligne.
- Limites : pas de couverture instrumentée, pas de deadlock précisément
  dans le flush/commit, pas de chiffres de capacité de production, et
  pas de garantie d'idempotence des demandes. La phase 7 conserve ce
  prérequis avant toute mutation publique de réservation.
