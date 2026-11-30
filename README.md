# Plateforme de covoiturage régional

**Challenge EMC PFE — sujet 3 : Plateforme de covoiturage régional**

L'objectif est de faciliter les déplacements entre des villes marocaines comme
Agadir, Marrakech, Essaouira et Casablanca. À terme, des conducteurs pourront
publier des trajets avec étapes ; des passagers pourront rechercher et réserver
une portion, avec un suivi des places par segment et une protection contre les
réservations concurrentes.

## État du projet

La **phase 1 d'initialisation** livre un socle Symfony, une page d'accueil et un
test fonctionnel. Elle ne valide aucun niveau du challenge. L'intitulé des
niveaux et la pile ci-dessous sont repris du brief fourni : les fichiers sources
`README.pdf`/`README.md`, `00-demarche.pdf`/`00-demarche.md` et
`sujet-3-covoiturage.pdf`/`sujet-3-covoiturage.md` n'étaient pas disponibles
avant l'initialisation.

| Niveau du challenge (selon le brief) | État |
| --- | --- |
| 1 — Modélisation du domaine | Non terminé |
| 2 — Règles métier et intégrité des données | Non terminé |
| 3 — Application web fonctionnelle | Non terminé |
| 4 — Intégration d'API externes | Non terminé |
| 5 — Déploiement reproductible | Non terminé |

## Technologies

- **Pile demandée :** PHP ≥ 8.2, Symfony 7.4, MySQL 8, Doctrine ORM et Migrations,
  Git et dépôt GitHub public.
- **Dans le socle :** Twig, composants Symfony Form, Validator et Security,
  PHPUnit et Symfony BrowserKit. Aucune authentification n'est configurée.
- **Reportés :** Bootstrap 5, EasyAdmin, HttpClient, AssetMapper si utile, Docker
  Compose pour le déploiement et GitHub Actions pour l'intégration continue.

## Installation locale

Prérequis : PHP ≥ 8.2, Composer 2 et Git. PHP 8.5.4 a servi à la validation ;
la résolution Composer cible PHP 8.2, sans exécution des tests sur cette version.
Activer `pdo_mysql`, `ctype`, `iconv`, les extensions XML de Symfony/PHPUnit
(dont DOM, SimpleXML et XMLWriter) et `mbstring` pour les tests. OpenSSL est
nécessaire pour une utilisation sécurisée de Composer ; `intl`, `curl` et
`zip` sont recommandées. La CLI Symfony est facultative.

```bash
composer install
composer check-platform-reqs
```

Pour une première installation, copier `.env.example` vers `.env.local`
sans écraser une configuration existante. Garder `APP_ENV=dev`, renseigner
un `APP_SECRET` aléatoire propre à l'installation et configurer
`DATABASE_URL` uniquement dans le fichier local ignoré. Pour la production,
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
déjà provisionné manuellement, créer les mêmes deux bases et comptes isolés,
renseigner les deux URL et aligner `MYSQL_SERVER_VERSION` sur `SELECT VERSION()`.

```bash
php bin/console dbal:run-sql 'SELECT VERSION(), DATABASE(), @@default_storage_engine'
php bin/console dbal:run-sql --env=test 'SELECT VERSION(), DATABASE(), @@default_storage_engine'
```

Pour arrêter sans effacer les données : `docker compose -f compose.dev.yaml stop`.
Pour reprendre : relancer `up -d --wait` sans régénérer les secrets.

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

PHPUnit force `APP_ENV=test`. Doctrine utilise `TEST_DATABASE_URL` en test,
pas `DATABASE_URL`. Le DSN par défaut pointe vers un port local non provisionné
et une base distincte. Lorsque des tests d'intégration seront ajoutés,
renseigner dans `.env.test.local` les identifiants d'un compte distinct,
limité à une base de test dédiée. Ne pas utiliser les bases de développement
ou de production.

## Architecture et feuille de route

- `config/` : configuration Symfony, Doctrine et Migrations.
- `src/Controller/`, `templates/`, `public/` : présentation HTML et point d'entrée HTTP.
- `src/Entity/` et `migrations/` : chemins configurés, sans domaine ni migration.
- `tests/Functional/` : démarrage du noyau et vérification de l'accueil.
- `docs/` : [préparation du modèle](docs/MODELE.md),
  [journal des décisions](docs/DECISIONS.md) et trace d'initialisation.

Le monolithe s'appuie sur l'injection de dépendances de Symfony. La prochaine
phase validera les questions métier puis modélisera le domaine. Viendront
ensuite les invariants et les transactions, l'interface, la géolocalisation
et le routage, puis le déploiement.

### Limites connues

Pas d'entités, de migrations de domaine, de comptes, de réservations, de
paiements ni d'intégrations en phase 1. Aucune base persistante, CI ni image
de déploiement n'est fournie. Les documents sources du challenge restent à
récupérer pour confirmer ses contraintes et livrables.
