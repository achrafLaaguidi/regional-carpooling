# Installation et exploitation locale

L’image d’application contient PHP 8.2, Apache et Symfony en mode
`prod` sans debug. Apache ne sert que `public/`. MySQL 8.4 utilise un
volume propre au projet Compose et n’a pas de port publié. Ce guide
décrit une installation locale mono-hôte, pas un déploiement Internet.

## Prérequis

- Docker Engine et **Docker Compose v2** avec `up --wait` et BuildKit
  (vérifié avec Docker 29.9.2 et Compose 5.6.1).
- Git, OpenSSL, un navigateur moderne ; Python 3 uniquement pour la sonde
  de vérification facultative. Pas besoin de PHP ou de MySQL sur l’hôte.
- Accès aux registres Docker, dépôts Debian et dépôts Composer au premier
  build (y compris le registre npm pour compiler Tailwind). Node.js et npm
  sont utilisés uniquement dans une étape de construction de l’image ;
  rien à installer sur l’hôte. Les fournisseurs de cartes ne sont pas
  nécessaires au démarrage.

## Démarrage en démonstration

```bash
git clone https://github.com/achrafLaaguidi/regional-carpooling.git
cd regional-carpooling
bin/setup-docker --demo
docker compose up --build -d --wait
```

Ouvrir **http://localhost:8080/** (utiliser `localhost` pour le test HTTP
local avec cookies sécurisés). Pour un port libre différent, exécuter
`export APP_PORT=8081` avant les commandes, puis ouvrir
`http://localhost:8081/`. Seul `127.0.0.1` est publié. Pour un deuxième
environnement, utiliser une copie du projet et un
`COMPOSE_PROJECT_NAME` distinct, avec un autre port.

Le générateur crée des secrets aléatoires dans **`.docker-local/`**,
ignoré par Git et Docker Build. Il n’affiche ni ne remplace les secrets.
Conserver ces fichiers avec le volume entre les redémarrages.
Lire **localement**, sans copier dans des logs ou dans Git :

| Parcours | Identifiant initial | Mot de passe dans `.docker-local/initialize.env` |
| --- | --- | --- |
| Admin : `/admin/login` | valeur de `DEMO_ADMIN_EMAIL` (par défaut `demo-admin@example.test`) | `DEMO_ADMIN_PASSWORD` |
| Conducteur : `/connexion`, puis `/conducteur` | `voyageur01@example.test` | `DEMO_DRIVER_PASSWORD` |
| Passager : `/connexion`, puis `/passager` | `voyageur05@example.test` | `DEMO_PASSENGER_PASSWORD` |

Les deux membres sont rattachés aux trajets et réservations du jeu
existant. Les 11 réservations initiales sont chargées sur une base
vide. Pour le parcours de réservation, chercher par exemple Marrakech →
Casablanca à la date du trajet publié (environ sept jours après
l’installation) depuis la page d’accueil, puis se connecter en passager.

**Sans démonstration :** dans une copie neuve, lancer `bin/setup-docker`
sans option. Le schéma dédié reçoit uniquement les migrations ; aucun
compte ni fixture n’est créé. Si nécessaire, créer le premier
administrateur avec la commande interactive masquée :

```bash
docker compose exec app php bin/console app:admin:create administrateur@example.test
```

## Démarrage depuis Docker Hub sans build

Dans une copie neuve du dépôt :

```bash
bin/setup-docker --demo
export COMPOSE_FILE=compose.yaml:compose.release.yaml
export RELEASE_IMAGE=achraflaaguidi/regional-carpooling:latest
docker compose pull
docker compose up --no-build -d --wait
curl -fsS http://localhost:8080/healthz
```

`app` et `init` utilisent la même image et ne compilent rien. Ce mode
conserve les mêmes migrations, réseaux, ports et volumes. Pour figer
les octets déployés, utiliser `achraflaaguidi/regional-carpooling@sha256:<digest>`
comme `RELEASE_IMAGE`. Un tag `sha-<commit>` identifie la version
publiée par la CI, mais le digest est l’identifiant immuable. L’image
publiée a été vérifiée sur Linux amd64 ; aucune image ARM64 n’est annoncée.
Pour mettre à jour, sauvegarder la base, changer le digest, puis tirer et
recréer les services avec les mêmes fichiers privés.

