# Instructions de développement

## Contexte et périmètre

Plateforme de covoiturage régional au Maroc, sujet 3 du challenge EMC PFE.
Consulter `README.md`, `docs/MODELE.md` et `docs/DECISIONS.md`, ainsi que les
documents officiels s'ils sont disponibles. Lire le code et la documentation
existants avant toute modification. Respecter la phase autorisée ; ne pas
implémenter de fonctionnalité sans rapport. En audit final, limiter les
changements aux défauts confirmés, aux tests de régression et à la documentation.

## Socle et conventions

- Symfony 7.4, PHP ≥ 8.2, MySQL 8, Doctrine ORM et Migrations, Git et dépôt GitHub
  public. Rendu Twig, tests PHPUnit. Ne pas ajouter de dépendance sans justification.
- Monolithe modulaire suivant les conventions Symfony. Contrôleurs minces, règles
  métier dans les services, requêtes dans les repositories, invariants dans le
  domaine. Isoler les API externes ; protéger les futures écritures concurrentes
  par des transactions. Appliquer l'autorisation côté serveur.
- Privilégier l'injection de dépendances et l'autowiring. PSR-4, PSR-12,
  `declare(strict_types=1)` pour le nouveau code applicatif, noms du code et messages
  de commit en anglais, documentation et interface en français.
- Préserver les changements de l'utilisateur. Demander une clarification pour
  toute décision métier ou d'architecture importante.

## Sécurité, tests, documentation et Git

- Ne jamais exposer de secrets. Utiliser l'environnement ou des fichiers locaux
  ignorés. En production, désactiver le debug. Ne jamais tester sur la base de
  développement ou de production.
- Vérifier l'identité du compte et du schéma de test avant toute écriture.
  Charger les fixtures uniquement sur un schéma métier vide, avec `--append`.
- Ne pas activer une écriture EasyAdmin générique ou une action qui
  contourne le domaine. Préserver les formulaires explicites, le contrôle
  côté serveur. Toute mutation de trajet, capacité, réservation, paiement
  ou avis correspondant passe par le protocole partagé de TripTransaction.
- Les migrations sont la source du schéma. Préserver les CHECK MySQL nommés,
  que Doctrine ne compare pas ; les vérifier par les métadonnées et des rejets SQL.
- Ajouter les tests utiles et exécuter les validations pertinentes (PHPUnit,
  linters, vérifications Composer). Ne jamais déclarer un test réussi sans
  l'avoir lancé et ne jamais inventer de sortie de commande.
- Actualiser la documentation lorsque les décisions métier ou d'architecture
  changent. Distinguer une proposition d'une règle validée ; consigner les
  blocages et le travail incomplet.
- Vérifier l'index pour exclure secrets, documents privés et fichiers générés.
  Créer de petits commits cohérents, garder les fichiers verrouillés de
  dépendances et ne jamais réécrire l'historique Git.

## Critères de fin d'une tâche

Le périmètre est respecté ; le code et les tests sont revus ; les vérifications
exécutées et leurs résultats réels sont rapportés ; la documentation est à jour ;
les changements sont versionnés si possible ; les blocages sont explicites.
