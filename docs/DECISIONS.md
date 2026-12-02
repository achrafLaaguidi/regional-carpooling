# Journal des décisions

Les ADR 001–007 concernent le socle. Les politiques de phase 2 sont des choix du projet, pas des prescriptions d'EMC.

### ADR-001 — Monolithe modulaire
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Délais courts et fonctionnalités liées au même domaine.
- **Décision :** Une application Symfony, structurée selon les conventions du framework.
- **Alternatives envisagées :** Microservices ; découpage en couches personnalisées dès l'initialisation.
- **Justification :** Un seul déploiement et des transactions locales ; moins de complexité à ce stade.
- **Conséquences :** Les modules restent des frontières logiques ; aucun service réseau additionnel.

### ADR-002 — Symfony 7.4 et MySQL 8
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Pile imposée dans le brief. Disponibilité de PHP 8.5 dans les dépôts de l'hôte.
- **Décision :** Contraindre Symfony à `7.4.*`, résoudre les dépendances avec un plancher PHP 8.2 et configurer Doctrine pour MySQL 8.4, utf8mb4 et InnoDB.
- **Alternatives envisagées :** Symfony 8 ; SQLite pour remplacer MySQL en développement.
- **Justification :** Respect de la série demandée et environnement de base cohérent avec les futures transactions. PHP 8.5 a été utilisé sans installation système.
- **Conséquences :** `pdo_mysql` est requis ; la version déclarée doit correspondre au serveur utilisé. Le lock n'avait pas encore été exécuté sur PHP 8.2 (voir ADR-026).

### ADR-003 — Rendu Twig côté serveur
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** L'application web commence par une page de vérification.
- **Décision :** Contrôleurs Symfony et templates Twig. Reporter le choix d'intégration de Bootstrap à la phase d'interface.
- **Alternatives envisagées :** SPA distincte ; HTML construit dans un contrôleur.
- **Justification :** Séparation simple entre traitement HTTP et présentation, sans chaîne JavaScript.
- **Conséquences :** Pas d'EasyAdmin, de bibliothèque front ni de paquet d'intégration externe en phase 1.

### ADR-004 — Configuration par environnement
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Développement local, déploiement futur et isolation des tests.
- **Décision :** Valeurs neutres suivies ; secrets dans `.env.local` ou l'environnement déployé. Compte MySQL dédié, URL de test distincte et injoignable par défaut ; debug désactivé en production.
- **Alternatives envisagées :** Identifiants suivis ou réutilisation de la base de développement pour les tests.
- **Justification :** Éviter la publication d'identifiants et les écritures de test sur un environnement réel.
- **Conséquences :** Les futurs tests d'intégration nécessitent une base et un compte dédiés ; le conteneur de validation n'est pas un déploiement.

### ADR-005 — Historique Git incrémental
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Le dépôt existait déjà, sans commit, sur `master`.
- **Décision :** Conserver sa branche et son remote ; committer d'abord le squelette validé, puis chaque jalon après contrôle de l'index.
- **Alternatives envisagées :** Renommer la branche ; un seul commit en fin de phase.
- **Justification :** Préserver la configuration et retracer le développement réel.
- **Conséquences :** Suivre les fichiers de verrouillage et vérifier les fichiers privés avant publication.

### ADR-006 — Tests proportionnés au périmètre
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Aucune règle métier ni donnée métier n'existe encore.
- **Décision :** PHPUnit 11.5 et `WebTestCase` pour démarrer Symfony et contrôler l'accueil, sans MySQL. Ajouter les autres catégories de tests lorsqu'elles ont un objet.
- **Alternatives envisagées :** Contrôle manuel seul ; tests factices sur des entités inexistantes.
- **Justification :** Vérifier le flux HTTP, Twig et le démarrage avec peu de dépendances.
- **Conséquences :** Pas de couverture des règles ni de CI en phase 1. PHPUnit 11.5 préserve le plancher PHP 8.2.

