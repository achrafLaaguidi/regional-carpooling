# Journal des décisions

Ces décisions portent sur le socle. Elles n'approuvent aucune règle métier.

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
- **Conséquences :** `pdo_mysql` est requis ; la version déclarée doit correspondre au serveur utilisé. Le lock n'a pas été exécuté sur PHP 8.2.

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

## Questions métier à valider en phase 2

| Question reprise du brief | Statut |
| --- | --- |
| Une place libérée à une étape intermédiaire peut-elle être revendue pour la suite du trajet ? | En attente de validation |
| Comment se calcule le prix d'une portion de trajet ? | En attente de validation |
| Que se passe-t-il quand le conducteur modifie un horaire ou supprime une étape après des réservations ? | En attente de validation |
| Un passager peut-il réserver plusieurs places en une fois ? | En attente de validation |
| Qui note qui, et quand ? | En attente de validation |
