# Trace IA — Phase 6 : comptes publics

**Date :** 1er décembre 2026. Point de départ : `4d824f2`, 31 commits
sur `master`, sans divergence. Lecture des exigences niveau 3, des ADR,
du pare-feu EasyAdmin et des formulaires existants. Le prompt d'origine a
été archivé localement dans `.ai-local/phase-06-prompt.md`, exclu de Git.

- Choix : deux contextes de sécurité avec le même fournisseur Doctrine,
  un formulaire de profil limité aux noms, aucune liaison directe d'un
  formulaire public à l'entité. Pas de redirection choisie par le client
  ni de rôle conducteur/passager attribué par le formulaire. Consentement
  CSRF distinct, limitation des tentatives, migration et invalidation de
  session ; pas de hash complet dans le jeton de session.
- Doublon concurrent : un processus insère un compte non committé ;
  une autre connexion MySQL, dans un autre processus PHP, attend sur
  l'index unique pour l'adresse normalisée. Après commit du premier,
  le second obtient un doublon et une seule ligne subsiste. Le test HTTP
  vérifie que réussite et doublon ont le même résultat public et que
  le compte existant n'est pas modifié.
- La première sonde de l'accueil utilisait un ancien cache de routes
  local. Après `cache:clear --env=test`, les quatre routes ont été
  vérifiées avec `debug:router` et l'accueil a passé. Aucun défaut
  du moteur métier préexistant n'a été confirmé.
- Pas de changement de schéma, de dépendances ou de règles métier.
  Le condensat du dump de développement est inchangé ; les onze
  réservations de démonstration sont toujours présentes. Les tests
  ont utilisé le compte et le schéma MySQL dédiés.
- Restent hors périmètre : vérification d'adresse, récupération de
  mot de passe et écrans métier de phase 7. L'ADR-025 demeure obligatoire
  avant une mutation publique de réservation.

| Commandes exécutées | Observation |
| --- | --- |
| `php bin/phpunit --filter 'PublicAuthenticationTest\|ConcurrentRegistrationTest\|CreateMemberCommandTest'` | PHP 8.5.4 : 17 tests, 190 assertions. |
| `php bin/phpunit` | PHP 8.5.4 : 152 tests, 13 225 assertions, aucun échec ni ignoré. |
| PHP 8.2.36 dans l'image reconstruite à partir des couches en cache : `composer check-platform-reqs --lock`, `lint:container --env=test` et PHPUnit ciblé (comptes publics, course, commandes, accueil et administration) | 33 tests, 797 assertions, aucun échec ni ignoré. Suite complète non relancée sur 8.2. |
| `composer validate --strict` et `composer audit --locked --no-interaction` | Valide ; aucun avis de sécurité au moment du contrôle. |
| `lint:container` (dev/test), `lint:yaml config/`, `lint:twig templates/`, `doctrine:schema:validate` (dev/test), `git diff --check` | Tous réussis ; 16 YAML et 13 Twig valides, les deux schémas correspondent au mapping. |
