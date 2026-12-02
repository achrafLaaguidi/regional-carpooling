# Plateforme de covoiturage régional

**Challenge EMC PFE — sujet 3 : Plateforme de covoiturage régional**

La plateforme facilite les déplacements entre des villes marocaines comme
Agadir, Marrakech, Essaouira et Casablanca. Les conducteurs publient des
trajets avec étapes ; les passagers recherchent et réservent une portion.

## État du projet

Les cinq niveaux sont implémentés. Le [rapport d’audit final](docs/AUDIT-FINAL.md)
distingue les contrôles exécutés, leurs limites et les livrables encore à
joindre. Ce n’est pas une validation officielle d’EMC. Les énoncés du challenge
ont été consultés localement et ne sont pas versionnés.

| Niveau officiel | Fonctionnalités livrées |
| --- | --- |
| 1 — Modéliser | Schéma MySQL, migrations, jeu de démonstration et back-office EasyAdmin sur `/admin`. |
| 2 — Faire respecter les règles | Réservations par segment, concurrence, paiement simulé, annulations et avis. Voir les [preuves et limites](docs/VALIDATION_NIVEAU_2.md). |
| 3 — En faire un produit | Compte commun conducteur/passager, recherche, réservation, tableaux de bord et profils publics. |
| 4 — S’ouvrir au monde | Géocodage Nominatim, routage OSRM, suggestion de prix et carte Leaflet. Parcours métier maintenus en cas de panne réseau. |
| 5 — Livrer | Déploiement Compose avec migrations et démonstration en option, persistance et [procédure d’installation](INSTALL.md). |

## Technologies

- **Pile demandée :** PHP ≥ 8.2, Symfony 7.4, MySQL 8, Doctrine ORM et Migrations,
  Git et dépôt GitHub public.
- **Dans le socle :** Twig, composants Symfony Form, Validator et Security,
  Tailwind CSS v4, PHPUnit, Symfony BrowserKit, HttpClient, Leaflet et EasyAdmin ; authentifications publique et administrative séparées.
- **Déploiement :** Docker Compose pour l’exécution locale et GitHub Actions pour la validation et la publication.

## Démarrage rapide avec Docker

```bash
bin/setup-docker --demo
docker compose up --build -d --wait
```

Ouvrir **http://localhost:8080/**. Le générateur conserve les identifiants
dans `.docker-local/` sans les afficher ni les versionner. Pour un mode
sans comptes de démonstration, utiliser `bin/setup-docker` sans option
dans une copie neuve. Voir [INSTALL.md](INSTALL.md) pour les identifiants
locaux, ports, migrations, tests, sauvegarde, restauration et dépannage.

