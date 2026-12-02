# Trace IA — Phase 10 : audit final

**Date :** 2 décembre 2026. **Outil :** Codex. **Point de départ :**
`b2a47354f733f657f4cbd020782cdfab6d305545`.

## Assistance et décisions

L’assistant a rapproché les trois énoncés locaux du code, des tests et du
journal des décisions. Il a comparé l’historique des deux composants
Twig avec leurs appels actuels, puis corrigé les deux fiches qui
transmettaient encore un chemin au lieu d’une route et de paramètres.
Les sept états vides ont conservé leur présentation ; les boutons
d’action appartiennent aux pages, pas à ces appels au composant.

La règle Twig a été renforcée en testant des appels de route, un asset
constant et des valeurs dynamiques non approuvées. La CI teste la règle
et conserve le SBOM en tant qu’artefact. Aucune règle métier, dépendance
ou architecture applicative n’a été modifiée.

## Erreurs et corrections

- Premier scénario de test Semgrep : les annotations avec une fin de
  commentaire Twig ont été interprétées comme partie de l’identifiant.
  Le test est devenu concluant avec des annotations de test sur une
  ligne, puis le scan a été relancé sur les sources.
- Premier essai de double exécution en parallèle : les deux versions PHP
  ont partagé un schéma jetable et les nettoyages de données se sont
  croisés. Les sorties sont écartées. Chaque version a ensuite reçu son
  propre conteneur MySQL et son propre compte, vérifié avant migration.
- Le pilote Chromium Snap n’a pas établi la session initiale. Le
  ChromeDriver local associé à Chrome 158 a permis d’exécuter le parcours
  desktop/mobile. Les valeurs de connexion n’ont pas été imprimées.

## Vérifications et limites

- PHP 8.2.36 : 186 tests, 13 753 assertions. PHP 8.5.4 : 186 tests,
  13 754 assertions. Migrations, schéma et lints validés séparément.
- Image publique tirée par digest et testée sur un projet jetable ;
  restauration sur un autre volume. Aucun environnement de développement
  ou de production utilisé pour les écritures de vérification.
- Géocodage live : première demande indisponible ; la relance espacée a
  rendu un HTTP 200. Le navigateur a lu la page avant la réponse : le
  journal HTTP et la présence des coordonnées en base ont permis de
  conclure. Le calcul OSRM a affiché le prix suggéré et le tracé Leaflet.
- [Audit et preuves](../AUDIT-FINAL.md), y compris les vérifications
  non exécutées et le PDF encore requis. Cette trace publique ne remplace
  pas une archive d’export IA. Les logs privés, secrets et dumps ne sont
  pas copiés dans le dépôt.