## Configuration

| Configuration | Emplacement et effet |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | Fixés à `prod` et `0` dans Compose et contrôlés au démarrage. |
| `APP_SECRET`, `DATABASE_URL`, `MYSQL_SERVER_VERSION` | `.docker-local/app.env` ; le compte Symfony n’est jamais root. |
| `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | `.docker-local/mysql.env`, réservé à MySQL. Ne pas simplement changer le fichier après création du volume : les comptes de MySQL ne seraient pas modifiés. |
| `DEPLOY_DEMO`, `DEMO_ADMIN_EMAIL`, `DEMO_*_PASSWORD` | `.docker-local/initialize.env`, transmis uniquement au service `init`. Aucun compte standard actif avec `DEPLOY_DEMO=0`. |
| `APP_PORT`, `COMPOSE_PROJECT_NAME` | Variables du terminal ou de l’environnement Compose ; valeurs par défaut 8080 et `regional-carpooling`. |
| `NOMINATIM_ENDPOINT`, `OSRM_ENDPOINT`, `MAP_ALLOWED_HOSTS`, `MAP_USER_AGENT`, `MAP_TIMEOUT_SECONDS`, `MAP_TILE_URL`, `ROUTE_PRICE_CENTS_PER_KM` | Valeurs documentées dans [README](README.md#géocodage-itinéraire-et-carte) et `.env.example` ; surcharger par export avant `up`. |

Pour une exécution sans providers cartographiques, exporter les deux
variables vides puis créer ou recréer l’application :

```bash
export MAP_ALLOWED_HOSTS='' MAP_TILE_URL=''
docker compose up -d --wait
```

Les recherches de trajets, itinéraires textuels et paiements simulés
fonctionnent sans joindre Nominatim, OSRM ou les tuiles.

## Migrations, état et logs

`init` attend que l’utilisateur applicatif MySQL puisse se connecter,
prend un verrou exclusif, applique les migrations et, en mode démo,
charge et active les comptes seulement si les tables métier sont vides.
Une migration en erreur bloque l’application. Sur une base non vide,
la relance n’écrase aucun compte et ne duplique pas les réservations.

```bash
docker compose ps -a
curl -fsS http://localhost:8080/healthz
docker compose logs --tail=80 init app db
docker compose run --rm init             # Relance contrôlée et répétable
docker compose exec app php bin/console doctrine:migrations:status
```

Le service `init` arrêté avec le code **0** est normal. Pour livrer une
nouvelle version à un environnement, sauvegarder la base, arrêter
l’application, reconstruire puis laisser `init` vérifier les migrations :
`docker compose stop app`, puis `docker compose up --build -d --wait`.
Ne pas exécuter de mise à jour de schéma forcée ou de purge de fixtures.

## Tests

Le [workflow GitHub Actions](.github/workflows/ci.yaml) utilise PHP 8.2,
un compte et un MySQL réservés aux tests, puis compile Tailwind et construit
l’image runtime. Le CSS est servi localement par Apache ; ni Node.js ni npm
ne sont inclus dans le runtime.
Il contrôle les dépendances, les secrets, les templates et l’image avec
Composer Audit, npm Audit, Gitleaks, Semgrep et Trivy. Sur `master`
uniquement, le succès de ces vérifications autorise la publication des tags
`latest` et `sha-<commit>` ; l’artefact CycloneDX est conservé 30 jours.
Il n’y a ni signature d’image ni attestation de provenance. Localement, la suite peut utiliser
[`compose.dev.yaml`](README.md#base-mysql) (schéma et compte isolés,
migrés et vides hors données générées par les tests) :

```bash
docker build --target test -t regional-carpooling-test:local .
docker run --rm --network host \
  --mount "type=bind,source=$PWD/.env.test.local,target=/app/.env.test.local,readonly" \
  regional-carpooling-test:local