Alternative sans build : utiliser [l’image du registre Docker Hub](https://hub.docker.com/r/achraflaaguidi/regional-carpooling)
avec [Compose de publication](INSTALL.md#démarrage-depuis-docker-hub-sans-build).
Le [workflow GitHub Actions](.github/workflows/ci.yaml) exécute PHPUnit
sur PHP 8.2 et MySQL, Gitleaks, Semgrep, les audits Composer/npm,
la compilation du CSS et le scan Trivy. Après succès sur `master`, il
publie `latest` et `sha-<commit>`. Préférer le digest pour verrouiller
le contenu ; un tag peut être déplacé. Le SBOM CycloneDX est conservé
30 jours dans Actions. `compose.dev.yaml` reste indépendant.

### Développement de l’interface

Avec Node.js 24 recommandé (la version du build Docker) et npm :

```bash
npm ci --ignore-scripts
npm run build
npm run check:css
# Pour développer avec recompilation lors des modifications :
npm run watch
```

La source Tailwind est dans `assets/styles/public.css` ; elle analyse
automatiquement les classes littérales de `templates/` et
`public/styles/*.js`. Le résultat minifié `public/styles/app.css` est
généré, non versionné et servi par Apache ou le serveur local. Les commandes
Docker de démarrage ne nécessitent ni Node.js sur l’hôte ni CDN. Leaflet
continue à charger son propre CSS local ; EasyAdmin ne charge pas le thème public.

Voir la [trace de la refonte UI](docs/ai/phase-095-ui-redesign.md).

## Installation locale

Prérequis : PHP ≥ 8.2, Composer 2 et Git. La suite complète a été exécutée sur
PHP 8.5.4 et PHP 8.2.36 (CLI en conteneur temporaire sur le même MySQL de test).
Activer `pdo_mysql`, `ctype`, `iconv`, `intl` (requis pour les dates EasyAdmin),
les extensions XML de Symfony/PHPUnit (dont DOM, SimpleXML et XMLWriter) et
`mbstring` pour les tests. OpenSSL est nécessaire pour une utilisation sécurisée
de Composer ; `curl` et `zip` sont recommandées. La CLI Symfony est facultative.

```bash
composer install
composer check-platform-reqs
```

Avec le Compose de développement, utiliser le script ci-dessous avant de
créer manuellement `.env.local`. Pour une installation manuelle, reprendre
les valeurs de `.env.example` sans écraser une configuration existante,
garder `APP_ENV=dev` et générer un `APP_SECRET` propre à l'installation.
Renseigner les URL uniquement dans les fichiers locaux ignorés. Pour la production,
injecter les variables du déploiement et imposer `APP_ENV=prod` et
`APP_DEBUG=0`.

### Base MySQL

La recherche de villes sur l’accueil requiert MySQL. Utiliser une instance
MySQL 8.4 locale (Docker et Compose requis, port 3306 libre pour la configuration
proposée). Sur un premier démarrage sans volume :

```bash
bin/setup-local-database
docker compose -f compose.dev.yaml up -d --wait
```

Ce script crée ou complète les fichiers locaux ignorés, sans afficher leurs
secrets. Il refuse d'écraser les accès existants. Si un volume existe déjà,
conserver ses fichiers de configuration : les scripts d'initialisation MySQL
ne sont lancés que sur un volume neuf.

L'instance écoute sur `127.0.0.1:3306`, avec un volume nommé indépendant du
conteneur. La base `regional_carpooling` utilise le compte applicatif via
`DATABASE_URL` dans `.env.local`. `regional_carpooling_test` dispose d'un
compte distinct via `TEST_DATABASE_URL` dans `.env.test.local`. Les deux
schémas sont en utf8mb4, collation `utf8mb4_0900_ai_ci`, et InnoDB par défaut.
Ne jamais utiliser le compte root dans Symfony. Si un MySQL compatible est
déjà provisionné manuellement, créer les mêmes bases et comptes isolés
(`regional_carpooling_app` et `regional_carpooling_test`), renseigner les
deux URL et aligner `MYSQL_SERVER_VERSION` sur `SELECT VERSION()`.

Vérifier la cible et le compte avant les écritures :

```bash
php bin/console dbal:run-sql 'SELECT VERSION(), DATABASE(), CURRENT_USER(), @@default_storage_engine'
php bin/console dbal:run-sql --env=test 'SELECT VERSION(), DATABASE(), CURRENT_USER(), @@default_storage_engine'
```

Une fois les noms et comptes vérifiés, appliquer la même migration aux
deux schémas :

```bash
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:migrations:migrate --env=test --no-interaction
php bin/console doctrine:schema:validate
php bin/console doctrine:schema:validate --env=test
```

Utiliser les migrations pour toute évolution, pas `doctrine:schema:update --force`.
L'introspection Doctrine ignore les CHECK MySQL ajoutés par la migration ;
les tests vérifient leur présence, leur activation et des valeurs refusées.

Pour arrêter sans effacer les données : `docker compose -f compose.dev.yaml stop`.
Pour reprendre : relancer `up -d --wait` sans régénérer les secrets.

## Données de démonstration

Sur la base locale de développement **fraîchement migrée et vide**, sans
données à préserver dans ses tables métier :

```bash
php bin/console doctrine:fixtures:load --append --group=DemoFixtures --no-interaction
```

Ne pas omettre `--append` : la commande Doctrine sans cette option peut
purger le schéma avant d'appeler la fixture. Le chargement n'est pas
idempotent ; en mode sans purge un second chargement est refusé. Ne pas
charger ces données dans la base de test : la suite construit ses propres
données sous transaction et les annule après chaque test.

Le jeu fournit 8 villes, 8 comptes fictifs (`example.test`), 4 véhicules,
8 trajets, 20 arrêts, 12 segments, 11 réservations, 11 paiements simulés et
2 avis. Il montre notamment deux portions contiguës qui réutilisent la
capacité, un segment plein, une réservation complète, deux tailles de groupe,
des remboursements total et partiel et des avis mutuels. Horaires relatifs au
jour du chargement ; coordonnées et distances approximatives, non vérifiées
par une API. Mots de passe aléatoires hachés avec Symfony ; ces comptes ne fournissent
pas d’accès au back-office.

## Comptes publics et démonstration

Depuis l’accueil, créer un compte via `/inscription`, se connecter via
`/connexion` et modifier son prénom ou son nom dans `/compte`. Le compte
est le même pour conduire ou voyager ; le rôle `ROLE_USER` ne donne pas
accès à l’administration. L’adresse e-mail est en lecture seule dans le
profil. La déconnexion est un formulaire POST protégé par CSRF.

Pour préparer des accès fictifs en **développement**, créer des comptes
dédiés, distincts de ceux des fixtures existantes :

```bash
php bin/console app:member:create conducteur-local@example.test
php bin/console app:member:create passager-local@example.test
php bin/console app:admin:create gestionnaire-local@example.test
```

Les commandes sont interactives : saisir et confirmer des mots de passe
distincts dans un terminal (saisie masquée, jamais en argument). Les deux
comptes membres ont le même rôle et utilisent `/connexion` ; l’administrateur
se connecte séparément sur `/admin/login`. Les commandes refusent les
adresses existantes, ne changent ni rôle ni mot de passe d’un compte existant,
et ne rattachent pas ces nouveaux comptes aux réservations de démo. Ne pas
exécuter ces exemples en production ni partager les mots de passe.

En production, servir l’application en HTTPS : le cookie de session est
`Secure`, `HttpOnly` et `SameSite=Lax`. Configurer les hôtes et proxies
de confiance au déploiement. Les deux zones gardent des identités distinctes
dans la session Symfony ; une déconnexion invalide la session entière.
L’inscription ne vérifie pas la possession de l’adresse et aucun mécanisme
de récupération du mot de passe n’est fourni. Voir [ADR-027](docs/DECISIONS.md#adr-027--comptes-publics-et-séparation-des-sessions).

## Administration

Après migration (et chargement facultatif des fixtures), créer un compte
administrateur dans un terminal interactif :

```bash
php bin/console app:admin:create admin@example.test
```

L’adresse est un exemple. Le mot de passe est saisi de façon masquée et
n’est jamais passé en argument. Démarrer le serveur local puis ouvrir
<http://127.0.0.1:8000/admin/login>. Dans le menu, cliquer sur **Déconnexion**
puis confirmer. Aucun compte administrateur n’est fourni par les fixtures.

| Objet | Liste/détail | Créer / modifier / supprimer |
| --- | --- | --- |
| Utilisateur | Oui | CLI seulement / prénom et nom / non |
| Ville | Oui | Oui / nom et coordonnées / si inutilisée |
| Véhicule | Oui | Oui / marque, modèle et couleur / si inutilisé |
| Trajet | Oui | Brouillon / capacité du brouillon non verrouillé / non |
| Étape | Oui | Ajout en fin du brouillon / horaires du brouillon / non |
| Segment | Oui | Ajout entre arrêts adjacents / prix et distance du brouillon / non |
| Réservation, paiement simulé, avis | Oui | Non / non / non |

Voir le [guide d’administration](docs/ADMINISTRATION.md) pour la navigation,
les champs protégés, les formats et le dépannage. Le back-office ne propose
ni publication, ni annulation, ni remboursement.

## Lancement et tests

```bash
php -S 127.0.0.1:8000 -t public
```

Ouvrir <http://127.0.0.1:8000/>. Ce serveur est réservé au développement.

```bash
php bin/phpunit
php bin/console lint:container
php bin/console lint:yaml config/
php bin/console lint:twig templates/
composer audit --locked
```

PHPUnit force `APP_ENV=test`. Les tests d'intégration exigent
`TEST_DATABASE_URL` et vérifient avant toute écriture que le nom de la base
et le compte sont tous deux `regional_carpooling_test`. Le DSN par défaut
n'est pas connectable. Pour lancer la suite complète, provisionner et migrer
la base de test ; sans MySQL, limiter l'exécution à `tests/Unit`.
Acceptation de phase 5 : **135 tests, 13 034 assertions**, zéro échec et zéro
test ignoré sur PHP 8.5.4 ; voir le [rapport](docs/VALIDATION_NIVEAU_2.md)
pour les preuves sur PHP 8.2 et les groupes ciblés.
Garder le schéma de test migré **vide** pour la suite administrative ;
les tests y créent leurs données puis les retirent. Pour cibler le back-office : `php bin/phpunit tests/Functional/Admin`.
Pour cibler les comptes publics : `php bin/phpunit --filter
'PublicAuthenticationTest|ConcurrentRegistrationTest|CreateMemberCommandTest'`.

## Parcours public

1. Le conducteur ajoute un véhicule dans `/conducteur`, crée un brouillon
   (capacité, étapes, horaires et prix en centimes MAD), puis le publie.
2. Le passager cherche par villes, date d’embarquement au Maroc et nombre
   de places. Il vérifie le prix de la portion et confirme après connexion.
   Le paiement est simulé ; aucune donnée bancaire n’est demandée.
3. Le passager retrouve ses réservations et remboursements dans `/passager`.
   Le conducteur gère son trajet et voit les noms, portions et quantités,
   sans accès aux coordonnées privées.
4. Après clôture, chacun peut noter l’autre une fois par réservation.
   Le profil public affiche le nom, la moyenne et les avis reçus.

```bash
php bin/phpunit --filter 'BookingIdempotencyTest|PublicProductTest'
```

## Géocodage, itinéraire et carte

- Dans EasyAdmin, une ville sans coordonnées peut être géocodée à la demande.
  L’action ne remplace jamais des coordonnées existantes ; un résultat
  absent ou ambigu doit être traité manuellement.
- Dans l’espace conducteur, ouvrir **Aperçu routier et suggestions de prix**
  sur un trajet enregistré, puis **Calculer l’itinéraire routier**. Pour
  un brouillon non verrouillé, choisir explicitement : distances seules,
  prix suggérés, ou prix ajustés. Les valeurs publiées et les instantanés
  de réservation ne sont pas modifiés. Le barème indicatif par défaut
  (50 centimes MAD/km/passager) est une hypothèse du projet, pas d’EMC.
- La carte contient les étapes connues et, lorsqu’il est en cache, le tracé
  OSRM et sa durée estimée. Le propriétaire peut calculer un tracé en
  lecture seule pour un trajet publié. Aucune requête de géocodage ou de
  routage n’est lancée par les lectures de pages. Les tuiles ne sont
  chargées qu’après activation de la carte. Pas d’itinéraire inventé ;
  texte, prix manuels et réservations restent utilisables sans fournisseur.

| Variable | Rôle |
| --- | --- |
| `NOMINATIM_ENDPOINT`, `OSRM_ENDPOINT` | Bases HTTPS de fournisseurs approuvés, éventuellement avec un préfixe de chemin. |
| `MAP_ALLOWED_HOSTS` | Liste d’hôtes publics de confiance séparés par des virgules ; vide pour couper les appels serveur. |
| `MAP_USER_AGENT` | Identifie le projet auprès des fournisseurs ; configurer une URL publique de contact appropriée. |
| `MAP_TIMEOUT_SECONDS` | Délai réseau borné de 1 à 8 s ; 5 s par défaut. |
| `MAP_TILE_URL` | Modèle HTTPS de tuiles, vide pour afficher des tracés et étapes sans fond de carte. |
| `ROUTE_PRICE_CENTS_PER_KM` | Centimes MAD par km et par passager ; 50 par défaut (0 à 1 000 000). |

L’exemple utilise des services publics pour une **démonstration modérée**.
Lire la [politique Nominatim](https://operations.osmfoundation.org/policies/nominatim/),
les [conditions du serveur démo OSRM](https://github.com/Project-OSRM/osrm-backend/wiki/Demo-server)
et la [politique de tuiles OSM](https://operations.osmfoundation.org/policies/tiles/).
Pas d’autocomplétion, de tâche planifiée, de géocodage en masse ni de
préchargement de tuiles. Le cache HTTP normal du navigateur est conservé.
Les répliques d’un déploiement doivent partager le même MySQL pour le quota
par fournisseur ; ne pas utiliser simultanément des installations indépendantes
sur les endpoints publics pour contourner ce quota. Pour un autre usage
ou fournisseur, vérifier ses conditions et exigences d’attribution. Les
suites automatisées isolent le réseau avec des réponses simulées.

```bash
php bin/phpunit --filter 'MapProvidersTest|RouteProtectionTest|MapAccessTest'
```

## Règles transactionnelles

Une réservation `[départ, arrivée)` occupe les segments traversés jusqu’à,
mais sans inclure, l’arrêt de descente. La disponibilité d’une portion est
le minimum des places restantes par segment ; une place se réutilise entre
deux portions adjacentes. Le prix est la somme des segments × quantité,
en centimes MAD entiers.

La confirmation recalcule disponibilité et prix **sous verrou MySQL sur le
trajet**. Paiement simulé et réservation sont committés ensemble ; un échec
annule tout. L’itinéraire est verrouillé de façon permanente à la première
confirmation. Une réservation nouvelle exige un trajet publié avant son
départ initial.

Annulation passager : jusqu’à son embarquement, même après le départ initial
du trajet ; remboursement complet à partir de 86 400 secondes restantes,
sinon 50 % arrondis au centime inférieur, et refus à l’embarquement.
Annulation conducteur : avant le départ initial, remboursement intégral des
réservations actives payées ; les annulations déjà finalisées ne changent pas.
Les avis ne sont permis qu’entre participants d’une réservation et d’un
trajet terminés.

```bash
php bin/phpunit tests/Unit
php bin/phpunit --filter 'testAdjacentReservationsAndApprovedIntermediateCancellationScenario|testMutualReviewsDeriveRecipientAndProtectUniqueness'
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit tests/Integration/ConcurrentBookingTest.php
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit --group concurrency --exclude-group stress
CARPOOL_CONCURRENCY_EVIDENCE=1 php bin/phpunit --group stress
```

Les tests concurrents lancent des processus PHP indépendants (`proc_open`)
et lisent les écritures committées depuis une autre connexion MySQL. Le groupe
`stress` est un test de correction local, pas un benchmark de production. Garder
le compte et le schéma de test isolés. Voir les [règles métier](docs/REGLES_METIER.md)
et la [frontière transactionnelle](docs/TRANSACTIONS.md).

## Architecture

- `config/` : configuration Symfony, Doctrine et Migrations.
- `src/Controller/`, `templates/`, `public/` : présentation HTML et point d'entrée HTTP.
- `src/Entity/`, `src/Enum/` : User, City, Vehicle, Trip, TripStop, TripSegment,
  Booking, Payment et Review, avec états et invariants locaux.
- `src/Repository/` : requêtes de persistance, dont les intervalles confirmés.
- `src/Service/` : prix, disponibilité, workflows, simulateur et verrou partagé.
- `migrations/`, `src/DataFixtures/` : DDL MySQL et données fictives.
- `tests/Unit/`, `tests/Integration/`, `tests/Functional/` : tests du modèle, de
  MySQL, des fixtures et de l'accueil.
- `docs/` : [ERD et modèle](docs/MODELE.md), [décisions](docs/DECISIONS.md) et
  [rapport de validation niveau 2](docs/VALIDATION_NIVEAU_2.md),
  [trace de phase 9](docs/ai/phase-09-deployment.md).

### Limites et suite

Pas de paiement réel. Le déploiement livré est local et mono-hôte ; exposition Internet et exploitation multi-instance ne sont pas couvertes. Les services cartographiques
publics n’offrent pas de SLA ; le tracé disparaît si le cache expire ou est vidé,
jusqu’au prochain calcul volontaire. Aucun débit de production n’a été mesuré. Les opérations de
réservation utilisent le registre persistant d’[ADR-025](docs/DECISIONS.md#adr-025--idempotence-avant-réservation-publique).
JavaScript est nécessaire pour générer l’identifiant de réservation et
pour ajouter ou retirer des étapes dans le formulaire conducteur. Les
horaires de saisie du trajet exigent le décalage Casablanca explicite.

La livraison devra conserver l'historique public et inclure une note
conceptuelle d'une page en PDF ; l'archive IA de soumission est facultative.