### ADR-007 — Contrôleurs fins
- **Date :** 30 novembre 2026
- **Statut :** Adoptée
- **Contexte :** Les futurs cas métier combineront disponibilité, concurrence et autorisation.
- **Décision :** Garder l'adaptation HTTP dans les contrôleurs, utiliser des services pour les opérations métier, des repositories pour les requêtes et des transactions pour les écritures concurrentes.
- **Alternatives envisagées :** Règles dispersées dans les contrôleurs ; couche d'abstractions anticipée.
- **Justification :** Tester et faire évoluer le métier séparément de la présentation.
- **Conséquences :** Aucun service ou repository vide n'est créé à ce stade.

## Questions métier du sujet 3 et décisions de phase 2

Les trois sources officielles Markdown locales ont été lues. Les cinq
réponses exigées sont les ADR 008 à 012, dans l’ordre de l’énoncé :
réutilisation des places, prix d’une portion, verrouillage de l’itinéraire,
réservation de plusieurs places, auteurs et moment des avis. Les intitulés,
réponses et justifications historiques sont conservés ci-dessous.

### ADR-008 — Une place libérée à une étape intermédiaire peut-elle être revendue ?
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** les trajets comportent des réservations partielles.
- **Décision :** oui ; intervalle demi-ouvert et capacité calculée par segment.
- **Alternatives envisagées :** compteur global ou inventaire de sièges numérotés.
- **Justification :** réutilisation sans double comptage et sans gestion de sièges physiques.
- **Conséquences :** disponibilité d'une portion = minimum de ses segments.
- **Implémentation :** modèle et tests de données P2 ; service transactionnel P4.

### ADR-009 — Comment se calcule le prix d'une portion ?
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** le conducteur fixe les prix ; OSRM fera plus tard une suggestion.
- **Décision :** somme des segments × quantité, en centimes MAD entiers ; instantané de réservation, plafonné à 100 000 000 centimes.
- **Alternatives envisagées :** prix fixe par trajet, prorata, flottants.
- **Justification :** prix explicite pour chaque étape et historique stable.
- **Conséquences :** réévaluer le devis sous verrou à la confirmation future ; aucun appel réseau.
- **Implémentation :** types, bornes et instantané P2 ; confirmation P4 ; suggestion en phase API.

### ADR-010 — Que se passe-t-il si le conducteur change un horaire ou supprime une étape ?
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** protéger l'itinéraire acheté, même après annulation d'une réservation.
- **Décision :** itinéraire, véhicule, horaires, tarifs et capacité modifiables avant la première confirmation seulement, avec validation ; conserver le marqueur permanent. Annuler le trajet plutôt que modifier un trajet verrouillé.
- **Alternatives envisagées :** replanification consentie, verrou limité aux réservations actives.
- **Justification :** prévisibilité et absence de réécriture historique.
- **Conséquences :** mutations publiques différées ; confirmation et modifications utiliseront le verrou Trip.
- **Implémentation :** marqueur P2 ; édition et verrou transactionnel P4.

### ADR-011 — Un passager peut-il réserver plusieurs places ?
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** un compte peut voyager avec des accompagnants.
- **Décision :** oui ; quantité entière positive limitée sur chaque segment ; conducteur exclu de son propre trajet.
- **Alternatives envisagées :** un billet par compte ou un compte par accompagnant.
- **Justification :** une référence et un payeur par réservation.
- **Conséquences :** pas d'identité ni d'avis distinct pour les accompagnants.
- **Implémentation :** quantité et identité P2 ; vérification de capacité P4.

### ADR-012 — Qui note qui, et quand ?
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** l'avis doit correspondre à une expérience réelle.
- **Décision :** trajet et réservation terminés ; conducteur et compte passager se notent de 1 à 5, une fois par auteur/réservation.
- **Alternatives envisagées :** avis unilatéraux ou ouverts à tous après le trajet.
- **Justification :** éviter les avis d'inconnus ou après annulation.
- **Conséquences :** deux avis valides au maximum ; moyenne dérivée.
- **Implémentation :** invariants et unicité P2 ; autorisation et soumission P4.