```

Cette commande utilise le réseau hôte Linux pour joindre MySQL de
développement sur localhost ; sur Docker Desktop, adapter la connexion
au MySQL de **test** dans la configuration du moteur. `.env.test.local` est
ignoré et n’entre pas dans l’image. Les tests ne contactent aucun fournisseur
cartographique. Ne jamais pointer la suite sur une base de démo ou de production.

**Sonde facultative (nouvelle installation jetable uniquement) :** dans
une copie propre du dépôt, prendre un port libre puis :

```bash
export COMPOSE_PROJECT_NAME=carpool-verify-local APP_PORT=8081
export MAP_ALLOWED_HOSTS='' MAP_TILE_URL=''
bin/setup-docker --demo
docker compose up --build -d --wait
bin/smoke-docker
```

La sonde crée une réservation simulée additionnelle dans la base
jetable, vérifie les trois connexions, l’absence de port DB publié, puis
relance l’initialisation et redémarre les services.

## Arrêt, sauvegarde et restauration

- Pause : `docker compose stop`. Reprendre : `docker compose up -d --wait`.
- Arrêt avec retrait des conteneurs : `docker compose down`, **sans**
  `--volumes`. La base et les fichiers privés restent en place.
- `docker compose down --volumes` est **destructif** : ne jamais l’exécuter
  pour dépanner un environnement ni pour arrêter une base à conserver.

Sauvegarder depuis la bonne copie du projet, en shell Bash pour
`pipefail` (le dump contient des données privées) :

```bash
set -o pipefail
umask 077
docker compose exec -T db sh -ec '
  MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump -u "$MYSQL_USER" \
  --single-transaction --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE"
' | gzip -c > sauvegarde-carpool.sql.gz
gzip -t sauvegarde-carpool.sql.gz
```

Stocker le dump hors dépôt (et séparément les fichiers privés de
configuration). Pour **tester** une restauration, créer une copie et un
projet Compose distincts, préparer sa configuration, démarrer **uniquement**
`db` avec `docker compose up -d --wait db`, et vérifier que le schéma de
destination est vide. À partir de cette copie seulement :

```bash
set -o pipefail
gzip -dc /chemin/prive/sauvegarde-carpool.sql.gz | docker compose exec -T db sh -ec '
  MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"
'
docker compose up --build -d --wait
```

Vérifier les migrations et les données avant d’envisager le remplacement
d’un environnement. Ne pas restaurer par-dessus une base à conserver.

## Dépannage et sécurité

- **Port occupé :** changer `APP_PORT` puis relancer `up`.
- **MySQL non sain :** consulter `logs db`, confirmer le projet et restaurer
  les fichiers secrets associés au volume. Ne pas régénérer les identifiants
  sur un volume existant et ne pas le supprimer.
- **Init échoue :** `docker compose logs init` ; corriger la cause,
  sauvegarder avant toute opération SQL sur un schéma non vide, puis relancer.
- **Connexion locale n’aboutit pas :** utiliser `localhost` (le cookie reste
  `Secure`) et un navigateur qui prend en charge l’exception loopback.
  Ne pas désactiver les protections de session.
- **Carte indisponible :** voir le texte de l’itinéraire et les horaires.
  Vérifier la politique des providers et les paramètres avant de les réactiver.
- **Avant toute exposition réseau :** TLS sur un frontal approuvé,
  proxies et hôtes de confiance correctement configurés, secrets gérés
  et sauvegardes testées. Ne jamais exposer le mode démo. Les variables
  d’environnement des conteneurs sont accessibles aux opérateurs ayant
  accès à Docker ; ne pas publier la sortie de `docker compose config`.
  L’image est prévue pour une seule instance application ; sessions et
  caches locaux peuvent disparaître lors d’une recréation. Contrôler les
  mises à jour de sécurité des images et de PHP avant publication.
