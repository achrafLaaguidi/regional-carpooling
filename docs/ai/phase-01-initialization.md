# Trace IA — Phase 1 : initialisation

**Date :** 30 novembre 2026.
**Source :** brief utilisateur « Phase 1: Project Initialization ». Le prompt
original est conservé sans modification dans le fichier local ignoré
`.ai-local/phase-01-prompt.md`, extrait de cette session uniquement. Aucun
document privé, secret ou transcript brut n'est destiné au dépôt.

## Décisions et contributions

- **Brief utilisateur :** Symfony 7.4, MySQL 8, monolithe modulaire, page Twig et
  test fonctionnel ; aucun développement métier.
- **Apport IA :** installation du runtime PHP 8.5 en espace temporaire sans
  sudo, résolution Composer pour PHP 8.2, paquets ciblés plutôt que le pack
  web complet, instance MySQL 8.4 jetable liée à localhost, DSN de test distinct.
- **Validation :** les résultats ci-dessous ont été observés pendant
  l'exécution. Les règles métier et les contraintes du sujet n'ont pas été
  validées par un humain dans cette phase.

## Commandes et résultats observés

| Vérification | Résultat |
| --- | --- |
| Inventaire local, `find`, `git status --short --branch`, `git remote` | Dépôt existant sans commit sur `master`. Aucun des trois documents officiels localisé. |
| `gh repo view`, `git ls-remote` | Dépôt public accessible, permission admin, aucun historique distant avant publication. |
| `apt-get download`, `dpkg-deb -x`, vérification SHA-256 Composer | PHP 8.5.4 et Composer 2.11.3 exécutés depuis `/tmp`, avec les extensions contrôlées via `php -m`. |
| `composer create-project symfony/skeleton:7.4.*`, `composer require --no-update`, `composer update` | Squelette puis paquets ciblés installés. Symfony Kernel 7.4.25 ; FrameworkBundle 7.4.24. |
| `composer install`, `composer validate --strict`, `composer check-platform-reqs` | Lock cohérent ; contraintes vérifiées sur le runtime utilisé. |
| `php bin/console about`, linters, `debug:router` | Conteneur et configurations valides ; route `GET /` ; debug faux en prod. |
| Serveur PHP temporaire avec `APP_ENV=prod`, requête `curl` | HTTP 200, titre attendu. Serveur arrêté après le contrôle. |
| `php bin/phpunit` et rejeu avec `APP_ENV=prod` et un `DATABASE_URL` volontairement invalide | 1 test, 3 assertions, succès dans les deux cas après correction. Inspection des paramètres DBAL en test : DSN de test séparé, aucune connexion. |
| `dbal:run-sql` avec `SELECT VERSION()` et lecture des paramètres serveur ; `doctrine:migrations:status` | MySQL 8.4.13, `utf8mb4`, InnoDB, compte dédié confirmé ; 0 migration disponible ou exécutée. |
| `composer audit --locked --no-interaction` (en ligne) | Aucun avis de vulnérabilité rapporté ; code 0. |
| Revue de l'index et `git check-ignore` | Lock suivi ; secrets locaux, caches et trace brute exclus ; aucun motif connu de token ou clé détecté. |
| Arrêt et inspection du conteneur de validation | Conteneur et volume temporaire supprimés ; DSN et identifiants temporaires retirés. |

## Corrections et limites

- L'exécution PHP locale a d'abord échoué faute de `libargon2.so.1`.
  La bibliothèque Ubuntu a été extraite dans le même environnement isolé.
- La première installation Composer a expiré sur Packagist. Elle a été
  rejouée en IPv4, sans désactiver TLS ni les contrôles de Composer. Un audit
  initial depuis le sandbox n'a pu joindre Packagist ; le contrôle final a
  été exécuté en ligne. Le test DBAL a été rejoué hors sandbox pour accéder
  au port localhost du conteneur.
- La recette Doctrine proposait PostgreSQL et un suffixe de base en test ;
  remplacement par MySQL et une URL de test indépendante. Aucune migration
  vide n'a été créée.
- Le premier rejeu de PHPUnit avec `APP_ENV=prod` a échoué : la recette
  forçait seulement `$_SERVER`, alors que Symfony consulte aussi `$_ENV`.
  La configuration force désormais les deux et le rejeu est passé.
- Pas de déploiement ni de validation des cinq niveaux. Les documents sources
  restent absents ; la base de développement devra être provisionnée pour la
  reprise du travail sur Doctrine.