### ADR-013 — Annulations et remboursements
- **Date :** 30 novembre 2026. **Statut :** décision historique, partiellement supersédée par ADR-020 le 1er décembre 2026.
- **Contexte :** le sujet demande des règles distinctes sans fixer de seuil.
- **Décision :** passager avant son embarquement : remboursement complet à ≥24 h, sinon 50 % arrondis au centime inférieur (`intdiv(montant, 2)`). Un résultat nul ne génère pas de mouvement. Conducteur avant le départ du trajet : annulation des réservations actives et remboursement complet des sommes payées. À l'heure limite, refus. Restriction historique (supersédée pour les passagers par ADR-020) : le MVP excluait aussi les annulations après le départ initial, même avant un embarquement intermédiaire.
- **Alternatives envisagées :** appliquer le même barème à tous ou autoriser après départ.
- **Justification :** règle déterministe, adaptée à l'impact pour le passager.
- **Conséquences :** aucun effacement ; statuts et montants locaux distincts. L’exclusion historique après départ pour les passagers n’est plus applicable (ADR-020).
- **Implémentation :** historique et exemples P2 ; règles complètes et tests P4.

### ADR-014 — UTC et calendrier local
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** Marrakech et Agadir partagent le fuseau de présentation, pas un décalage fixe.
- **Décision :** heure UTC, à la seconde, pour persister et comparer ; convertir vers `Africa/Casablanca` pour afficher. L'entrée future refusera une heure locale inexistante ou exigera un décalage explicite en cas d'ambiguïté ; vérifier puis convertir en UTC.
- **Alternatives envisagées :** stocker des horaires muraux ou coder +01:00.
- **Justification :** chronologie et seuil de remboursement indépendants des changements de fuseau.
- **Conséquences :** premier arrêt sans arrivée, dernier sans départ, arrivée ≤ départ en escale, et durée strictement positive entre étapes.
- **Implémentation :** normalisation et validation P2 ; saisie/affichage ultérieurs.

### ADR-015 — Contraintes et concurrence
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** Doctrine ne représente pas les CHECK MySQL ; un trajet offre une capacité partagée.
- **Décision :** FK simples restrictives et CHECK nommés dans la migration ; validation de la cohérence entre référents dans le modèle. En phase 4, verrou Trip et relecture fraîche en READ COMMITTED pour toutes les opérations touchant la capacité.
- **Alternatives envisagées :** FK composites redondantes avec les associations ORM ; compteur de places ; verrouiller seulement les réservations déjà présentes.
- **Justification :** mappings simples et protection explicite de l'intervalle, y compris lorsqu'aucune réservation ne préexiste.
- **Conséquences :** SQL direct peut contourner les règles inter-entités ; garder et tester séparément les CHECK après chaque migration.
- **Implémentation :** schéma et contrôles P2 ; gestion des courses et retries P4.

### ADR-016 — Développement et test sur MySQL
- **Date :** 30 novembre 2026. **Statut :** adoptée.
- **Contexte :** reproduire les contraintes et éviter tout test sur les données de développement.
- **Décision :** une instance MySQL 8.4 persistante, locale ; deux bases et comptes cloisonnés. Seule la commande de chargement en mode `--append` est documentée ; la fixture refuse tout schéma métier non vide.
- **Alternatives envisagées :** une même base, deux serveurs ou SQLite.
- **Justification :** permissions de base distinctes, compatibilité et peu d'infrastructure.
- **Conséquences :** les essais DB nécessitent le provisionnement local ; pas de configuration de livraison.
- **Implémentation :** P2.

## Phase 3 — Administration

