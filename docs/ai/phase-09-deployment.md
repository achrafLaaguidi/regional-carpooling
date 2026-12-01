# Phase 09 — Déploiement reproductible

## Périmètre et décisions

Référence : `693f18d` (184 tests, 13 699 assertions annoncés avant la
phase). Les critères du sujet ont été consultés localement ; les documents
privés et le prompt brut sont exclus de Git. L'IA a proposé et implémenté
l'image multi-stage, l'orchestration, la commande d'initialisation, le
scénario de vérification et la documentation. Choix et limites : ADR-031 à
ADR-033. Le déploiement n'installe ni CI/CD de publication d'image, ni
paiement réel, ni infrastructure cloud.

Apache/PHP 8.2 écoute sans root et ne sert que `public/`. MySQL 8.4 n'a
aucun port publié. L'initialiseur applique les migrations sous verrou MySQL,
puis réutilise le jeu de démonstration et les mécanismes de compte existants
uniquement avec opt-in et si le schéma dédié est vide. Les fichiers privés
générés sont exclus du contexte image et de Git. Aucune migration existante
n'a été modifiée.

## Vérifications exécutées

| Vérification | Résultat |
| --- | --- |
| `git archive`, `bin/setup-docker --demo`, `docker compose up --build -d --wait` dans un projet neuf | PASS : application et MySQL sains, trois migrations, 11 réservations initiales |
| `bin/smoke-docker` sur ce projet | PASS : accueil, recherche, connexions conducteur/passager/admin et espaces associés, réservation et paiement simulé, reprise idempotente, itinéraire textuel sans fournisseurs, protections HTTP et processus non root |
| Relance de l'initialiseur, contention du verrou et redémarrage de l'application/MySQL | PASS : le second initialiseur a attendu le verrou ; 11 réservations d'origine et la réservation de test sont restées inchangées |
| Démarrage neuf avec `bin/setup-docker` sans `--demo` | PASS : trois migrations, aucun utilisateur ni réservation ; aucun mot de passe de démo ou root dans le conteneur web |
| PHP 8.2.36, image cible `test`, MySQL dédié ; PHP 8.5.4, base de test locale | PASS : 185 tests et 13 706 assertions sur chaque version, sans échec ni test ignoré |
| Composer validate, check-platform-reqs et audit, linters Symfony/YAML/Twig, schémas dev/test, Compose dev et contrôle Git | PASS : aucune alerte Composer ; les 11 réservations de développement sont restées inchangées |
| Chrome en mode headless sur localhost | PASS : connexion conducteur avec cookie sécurisé |
| `mysqldump` suivi de `gzip -t` sur la base jetable | PASS pour la création et l'intégrité du fichier ; restauration NOT RUN |
| GitHub Actions sur `27ce619` | [PASS, run 46759030090](https://github.com/achrafLaaguidi/regional-carpooling/actions/runs/46759030090) : PHP 8.2/MySQL, contrôles Symfony et Docker |

Une tentative Docker avec `--env-file .env.test.local` a échoué car Docker
traitait les guillemets de la DSN comme des caractères littéraux. Le montage
en lecture seule, interprété par Symfony Dotenv, a permis l'exécution
complète ; cette commande figure dans INSTALL.md.

Les preuves de démarrage portent sur un hôte local et des volumes isolés,
pas sur une exploitation multi-hôte ni une exposition Internet. TLS est à
configurer avant toute exposition publique. Le test de dégradation
n'effectue aucun appel chez les fournisseurs cartographiques. La phase 10
n'a pas été commencée.
