# Trace IA — Phase 7 : produit public

**Date :** 1er décembre 2026. Point de départ : `663727f`, 35 commits sur
`master`. Lecture de l’énoncé privé niveau 3 et des décisions existantes.
Le prompt original reste dans `.ai-local/phase-07-prompt.md` (ignoré).
Le checkpoint public `7bcee2a` a été conservé sans réécriture.

## Décisions et preuves

- **Porte ADR-025 avant les routes.** Le registre MySQL est verrouillé par
  clé de passager avant Trip, dans la transaction existante. Deux workers
  avec connexions distinctes ont notamment montré : le second attend
  effectivement l’insertion de la clé ; sur le même trajet il reçoit le
  même ID et un seul paiement existe ; vers un autre trajet la même clé
  est refusée. Un paiement refusé retire aussi la clé, puis le même
  identifiant peut être réutilisé. Test initial du registre et du schéma :
  25 tests, 190 assertions.
- **Parcours publics.** Tests HTTP : date d’embarquement Casablanca
  différente de la date UTC, direction, portions adjacentes, prix,
  pagination, identifiants et prix forgés, anti-CSRF, propriété,
  remplacement annulé d’un brouillon invalide, clôture, remboursement
  passager/ conducteur, note et commentaire échappé.
- **Interface.** Chrome headless, viewport mobile : accueil et formulaire
  de recherche chargés sur la base de test. Une page de sonde locale a
  exécuté le véritable script de réservation : UUID généré côté navigateur,
  même clé après rechargement, nouvelle clé après affichage du reçu.
  La réservation elle-même est vérifiée par les tests HTTP, pas par la
  sonde Chrome.
- **Données.** Nouvelle migration dans le schéma test ; développement déjà
  à jour lors de la commande de migration. Les neuf tables originales de
  développement ont conservé le même condensat et les 11 réservations.
  Aucun paquet ajouté ; la migration initiale est inchangée. Les horaires
  de tests utilisent le fuseau runtime, pas un décalage constant.

| Vérification | Résultat |
| --- | --- |
| `php bin/phpunit --filter 'PublicProductTest\|BookingIdempotencyTest'` | 10 tests, 289 assertions sur PHP 8.5.4. |
| `php bin/phpunit` | 162 tests, 13 526 assertions sur PHP 8.5.4, aucun échec ni ignoré. |
| PHP 8.2.36, image existante reconstruite à partir des couches en cache : tests produit, idempotence, schéma et authentification | 51 tests, 870 assertions ; exigences Composer et lint conteneur réussis. Suite complète non exécutée sur 8.2. |
| `composer validate --strict`, `composer audit --locked --no-interaction`, linters Symfony, validation Doctrine dev/test | Succès ; aucun avis au moment du contrôle, 16 YAML et 27 Twig valides. |
| Chrome local, `git diff --check`, examen des fichiers versionnés | Succès. |

Les limites restent explicites : pas de carte, API, paiement réel, test
de charge de production ou déploiement complet. La phase 8 n’est pas entamée.