### ADR-017 — EasyAdmin et périmètre du back-office
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Contexte :** terminer le niveau 1 sans anticiper les workflows métier.
- **Décision :** EasyAdmin 5.10.4, routes dédiées, interface française, listes et détails pour neuf entités ; préparation et édition contrôlées des brouillons.
- **Alternatives envisagées :** CRUD générique en écriture ou back-office entièrement sur mesure.
- **Justification :** réutiliser la pagination, les filtres et la présentation sans confier les invariants à l’éditeur générique.
- **Conséquences :** actions génériques d’écriture et autocomplétion désactivées ; pas d’interface publique nouvelle.
- **Implémentation :** phase 3.

### ADR-018 — Identité, session et provisionnement administrateur
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Contexte :** protéger les routes d’administration avant l’authentification publique de phase 6.
- **Décision :** réutiliser User et son e-mail normalisé ; pare-feu stateful limité à /admin, contrôle ROLE_ADMIN sur la route et le contrôleur, sessions migrées à la connexion, CSRF et limitation des tentatives ; création interactive par CLI.
- **Alternatives envisagées :** table administrateur séparée, comptes en mémoire, mot de passe fixe dans des fixtures.
- **Justification :** aucun nouveau schéma, aucun identifiant partagé, aucun changement de privilège par formulaire.
- **Conséquences :** un compte existant n’est jamais promu ; les redirections de connexion sont locales ; pas de récupération de mot de passe à ce stade.
- **Implémentation :** phase 3 ; authentification publique différée.

### ADR-019 — Écritures explicites et historique protégé
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Contexte :** un formulaire lié directement à Doctrine peut modifier un objet avant un contrôle de persistance.
- **Décision :** formulaires sur données indépendantes et champs explicitement autorisés, méthodes du domaine après validation, verrou d’écriture sur Trip et relecture en READ COMMITTED avant toute modification d’un brouillon existant.
- **Alternatives envisagées :** cacher les boutons d’édition, autoriser tout CRUD, verrou basé uniquement sur l’objet déjà hydraté.
- **Justification :** les contrôles restent exécutés par URL directe et en cas de mise à jour concurrente ; les instantanés financiers ne changent pas.
- **Conséquences :** réservations, paiements et avis en lecture seule ; suppression réservée aux villes et véhicules sans référence, avec FK restrictive ; pas de suppression d’étape ou de segment ni de changement de propriétaire de véhicule.
- **Implémentation :** phase 3 ; services transactionnels de réservation et transitions métier en phase 4.

### ADR-020 — Annulation jusqu’à l’embarquement individuel
- **Date d’approbation :** 1er décembre 2026, approbation explicite du propriétaire. **Statut :** adoptée ; remplace la restriction historique d’ADR-013 pour les passagers.
- **Contexte :** plusieurs heures peuvent séparer le départ initial de l’embarquement à une escale.
- **Décision :** seul le passager titulaire d’une réservation confirmée peut l’annuler, strictement avant le départ de son arrêt d’embarquement. Trajets PUBLISHED et IN_PROGRESS admissibles ; DRAFT, COMPLETED et CANCELLED exclus. Au moins 86 400 secondes restantes, y compris exactement 24 h : remboursement intégral. De 1 à 86 399 secondes : `intdiv(totalEnCentimes, 2)`. À l’heure d’embarquement : refus. Un remboursement nul n’ajoute aucun mouvement.
- **Exemple :** départ Agadir 08:00, embarquement Marrakech 11:00, décision 10:00 : 50 %, libération du segment futur et maintien du trajet IN_PROGRESS.
- **Conducteur :** départ initial comme limite stricte pour le trajet publié ; le brouillon suit son cycle existant. Rembourser intégralement les réservations actives payées et ne pas modifier les annulations passagères déjà finalisées (interprétation MVP retenue pour l’implémentation).
- **Alternatives envisagées :** départ initial comme limite universelle (ancienne restriction) ou calcul jusqu’à l’embarquement individuel.
- **Justification :** le passager non encore embarqué peut libérer sa capacité, sans annuler le trajet ni réécrire les écritures déjà finalisées.
- **Conséquences :** aucun déverrouillage de l’itinéraire ; pas de répétition financière ni d’action administrative directe.
- **Implémentation :** phase 4 ; tests de seuil, propriété, atomicité et escale.

