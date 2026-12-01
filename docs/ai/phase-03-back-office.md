# Trace IA — Phase 3 : administration

**Date :** 1er décembre 2026. **Périmètre :** back-office EasyAdmin, sécurité
administrateur et écritures limitées aux objets de référence et aux brouillons.
Le prompt original est conservé dans `.ai-local/phase-03-prompt.md`, ignoré.
Les sources officielles Markdown ont été consultées localement, sans publier
leurs fichiers. Le propriétaire a autorisé les commandes nécessaires au projet.

## Choix et suggestions écartées

- EasyAdmin 5.10.4 en production, retenu après consultation des contraintes
  de la version et résolution à blanc sur la plateforme Composer PHP 8.2.
  Le verrou Symfony 7.4 est conservé ; aucun paquet existant n’a été mis à jour.
- Pare-feu dédié, fournisseur Doctrine, contrôle ROLE_ADMIN et provisioning
  interactif. Pas de compte par défaut, de promotion automatique ou de
  mot de passe transmis sur la ligne de commande.
- CRUD EasyAdmin en lecture et formulaires explicites pour les mutations.
  Les approches « masquer les boutons », lier le formulaire à l’entité ORM
  puis vérifier en fin de commande, et autoriser la suppression en lot ont
  été rejetées. Le verrou du trajet est lu de nouveau sous transaction.
- Aucune suppression d’étape, de segment ou de trajet. Les réservations,
  paiements et avis restent en lecture seule pour ne pas simuler des
  opérations transactionnelles non implémentées.

## Exécution et validation observées

| Commandes / contrôles | Résultats |
| --- | --- |
| Inventaire Git, vérification Compose et `php bin/phpunit` initial | 11 commits, MySQL 8.4.13 en bonne santé, deux comptes distincts ; 34 tests et 335 assertions. |
| `composer show … v5.10.4 --all`, `composer require … --dry-run`, installation et audit | EasyAdmin 5.10.4 et composants requis installés ; audit Composer sans avis. |
| `debug:router`, `debug:config security`, linters | Neuf CRUD, login public, logout POST, limite 5 essais/minute, migration de session et CSRF ; conteneur, YAML et Twig valides. |
| `composer install --no-dev` dans une copie de travail temporaire | Conteneur prod compilé et neuf listes EasyAdmin enregistrées ; pas de bundle de fixtures ni de route UI Kit. |
| `doctrine:schema:validate`, `doctrine:migrations:status`, nouveau `diff`, métadonnées MySQL | Schémas dev et test synchronisés ; migration initiale intacte, 16 FK, 11 unicités, 18 CHECK ; aucune dérive. |
| `php bin/phpunit` final | 47 tests, 909 assertions, aucun échec ni test ignoré. Les tests d’administration utilisent uniquement le schéma MySQL de test. |
| Serveur PHP local + Google Chrome 158 headless, profil éphémère | Accueil, connexion, dashboard et CSS, 9 listes, 3 détails, création d’une ville et logout confirmés. Provisionnement interactif testé ; données retirées du schéma test. |

## Problèmes et corrections

1. EasyAdmin réserve déjà l’identifiant d’action `edit`. Les actions
   spécifiques utilisent des identifiants distincts et les actions génériques
   restent désactivées. Le routeur a aussi révélé un UI Kit de développement ;
   son enregistrement a été désactivé.
2. Un POST batch sans structure valide est rejeté par le résolveur avec 400,
   avant le contrôle de l’action. Le test vérifie maintenant le refus 403
   d’une requête bien formée. Le test d’échappement relit les données sans
   réutiliser l’instance d’avis déjà en mémoire.
3. Le cache non-debug de test était antérieur aux nouveaux services ; il
   a été régénéré. ChromeDriver n’a pas créé de session ; le même parcours
   a ensuite réussi en pilotant Chrome directement avec DevTools sur localhost.
4. Le handler Symfony par défaut peut consulter un chemin d’échec fourni
   dans la requête. Le handler d’administration redirige vers une route
   locale fixe, sans utiliser ce paramètre. Les succès ont aussi une cible fixe.

## Limites

Pas d’exécution isolée sous PHP 8.2 durant cette phase. Les permissions et
les écritures administratives ne constituent pas un test de concurrence
sur les réservations. L’ambiguïté de l’annulation avant un embarquement
intermédiaire, après le départ initial, est consignée dans ADR-020.
