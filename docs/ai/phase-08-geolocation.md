# Trace IA — Phase 8 : géocodage et cartographie

Point de départ : `8920777`, 162 tests, niveaux 1–3 validés. Énoncé niveau 4
et politiques [Nominatim](https://operations.osmfoundation.org/policies/nominatim/),
[OSRM](https://github.com/Project-OSRM/osrm-backend/wiki/Demo-server) et
[tuiles OSM](https://operations.osmfoundation.org/policies/tiles/) consultés.
Le prompt brut et les journaux restent dans `.ai-local/`, ignoré.

- Intégrations HttpClient à la demande. Le cache et le quota MySQL partagé
  évitent les rafales ; un deuxième accès concurrent a été refusé sur une
  autre connexion, puis le délai HTTP 429 a été observé. Pas de réseau
  dans les transactions ni de géocodage par la consultation d’une page.
- Les tests ont simulé coordonnées ambiguës ou incorrectes, réponses
  malformées, délais, indisponibilité, limite fournisseur, accès sans
  droit ou jeton, et changements entre le calcul et l’écriture. Le
  barème ou les coordonnées changés rendent un aperçu caduc ; les
  distances et prix publiés n’ont pas changé après les tentatives.
- **Vérification directe, une requête par fournisseur** via HttpClient
  avec la configuration démo, sur le schéma test : Nominatim a résolu
  Agadir (30.420516, −9.583853) ; OSRM a renvoyé un GeoJSON valide pour
  Agadir–Marrakech–Casablanca (490 210 m, 21 146 s ; tronçons de
  251 490 et 238 720 m). Aucune donnée de réservation envoyée.
- Chrome headless en viewport 390×844 : marqueurs et polyline Leaflet,
  contenu du popup traité comme texte et zéro tuile dans la sonde
  locale sans fond de carte. Service OSM de tuiles non sollicité par
  la sonde. JavaScript et CSS épinglés à Leaflet 1.9.4 ; empreintes de
  distribution vérifiées et licence incluse.
- Les dix tables originales du développement conservent le même
  condensat ; les 11 réservations de démonstration sont intactes.
  Seule la migration technique `Version20261201180000` a été ajoutée.

| Vérification | Résultat |
| --- | --- |
| `php bin/phpunit --filter 'MapProvidersTest\|RouteProtectionTest\|MapAccessTest'` | 22 tests, 173 assertions. |
| `php bin/phpunit` sur PHP 8.5.4 | 184 tests, 13 699 assertions, aucun échec ou ignoré. |
| PHP 8.2.36, tests cartographie, réservation idempotente et authentification | 41 tests, 448 assertions ; exigences Composer et lint conteneur réussis. Suite complète non exécutée sur 8.2. |
| `composer validate --strict`, `composer check-platform-reqs`, `composer audit --locked --no-interaction` | Succès ; aucun avis au moment du contrôle. |
| Linters Symfony dev/test, 16 YAML, 30 Twig ; schémas Doctrine dev/test | Succès. |

Les services démo n’offrent pas de SLA ; une route effacée du cache
nécessite un nouvel aperçu. Pas de livraison Docker, CI ou paiement
réel en phase 8. La phase 9 n’a pas été entamée.