### ADR-021 — Verrou partagé et contexte ORM frais
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Contexte :** CRUD brouillon, réservation, annulation, cycles et avis doivent relire le même état.
- **Décision :** un verrou de ligne Trip, READ COMMITTED limité à la transaction, contexte ORM réinitialisé sous verrou. Les paiements participent à la transaction de l’appelant. Les réservations actives sont traitées par ID croissant.
- **Alternatives :** compteur global, verrou distribué, isolation de session, réessai automatique.
- **Conséquences :** pas de mutation du même trajet en parallèle ; aucun verrou global. Conflit temporaire explicite sur deadlock/timeout. Présenter un nouveau contexte si Doctrine a fermé l’ancien.

### ADR-022 — Confirmation atomique et échéance de réservation
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Décision :** nouvelles réservations sur trajet PUBLISHED avant le départ initial. Uniquement CONFIRMED consomme la capacité active. Les attentes héritées ne réservent pas de siège ; les réservations terminées restent historiques. Le simulateur sans réseau n’introduit pas d’échec aléatoire ; si refusé, toute la création est annulée.
- **Alternatives :** blocage temporaire de sièges, paiement séparé, réservation jusqu’à chaque arrêt.
- **Justification :** éviter les états partiels ; distinguer l’échéance de réservation de l’échéance passager d’ADR-020.
- **Conséquences :** prix figé, référence aléatoire protégée par SQL, pas d’idempotence de la demande publique. Ajouter une clé de demande avant d’exposer un flux soumis aux rejouements.

### ADR-023 — Clôture et avis symétriques
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Décision :** départ et clôture explicites par le propriétaire aux horaires prévus ; la clôture termine les réservations confirmées payées, sans toucher aux annulations ni attentes héritées. Pas de suivi de présence. L’auteur d’un avis et son destinataire sont dérivés du couple conducteur/passager ; unicité par réservation/auteur.
- **Alternatives :** transitions automatiques, vérification GPS ou destinataire choisi par le client.
- **Justification :** préserver l’historique et empêcher les avis non autorisés sans ajouter d’infrastructure.
- **Conséquences :** aucune transition automatique, interface de dépôt et authentification publique différées.

## Phase 5 — Validation du moteur

### ADR-024 — Concurrence observable et conflits temporaires
- **Date :** 1er décembre 2026. **Statut :** stratégie de validation appliquée ; politique métier inchangée.
- **Décision :** utiliser MySQL/InnoDB réel et des processus PHP indépendants avec barrières bornées ; vérifier les attentes côté MySQL et les écritures committées par une autre connexion. Garder un test de stress borné et rejouable.
- **Conséquences :** timeout et deadlock sur le chemin de réservation restent des conflits temporaires explicites, sans nouvelle tentative automatique. Les échecs observés laissent la session à son isolation d’origine ; la reprise validée utilise un contexte neuf. Pas de changement de verrou ou d’isolation globale.

