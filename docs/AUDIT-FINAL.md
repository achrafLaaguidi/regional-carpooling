# Audit final — Challenge EMC PFE, sujet 3

**Date :** 2 décembre 2026. **Périmètre :** audit technique de phase 10, sans
nouveau parcours ni changement de règle métier. **Commit de départ :**
`b2a47354f733f657f4cbd020782cdfab6d305545`. **Commit technique audité :**
`e6afdc786cb4fc9aa39fe5bad5f6834ab5da7718` (la documentation de l’audit
fait l’objet d’un commit ultérieur).

## Synthèse

Les cinq niveaux sont implémentés. Une régression de pagination et des
angles morts du contrôle Twig ont été corrigés ; le SBOM est désormais
configuré pour être conservé et le guide propose un démarrage sans build.
Les paiements restent simulés et l’installation fournie est locale,
mono-hôte. La note conceptuelle d’une page à joindre manque : **NOT READY
pour l’envoi complet**. Ce rapport ne constitue pas une validation par EMC.

**Lecture :** PASS signifie que le contrôle décrit a été exécuté avec le
résultat attendu ; FAIL signale un échec constaté ; NOT RUN signifie
qu’aucune exécution concluante n’est retenue. Un PASS n’étend pas la
couverture au-delà des preuves indiquées.

## Acceptation fonctionnelle

| Niveau | Vérification | Statut | Preuve |
| --- | --- | --- | --- |
| L1 | Entités, relations, contraintes, migrations à vide | PASS | MySQL 8.4.13, trois migrations ; `doctrine:schema:validate` ; `DomainSchemaTest` et `DatabaseIntegrityAuditTest` testent aussi métadonnées et rejets SQL des CHECK nommés. |
| L1 | Fixtures réalistes, gestion administrative et droits | PASS | `DemoFixturesTest`, `AdminManagementTest`, `AdminSecurityTest` ; 11 réservations au démarrage de la démo. Les écritures sont explicites ; pas de suppression générique des objets historiques. |
| L2 | Disponibilité par segment, réutilisation, multi-places et prix partiels | PASS | `CapacityPricingTest`, `AvailabilityOracleTest`, `TransactionalBookingTest`. |
| L2 | Concurrence sans surréservation et idempotence | PASS | `ConcurrentBookingTest`, `BookingStressTest`, `WorkflowRaceTest`, `BookingIdempotencyTest` ; répétition de la confirmation en démo Docker. |
| L2 | Paiement/remboursement, annulations distinctes, verrou et avis post-trajet | PASS | `TransactionalCancellationTest`, `BusinessHardeningTest`, `TripLifecycleReviewTest`, `RouteProtectionTest` et parcours public. |
| L3 | Inscription, connexion, déconnexion et compte commun | PASS | `PublicAuthenticationTest`, `ConcurrentRegistrationTest`, parcours membres dans `PublicProductTest`. |
| L3 | Recherche origine/destination/date ; création, publication et cycle du trajet ; réservation et paiement | PASS | `PublicProductTest` et sonde HTTP Docker. |
| L3 | Espaces conducteur et passager, profil public, notes et avis | PASS | `PublicProductTest`, connexion des deux comptes de démonstration. |
| L3 | États vides, boutons et pagination | PASS | Sept appels à `_empty` comparés à leur version d’origine : aucun ne passait d’action au composant. Les boutons des pages restent présents. Cinq appels à `_pagination` revus : curseur recherche, tableaux de bord, fiche trajet et profil. Test de non-régression et pagination recherche exécutés. |
| L3 | Responsivité publique et administration | PASS | Chrome headless 158, fenêtres 1440×950 et 390×844 : accueil, menu, état vide recherche, connexion et tableau de bord admin, action Trajets visible. Couverture ciblée, pas un audit d’accessibilité complet. |
| L4 | Nominatim, OSRM, distance, suggestion, cache, quotas et dégradation | PASS | Intégrations avec réponses contrôlées : `MapProvidersTest`, `MapAccessTest`, `RouteProtectionTest` ; mode hors ligne sur Docker ; politiques des fournisseurs relues. |
| L4 | Carte Leaflet, étapes et attribution | PASS | Chrome sur un trajet publié en mode sans tuiles : marqueurs, attribution et tracé OSRM après calcul explicite. |
| L4 | OSRM public en direct | PASS | Calcul depuis l’espace du conducteur : HTTP 200, prix suggéré et tracé Leaflet visibles. |
| L4 | Nominatim public en direct | PASS | Première demande : HTTP 422 avec le message de repli. Relance espacée : POST HTTP 200 et paire de coordonnées enregistrée pour la ville de test, confirmée dans le schéma de démonstration isolé. |
| L4 | Protection SSRF et prix confirmés non modifiés | PASS | Liste configurable d’hôtes HTTPS, pas de redirection, client Symfony bloquant les réseaux privés ; revue de configuration et tests de garde/écriture de `MapProvidersTest` et `RouteProtectionTest`. |
| L5 | Clone propre, build Docker et orchestration | PASS | Clones propres du commit initial depuis GitHub et du commit technique, sans fichier local importé ; projets Compose distincts et démarrages sains. Construction de l’image et application exécutées dans Docker, sans PHP ni Node.js hôte requis. |
| L5 | Init, trois connexions, santé, rejeu et persistance après redémarrage | PASS | Sonde `bin/smoke-docker` sur le build local et l’image publiée : initialisation automatique, réservation payée, pas de doublon, non-root et absence de port MySQL publié. |
| L5 | Sauvegarde et restauration | PASS | Dump compressé contrôlé puis importé vers un second projet après vérification d’un schéma vide ; état restauré : 3 migrations, 12 réservations, 1 clé de demande, 12 paiements ; `/healthz` répond `ok`. |
| L5 | Machine physique distincte | NOT RUN | Validation reproductible dans des clones propres et volumes distincts sur le moteur disponible, pas sur une seconde machine. |

