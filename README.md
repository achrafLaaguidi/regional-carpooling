# Plateforme de covoiturage régional

**Challenge EMC PFE — sujet 3 : Plateforme de covoiturage régional**

L'objectif est de faciliter les déplacements entre des villes marocaines comme
Agadir, Marrakech, Essaouira et Casablanca. À terme, des conducteurs pourront
publier des trajets avec étapes ; des passagers pourront rechercher et réserver
une portion, avec un suivi des places par segment et une protection contre les
réservations concurrentes.

## État du projet

La **phase 4** livre les services transactionnels : disponibilité et prix par
portion, réservation et paiement simulé, annulations, cycle des trajets et
avis. Le back-office EasyAdmin sécurisé sur `/admin` reste opérationnel. Les
trois sources officielles Markdown ont été consultées localement, sans
publier les originaux.

| Niveau officiel | État du projet |
| --- | --- |
| 1 — Modéliser | Terminé côté implémentation : schéma, migration, données et gestion administrative des objets principaux |
| 2 — Faire respecter les règles | Implémenté et acceptation essentielle validée ; vérifications étendues de phase 5 à faire |
| 3 — En faire un produit | Non terminé : accueil public et administration ; comptes publics, recherche et tableaux de bord à faire |
| 4 — S’ouvrir au monde | Non commencé : coordonnées et distances seulement modélisées |
| 5 — Livrer | Non terminé : Compose MySQL de développement uniquement |

## Technologies

- **Pile demandée :** PHP ≥ 8.2, Symfony 7.4, MySQL 8, Doctrine ORM et Migrations,
  Git et dépôt GitHub public.
- **Dans le socle :** Twig, composants Symfony Form, Validator et Security,
  PHPUnit, Symfony BrowserKit et EasyAdmin ; authentification administrateur uniquement.
- **Reportés :** Bootstrap pour le site public, HttpClient, AssetMapper si utile, Docker
  Compose pour le déploiement et GitHub Actions pour l'intégration continue.

## Installation locale

Prérequis : PHP ≥ 8.2, Composer 2 et Git. PHP 8.5.4 a servi à la validation ;
la résolution Composer cible PHP 8.2, sans exécution des tests sur cette version.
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

La page d'accueil et son test n'ont pas besoin d'un serveur MySQL. Pour
travailler avec Doctrine, utiliser une instance MySQL 8.4 locale (Docker
et Compose requis, port 3306 libre). Sur un premier démarrage sans volume :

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
est non connectable ; avec ce seul DSN, les tests MySQL sont ignorés avec
un message explicite et le test d'accueil et les tests du modèle continuent.
Après provisionnement, vérifier que toute la suite s'exécute sans test ignoré.
Garder le schéma de test migré **vide** pour la suite administrative ;
les tests y créent leurs données puis les retirent. Pour cibler
le back-office : `php bin/phpunit tests/Functional/Admin`.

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
```

Le dernier test lance deux processus PHP indépendants (`proc_open`) sur la
base MySQL de test et vérifie les écritures réellement committées. Garder
le compte et le schéma de test isolés. Voir les [règles métier](docs/REGLES_METIER.md)
et la [frontière transactionnelle](docs/TRANSACTIONS.md).

## Architecture et feuille de route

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
  [journal de phase 4](docs/ai/phase-04-business-logic.md).

### Limites et suite

Les services ne sont pas exposés par des formulaires publics ; pas de recherche,
d’authentification publique, d’intégrations externes ni de déploiement complet.
La phase 5 étendra les scénarios de concurrence, de charge et de régression.
L’idempotence des demandes clients n’est pas encore garantie. L’exécution
native PHP 8.2 n’a pas été vérifiée durant la phase 4.

La livraison devra conserver l'historique public et inclure une note
conceptuelle d'une page en PDF. Le déploiement complet et `INSTALL.md`
relèvent du niveau 5 ; l'archive IA de soumission est facultative.
