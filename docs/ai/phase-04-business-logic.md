# Trace IA — Phase 4 : règles métier et transactions

**Date :** 1er décembre 2026. Le propriétaire a explicitement approuvé ADR-020 :
un passager peut annuler jusqu’au départ de son propre arrêt, même si le
trajet a déjà commencé. L’exclusion antérieure reste consignée, désormais
supersédée. Le prompt original est conservé dans `.ai-local/phase-04-prompt.md`
(ignoré) ; sa copie a été comparée à la source de la session. Les trois
documents officiels Markdown ont été relus localement et ne sont pas publiés.

## Choix et alternatives

- Réutiliser le verrou Trip de l’administration et l’extraire dans
  `TripTransaction`. Ne pas lier les décisions au contexte ORM déjà chargé :
  réinitialiser le contexte après le verrou, puis relire les dépendances.
  Les identifiants et l’horloge sont les entrées des services ; le nouveau
  contexte impose de ne pas préparer d’écritures étrangères à la transaction.
- Regrouper l’occupation des réservations confirmées par intervalle et
  parcourir les positions. Écarter un total par trajet, des compteurs par
  siège et un verrou distribué : soit le résultat serait faux sur des portions,
  soit la complexité serait inutile.
- Paiement sans réseau et sans attente durable. En cas de refus, ne conserver
  ni réservation ni paiement ni effet de verrouillage. Le refus est simulé
  par une dépendance de test, pas par de l’aléatoire en production.
- Ne pas confondre les échéances : demande de réservation avant le départ
  initial ; annulation passager avant son embarquement ; annulation conducteur
  avant le premier départ publié. Les annulations déjà finalisées restent
  intactes. Le cumul et les arrondis se calculent en centimes entiers.
- Refuser le réessai automatique et l’idempotence implicite par référence :
  ces références évitent une collision de clés, pas le rejeu d’une demande.

## Exécution observée

| Vérification | Résultat |
| --- | --- |
| Audit Git, Compose et MySQL, suite initiale | 16 commits initiaux, schémas séparés sur MySQL 8.4.13 ; défaut de session REPEATABLE READ ; **47 tests / 909 assertions**. |
| Tests de prix, capacité, frontières et annulations | Intervalles adjacents, goulot, intégrité historique, paiement refusé, remboursement exact à 24 h et arrondi inférieur ; tests sur MySQL isolé. |
| Autorisations métier sur MySQL | Propriété conducteur/passager vérifiée, pas de privilège administratif implicite ; itinéraire permanent, paiement atomique, statut intermédiaire et avis mutuels. |
| `CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit tests/Integration/ConcurrentBookingTest.php` | **2 tests, 76 assertions**. Observateur indépendant voit B dans `SELECT … FOR UPDATE` pendant la pause d’A. Même segment : commit / `insufficient_seats`, 1 réservation, 1 paiement, occupation [1,0] (0,258 s). Portions adjacentes : deux commits, 2 réservations, 2 paiements, occupation [1,1] (0,289 s). |
| Sonde d’isolation des tests concurrents | La même transaction d’A lit une mise à jour committée par une troisième connexion après sa première lecture ; variables d’isolation de session inchangées pour les deux processus. |
| `php bin/phpunit` complet | **90 tests / 1 210 assertions**, sans échec ni test ignoré. Régression EasyAdmin incluse. |
| Validation Composer et audit en ligne ; linters Symfony | Lock inchangé, exigences plateforme valides sur PHP 8.5.4, aucun avis de vulnérabilité ; conteneur, 16 YAML et 9 Twig valides. |
| Mappings, état et diff Doctrine, `information_schema` dev/test | Neuf entités, migration initiale intacte, aucune dérive, 16 FK, 11 unicités, 18 CHECK. Après tests : 0 utilisateur, trajet, réservation, paiement ou avis dans le schéma test ; comptes de démonstration et 11 réservations dev conservés. |
| Validation Mermaid | Deux séquences et le diagramme d’états de Transactions, plus l’ERD et le diagramme d’états du modèle, analysés avec succès. |

## Corrections et observations

- L’extraction de la trace par jq devait ignorer les éléments qui ne
  contiennent pas de texte. La commande a été filtrée par type et rejouée.
- La réinitialisation ORM rend les anciens objets détachés. Le formulaire
  de création d’étape transmet donc l’ID de ville et le relit une fois dans
  la transaction, au lieu de réutiliser l’objet du formulaire. Les tests
  EasyAdmin ont été rejoués sur le verrou partagé.
- La revue du prix nul a montré qu’une multiplication par zéro ne teste
  pas, à elle seule, la borne entière de la quantité. La borne SQL est
  vérifiée indépendamment et couverte en test.
- La première exécution de `EXPLAIN` via DBAL a affiché le nombre de lignes
  affectées. La commande a été rejouée avec `--force-fetch` pour lire le plan.

## Risques et suite

La convergence de deux réservations indépendantes est vérifiée, pas une
charge massive. Phase 5 : élargir les courses (réservation contre annulation,
attentes prolongées, deadlocks, relecture de seuils après contention) et la
couverture. Avant une interface publique, dériver l’acteur de sa session
et définir une vraie idempotence de demande. L’exécution native PHP 8.2
n’a pas été réalisée ; les dépendances résolues ciblent toujours ce plancher.