### ADR-025 — Idempotence avant réservation publique
- **Date :** 1er décembre 2026. **Statut :** implémentée et vérifiée en phase 7 avant l’ouverture des mutations publiques.
- **Constat :** deux appels métier identiques créent deux réservations payées si les places le permettent. La protection contre la surréservation n'identifie ni un double clic ni une réponse réseau perdue. Une seconde réservation volontaire doit rester possible.
- **Conception :** identifiant d'opération (UUID client) lié au compte passager authentifié côté serveur, jamais à un compte fourni par le client. Stocker une empreinte versionnée des quatre valeurs normalisées (trajet, arrêt d'embarquement, arrêt de débarquement et quantité). La migration `Version20261201170000` crée `booking_request` avec clé primaire `(passenger_id, operation_id)`, empreinte non nulle, `UNIQUE(booking_id)`, FK restrictives vers le passager et la réservation. Les réservations historiques restent inchangées.
- **Concurrence :** réserver/verrouiller la clé de demande avant le verrou Trip dans un ordre commun à tous les écrivains. Sous la même transaction, enregistrer le lien avec la réservation et son paiement avant commit ; un éventuel lien provisoire nul n'est admis qu'avant commit. Une erreur annule aussi la prise de clé. Un rejeu identique relit la réservation d'origine depuis la base d'écriture, sans reconsommer de place, même si l'état a changé depuis ; une empreinte différente renvoie un conflit. Des identifiants différents permettent des réservations intentionnelles distinctes. Un conflit temporaire se traite avec la **même clé** côté client, pas par réessai aveugle du serveur.
- **Critères à vérifier en phase 7 :** double clic, succès committé mais réponse perdue, rejeux simultanés du même compte (même trajet et trajets différents), paramètres modifiés, comptes distincts et rollback paiement. Les clés validées sont conservées avec l’historique, sans expiration ni purge automatique ; la migration est irréversible. Le navigateur conserve la clé après soumission jusqu’à lecture du reçu dans le même onglet.

### ADR-026 — Exécution sur PHP 8.2
- **Date :** 1er décembre 2026. **Statut :** vérifié pour PHP CLI 8.2.36 en conteneur temporaire, avec la base MySQL de test déjà isolée.
- **Décision :** conserver la cible Composer 8.2.0 et les versions de paquets verrouillées. Déclarer `ext-intl` obligatoire : la plateforme Composer initiale passait sans l'extension alors qu'EasyAdmin échouait sur ses champs de date.
- **Conséquences :** validation de plateforme, compilation Symfony et exécution réelle de PHPUnit, avec le même runtime pour les processus enfants. Pas de modification de PHP sur l'hôte ni de déploiement applicatif Docker.

## Phase 6 — Authentification publique

### ADR-027 — Comptes publics et séparation des sessions
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Identité :** réutiliser `User` et l’unicité MySQL sur l’e-mail normalisé. L’inscription ne prend que prénom, nom, e-mail et mot de passe confirmé. Un compte créé publiquement reçoit seulement `ROLE_USER` ; conducteur et passager sont des relations métier, pas des privilèges. Symfony valide et hache le mot de passe (minimum 15 caractères, maximum 72 octets, sans NUL). L’index décide en cas de course. Création et doublon ont la même redirection et le même message, sans écraser le compte existant. Les soumissions valides sont limitées à dix par minute et par IP.
- **Sessions :** même fournisseur Doctrine, deux pare-feux avec contextes distincts, `/admin` prioritaire et toujours réservé à `ROLE_ADMIN`. CSRF distinct par opération, limitation de connexion Symfony (cinq tentatives par minute par clé locale, et limite par réseau), échecs génériques et redirections vers des routes fixes. La session est régénérée après connexion et invalidée à la déconnexion. Le cookie est exclusivement HTTPS en production. La sérialisation ne stocke pas le hash de mot de passe complet dans la session ; Symfony utilise son empreinte de comparaison pour invalider une session après un changement du mot de passe.
- **Profil :** seule l’identité de la session peut modifier ses prénom et nom ; l’adresse et les attributs privilégiés ne sont pas éditables. Aucun identifiant fourni par le client ne sélectionne un acteur métier. Le rôle administrateur n’ajoute pas de dérogation aux contrôles de propriété.
- **Limites :** pas de preuve de possession d’e-mail ni de récupération de mot de passe. Le stockage des sessions et limiteurs doit être partagé si un déploiement utilise plusieurs instances. Cette phase n’ouvrait pas les mutations métier. Voir ADR-025 et ADR-028 pour leur ouverture en phase 7.