Références L4 : [politique Nominatim](https://operations.osmfoundation.org/policies/nominatim/),
[serveur de démonstration OSRM](https://github.com/Project-OSRM/osrm-backend/wiki/Demo-server),
[politique des tuiles OSM](https://operations.osmfoundation.org/policies/tiles/).
Les recherches sont déclenchées explicitement, limitées et cachées ; la
carte est activée par l’utilisateur et les tuiles sont désactivées par
défaut dans le déploiement. Les déploiements indépendants ne doivent pas
être multipliés pour éluder les quotas.

## Sécurité

| Contrôle | Statut | Résultat et limite |
| --- | --- | --- |
| Authentification, autorisation, IDOR et CSRF | PASS | Tests admin/public, refus de consultations et mutations hors propriété, jetons manquants rejetés, déconnexion POST protégée, tentatives limitées. Pas de campagne d’intrusion. |
| Sessions et mots de passe | PASS | Revue : stratégie de migration d’identifiant, cookies HttpOnly/SameSite Lax et Secure en prod, hash Symfony auto ; authentification et déconnexion testées, cookie Secure observé par la sonde. |
| XSS et URL Twig | PASS | Commentaire HTML affiché comme texte par le test public ; tous les `href` dynamiques du projet revus ; règle Twig et cas négatifs/positifs exécutés. La règle n’est ni un parseur Twig ni une analyse générale des flux ; les autres sinks (HTML/JS, attributs entiers produits par du code) restent à relire. |
| Requêtes SQL | PASS | Revue des lectures et commandes sensibles : paramètres DBAL/Doctrine et pagination numérique bornée. Intégration MySQL exécutée ; pas de test exhaustif de toutes les requêtes. |
| SSRF | PASS | Revue de `ProviderHttp` et du câblage `NoPrivateNetworkHttpClient` ; tests de validation d’endpoint et de comportement réseau simulé. Pas de test réseau offensif. |
| Exposition de données et secrets | PASS | Gitleaks sans résultat sur l’historique audité ; scan des sources dans Actions. `/.env` → 403, `/composer.json` → 404, `/healthz` → 200 ; profil public sans courriel testé. Les fichiers privés et le CSS produit sont ignorés. |
| Intégrité transactionnelle | PASS | Suites de courses et contenu de la base contrôlés ; verrou du trajet pour capacité, état, prix et annulations ; registre d’idempotence dans la transaction. |
| Configuration de production et isolation | PASS | Prod sans debug, Apache limité à `public/`, processus applicatif uid 33, capacités retirées, `no-new-privileges`, pas de conteneur applicatif privilégié ; réseau DB interne et aucun port DB publié. L’image MySQL gère son utilisateur avec son entrypoint fournisseur. |
| Durcissement d’une mise en ligne publique | NOT RUN | Démonstration loopback uniquement ; TLS, gestion des secrets et durcissement d’un frontal public à vérifier avant toute exposition. |

## Preuves d’exécution

Deux conteneurs MySQL 8.4.13 distincts ont été créés, chacun avec son
port et mot de passe généré. Avant la première écriture,
`SELECT DATABASE(), CURRENT_USER(), VERSION()` a confirmé
`regional_carpooling_test`, le compte `regional_carpooling_test@%` et la
version. Les bases de développement et de démonstration existantes n’ont
pas servi à PHPUnit.

| Commande ou sonde | Statut | Résultat |
| --- | --- | --- |
| `php bin/phpunit`, PHP 8.2.36 Docker | PASS | 186 tests, 13 753 assertions, 0 échec, 0 erreur, 0 ignoré. |
| `php bin/phpunit`, PHP 8.5.4 hôte | PASS | 186 tests, 13 754 assertions, 0 échec, 0 erreur, 0 ignoré. |
| `doctrine:migrations:migrate` + `doctrine:schema:validate` | PASS | Trois migrations, mapping correct et schéma synchronisé sur les deux environnements. |
| `lint:container`, `lint:yaml config/`, `lint:twig templates/` | PASS | 16 YAML Symfony et 36 Twig, conteneur DI valide sur les deux versions. |
| `npm run build`, `npm run check:css`, `node --test assets/navigation.test.mjs` | PASS | Compilation Tailwind, règles CSS attendues et 2 tests navigation réussis (0 échec, 0 ignoré). |
| `npm audit --audit-level=high` ; `composer validate --strict`, `composer check-platform-reqs`, `composer audit --locked` | PASS | Sortie locale sans avis de vulnérabilité ; dépendances verrouillées. |
| `semgrep --test` (1.120.0) | PASS | 1 règle, 4 cas acceptés et 8 attendus comme signalements. |
| Semgrep complet (packs PHP, JavaScript, audit et règle Twig) | PASS | 197 règles, 215 fichiers, 0 résultat ; seule la fixture de la règle est exclue du scan applicatif et testée séparément. |
| Gitleaks 8.24.3, historique | PASS | 81 commits examinés sur le clone technique, aucun résultat (sorties masquées). |
| Test de pagination ciblé | PASS | 1 test, 33 assertions. |
| `docker compose pull` / `up --no-build -d --wait` / `bin/smoke-docker` | PASS | Image du registre tirée par digest ; santé, CSS, trois comptes, recherche, confirmation idempotente, repli cartographique et persistance. |

L’audit npm a reçu une erreur transitoire du registre à une tentative, puis a réussi sans alerte.
Une première relance PHP 8.2/8.5 a partagé par erreur un seul schéma
jetable : FAIL (nettoyages de tests concurrents, résultats invalides).
Les résultats de référence ci-dessus proviennent de deux instances
distinctes. Aucun test ni contrôle de sécurité n’a été désactivé.

## CI/CD et Docker Hub

| Contrôle | Statut | Preuve |
| --- | --- | --- |
| Dernier succès observé au début de l’audit | PASS | [Actions 46875595509](https://github.com/achrafLaaguidi/regional-carpooling/actions/runs/46875595509), commit `b2a4735`, 185 tests/13 720 assertions, Gitleaks source + historique, Composer Audit, npm Audit, Semgrep, build et Trivy, publication terminée. |
| Tags initialement publiés et pull isolé | PASS | `achraflaaguidi/regional-carpooling:latest` et `sha-b2a47354f733f657f4cbd020782cdfab6d305545` ; digest égal à `sha256:4c4c1141f4ac70bf7adc3dcebce2d85d8f189c3259f84ca1bdb278494ca69158` lors du contrôle du registre. |
| Rétention SBOM avant correction | FAIL | Trivy générait le CycloneDX mais la run 46875595509 ne conservait aucun artefact. L’upload `sbom-<sha>` est désormais configuré pour 30 jours. |
| Exécution de la publication du commit documentaire et preuve de son SBOM | NOT RUN | La publication est postérieure à la rédaction de ce rapport ; voir le workflow associé au dernier commit de `master`. |
| Signature de l’image, provenance attestée, immutabilité serveur des tags | NOT RUN | Pas de signature ni d’attestation configurées ; aucune garantie de verrouillage du tag côté registre. Utiliser le digest. Trivy bloque HIGH/CRITICAL corrigibles ; `--ignore-unfixed` ne prétend pas éliminer les vulnérabilités sans correctif. |

## Défauts et corrections

- **Pagination des fiches trajet et membre :** les appels passaient encore
  des chemins calculés à un composant qui prend une route et ses paramètres.
  Le profil perdait également le lien de retour si la page était vide.
  Les deux appels sont alignés ; ajout d’un test de navigation et de
  maintien des boutons des tableaux de bord.
- **Contrôle Twig :** l’ancienne règle ne signalait pas les valeurs
  composées ou non délimitées et autorisait toute expression commençant
  par `path(`. L’exception requiert désormais que la valeur entière soit
  un appel de route ou un asset CSS local constant. Les autres expressions
  dynamiques d’URL sont signalées. Ajout des cas de test à la CI.
- **Livraison :** ajout de `compose.release.yaml` pour le pull sans build
  pour app et init ; documentation corrigée sur la publication et le SBOM.
  Aucun changement de schéma ou de politique métier.

## Checklist de soumission

| Livrable | Statut | État |
| --- | --- | --- |
| Dépôt public et historique intact | PASS | [GitHub](https://github.com/achrafLaaguidi/regional-carpooling), visibilité publique vérifiée par API, premier commit squelette le 30/11/2026 ; jalons et merges conservés. Plusieurs messages historiques identiques lors du durcissement Twig ; pas de réécriture. |
| README, modèle et cinq décisions justifiées | PASS | [README](../README.md), [modèle](MODELE.md), [ADR 008–012](DECISIONS.md#questions-métier-du-sujet-3-et-décisions-de-phase-2). |
| Tests, exemple d’environnement et guide d’installation | PASS | `tests/`, [exemple](../.env.example), [INSTALL](../INSTALL.md). Aucun dump, secret ni asset CSS généré à livrer. |
| Note conceptuelle d’une page en PDF | FAIL | Obligatoire, non présente parmi les livrables inspectés. À rédiger et joindre par le candidat. |
| Archive ZIP IA et son LISEZMOI | NOT RUN | Bonus facultatif ; [traces publiques](ai/phase-10-final-audit.md) disponibles, ZIP final à constituer et vérifier si souhaité. |
| Envoi du dossier à EMC | NOT RUN | Hors audit technique ; à faire par le candidat avec le lien public, le sujet 3 et la note PDF. |

**Limites restantes :** API publiques sans SLA ; authentification et
cache locaux, pas d’exploitation multi-hôte ; contrôles manuels limités
aux parcours cités ; les scanners ne prouvent pas l’absence de défaut.
