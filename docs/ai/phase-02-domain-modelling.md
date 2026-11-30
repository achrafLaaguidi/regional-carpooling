# Trace IA — Phase 2 : modèle et fondation MySQL

**Date :** 30 novembre 2026. Le prompt utilisateur exact est conservé
localement dans `.ai-local/phase-02-prompt.md` (ignoré). Les trois énoncés
Markdown ont été lus dans le répertoire privé du challenge ; les PDF
n'étaient pas présents. Aucun document source ou journal brut n'est publié.

## Périmètre et décisions

- Demande utilisateur : phase 2 uniquement, cinq politiques de travail,
  sauvegarde de l'historique et autorisation des commandes nécessaires.
  Aucun changement de règle approuvé séparément ; le périmètre exclut les
  workflows transactionnels, l'authentification et le back-office.
- Proposition mise en œuvre : neuf entités, segments explicites, références
  publiques, instantanés de montants, UTC et états bornés. Le verrou de
  l'itinéraire est conservé après la première confirmation.
- Alternatives écartées : stock mutable global (incorrect pour les portions),
  siège numéroté (surmodélisation), SQLite (ne valide pas MySQL), deux serveurs
  permanents (permissions séparées suffisantes), FK composites redondantes
  avec les associations (complexité de mapping). Les risques de SQL direct
  sont documentés ; l'ORM ne crée pas la protection contre la concurrence.
- La migration Doctrine a été revue : six index simples déjà couverts par
  des préfixes composites ont été retirés du SQL physique ; dix-huit CHECK
  nommés ont été ajoutés. Le comparateur n'a ensuite montré aucune dérive.

## Contrôles observés

| Commandes et contrôles | Résultats |
| --- | --- |
| Inventaire, `git status`, historique, PHP/Composer, `php bin/phpunit` avant modification | Quatre commits de référence présents ; modification utilisateur de `.gitignore` conservée ; PHP 8.5.4 / Composer 2.11.3 ; 1 test, 3 assertions. |
| `docker compose -f compose.dev.yaml config -q`, `up -d --wait`, `restart mysql`, requêtes DBAL | MySQL 8.4.13, InnoDB, utf8mb4 ; les comptes distincts accèdent à leur base. Le compte test reçoit l'erreur MySQL 1142 pour un INSERT dans le schéma dev. Une ligne témoin a survécu à un redémarrage normal, puis a été retirée. |
| `doctrine:mapping:info`, `doctrine:schema:validate --skip-sync` | Neuf entités correctement mappées avant génération. |
| `doctrine:migrations:diff`, `doctrine:migrations:migrate` dev et test | Migration `Version20261130233548` exécutée sur les deux schémas initialement vides ; une migration chacun. |
| `doctrine:schema:validate`, `doctrine:migrations:status`, nouveau `diff`, métadonnées MySQL | Schémas en phase ; aucune nouvelle migration proposée ; 9 tables InnoDB, 16 FK, 11 unicités et 18 CHECK. |
| `composer require --dev doctrine/doctrine-fixtures-bundle`, `composer audit --locked --no-interaction`, contrôle de plateforme | Deux dépendances ajoutées, aucune dépendance existante mise à jour ; audit en ligne sans avis. Le démarrage prod sans dépendances de développement a été vérifié dans une copie temporaire. |
| `php bin/phpunit` | 34 tests, 335 assertions sous PHP 8.5.4 ; transaction annulée après chaque test MySQL, zéro utilisateur résiduel dans le schéma test. |
| `doctrine:fixtures:load --append --group=DemoFixtures --no-interaction` et comptages DBAL | 8 utilisateurs, 8 villes, 4 véhicules, 8 trajets, 20 arrêts, 12 segments, 11 réservations et paiements, 2 avis. Second chargement refusé ; comptages inchangés. |
| `mermaid.parse()` dans un environnement npm temporaire | Les diagrammes ER et d'états ont été analysés avec succès, sans dépendance JS ajoutée au projet. |

## Corrections

1. Le téléchargement du tag MySQL a expiré. Réutilisation du digest vérifié
   en phase 1. L'initialisation a ensuite échoué sur un REVOKE superflu : le
   compte de l'image disposait déjà de l'octroi attendu. Retrait du REVOKE,
   finalisation du seul compte test via le socket explicite, sans supprimer le
   volume. Le test d'écriture interdite et le redémarrage ont alors réussi.
2. Dans le premier test d'introspection ORM, la table de suivi des migrations
   apparaissait dans le diff, car le filtre Doctrine Migrations est activé par
   un événement console. Le test utilise maintenant la vraie application
   console et inspecte séparément les CHECK dans MySQL.
3. La première assertion horaire présumait un décalage fixe pour Casablanca.
   Elle compare maintenant l'instant issu de la base de fuseaux avec l'instant
   UTC relu, sans supposer de décalage. Les fixtures chargent un jeu de dates
   fixes dans les tests et relatif au jour dans la démonstration.
4. L'installation des fixtures ajoutait une classe exemple vide ; elle a
   été retirée. La vraie fixture est câblée uniquement en dev/test, de sorte
   que le conteneur Symfony de production n'a pas besoin de son bundle.
5. Une construction Docker de validation PHP 8.2 a dépassé son délai. Aucun
   résultat n'est revendiqué sur PHP 8.2 ; le lock cible toujours ce plancher
   et aucune syntaxe postérieure à PHP 8.2 n'a été introduite.

## Limites conservées

Les CHECK ne remplacent pas les règles inter-entités ni le verrou InnoDB
de confirmation. La concurrence, l'autorisation et les workflows restent
différés. Les comptes, immatriculations, distances et coordonnées de
démonstration ne sont pas des données personnelles ou des résultats d'API.
Le niveau 1 n'est pas terminé avant le back-office.