## Phase 7 — Produit public

### ADR-028 — Offre publique et protection des parcours
- **Date :** 1er décembre 2026. **Statut :** implémentée.
- **Recherche :** filtrer sur l’arrêt d’embarquement dans l’intervalle UTC correspondant au jour demandé en `Africa/Casablanca`, avec une destination postérieure. Exclure trajets non publiés et départs initiaux atteints. Paginer par heure d’embarquement puis ID ; agréger les réservations et charger arrêts et segments par lots. Disponibilité et prix restent consultatifs tant qu’une réservation n’est pas confirmée sous verrou.
- **Mutations :** identité issue de la session, CSRF et champs explicitement autorisés. Les brouillons sont modifiables sous le même verrou Trip qu’EasyAdmin ; les itinéraires publiés restent figés. Le remplacement ne touche qu’un brouillon sans références bloquantes et se fait atomiquement. Deux à douze étapes dans le formulaire public ; décalage horaire explicite pour lever les ambiguïtés de saisie.
- **Confidentialité :** profils avec nom et avis reçus, pas d’e-mail, de rôle, d’immatriculation ni de données financières privées. Les listes de passagers d’un trajet n’exposent que les noms, portions et quantités utiles au conducteur. Les services gardent l’autorité sur la propriété, l’éligibilité, le prix, les annulations et le destinataire des avis.

## Phase 8 — Cartographie et services externes

### ADR-029 — Géocodage et routage à la demande
- **Statut :** implémentée. Géocodage Nominatim (ville seule, pays `ma`) via action administrative CSRF. Accepter une localité marocaine au nom concordant ; préférer une localité à sa frontière administrative, refuser les ambiguïtés restantes. Les coordonnées existantes ou ajoutées pendant l’appel restent intactes. Pas de recherche de personne, d’adresse privée, d’autocomplétion ni de traitement en masse.
- **Routage :** OSRM voiture, GeoJSON simplifié et tronçons associés aux positions consécutives. Géocodages et routes valides conservés 90 jours, par fournisseur et requête normalisée ou coordonnées ordonnées. Un GET ne contacte jamais les fournisseurs. Les étapes textuelles restent la solution de repli ; aucune distance à vol d’oiseau. Les distances appliquées restent dans `TripSegment.distanceMeters` ; géométrie et durée sont en cache uniquement.
- **Transport :** HTTPS, hôtes approuvés par configuration, destinations privées et redirections bloquées, réponse et délai bornés. Réservation de quota partagée dans MySQL et verrou non bloquant par fournisseur ; attendre au moins une seconde après la réponse, appliquer la temporisation sur HTTP 429. Pas d’HTTP dans une transaction SQL. Lien d’attribution visible, Leaflet 1.9.4 local, tuiles à la demande avec cache navigateur ; voir les politiques liées dans le README.
- **Usage :** démo modérée, pas de garantie de service ni de charge. Ne transmettre que noms de ville ou coordonnées de centres-villes, pas l’identité des usagers ni les réservations. La navigation externe (tuiles) comporte les métadonnées HTTP ordinaires.

### ADR-030 — Prix routier indicatif et consentement
- **Statut :** implémentée. Hypothèse projet : 50 centimes MAD/km/passager par défaut. Arrondir chaque tronçon au centime le plus proche, demi vers le haut, en arithmétique entière ; le total est la somme des tronçons avec plafond `Money`.
- **Écriture :** propriétaire uniquement, brouillon non verrouillé, choix explicite (distances seules, suggestion, prix ajustés). Aperçu calculé hors transaction. L’empreinte lie trajet, étapes, horaires, coordonnées, tronçons, prix existants, métriques proposées et barème. Après verrou Trip, les villes sont relues sous verrou partagé dans l’ordre des ID ; toute modification rend l’aperçu caduc. Pas de changement des règles d’annulation, d’idempotence, de l’authentification ou de l’historique financier.

## Phase 9 — Livraison reproductible

### ADR-031 — Runtime et réseau
- **Statut :** implémentée. PHP 8.2/Apache en conteneur non-root, racine
  `public/`, Symfony prod sans debug, démarrage vérifié sur volume neuf.
  Les dépendances issues du lock et les assets EasyAdmin sont construits
  séparément ; ni Composer ni dépendances de développement dans l’image
  runtime. Contexte de build sur liste autorisée, y compris licence Leaflet.
- **Réseau :** MySQL n’a aucun port publié ; init et MySQL utilisent un
  réseau interne. L’application publie uniquement sur le loopback et
  garde un accès sortant pour les providers configurés. Vérification
  MySQL par son compte applicatif, puis santé HTTP/SQL.
- **Limite :** mono-hôte, HTTPS requis avant exposition ; caches et sessions
  locaux, sauvegardes opérationnelles à planifier. Le Compose de développement
  et ses volumes ne sont pas utilisés par la livraison.

### ADR-032 — Initialisation explicite et secrets
- **Statut :** implémentée. Le service ponctuel attend MySQL et détient un
  verrou nommé pendant les migrations et l’initialisation. L’application
  attend sa fin réussie. Les trois migrations historiques restent inchangées.
- **Démonstration :** uniquement sur la paire schéma/compte dédiée et avec
  opt-in explicite, sous transaction et après contrôle des tables vides.
  Réutiliser le jeu de 11 réservations existant et activer les deux membres
  liés ; provisionner un admin séparé. Aucune réinitialisation de comptes
  existants ni purge. L’autre mode ne crée aucun compte.
- **Secrets :** génération OpenSSL, fichiers privés hors Git et hors image ;
  mots de passe démo uniquement côté init, mot de passe root MySQL uniquement
  côté DB. Le runtime conserve les cookies sécurisés.

### ADR-033 — CI minimale
- **Statut :** implémentée. Actions épinglées, permissions lecture seule,
  PHP 8.2 et MySQL 8.4 avec identifiants éphémères dédiés. Cache des archives
  Composer et installation verrouillée ; audit, migrations, schéma, linters,
  PHPUnit, build Docker et validation Compose. Pas d'appel aux services
  cartographiques ni de publication d'image.


## Phase 9.5 — Refonte de l’interface publique

### ADR-034 — Interface Twig et système visuel

- **Statut :** implémentée. Émeraude, fond ivoire, accents ambre et
  typographie système. Les cartes, frises, pastilles, formulaires, états
  vides et la pagination s’appuient sur des styles ou partiels communs.
- **Accessibilité :** navigation mobile clavier avec retour du focus à la
  fermeture, liens toujours disponibles sans JavaScript, lien d’évitement,
  erreurs de champ liées via les attributs ARIA du thème Symfony, focus
  visible et réduction des animations. Pas de dépendance d’interface ni
  de changement des parcours, protections ou mutations.
- **Données :** la note publique du conducteur dans les résultats provient
  d’une seule agrégation en lecture pour les conducteurs de la page. Le
  calcul, l’ordre et la pagination de la recherche ne changent pas.

### ADR-035 — Tailwind compilé hors du runtime

- **Statut :** implémentée. Tailwind et son CLI sont épinglés à 4.3.5,
  installés depuis le lock. Les classes sont détectées dans Twig et les
  JS publics. Le CSS minifié est construit dans une étape Node 24 et copié
  seul dans les images PHP, avec vérification des sélecteurs et de
  l’absence de Node/npm dans le runtime par la CI.
- **Isolation :** pas de Preflight global ni de CDN. Le thème public n’est
  pas chargé par EasyAdmin ; le CSS d’EasyAdmin et les assets Leaflet restent
  indépendants. Pour un serveur PHP local sans Docker, générer les styles
  avant de lancer l’application.
