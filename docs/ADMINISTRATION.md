# Guide d’administration

## Première connexion

1. Préparer MySQL et appliquer les migrations comme indiqué dans le [README](../README.md).
   Charger les fixtures avant de créer le compte, uniquement si le schéma métier est vide.
2. Dans un terminal, lancer :

   ```bash
   php bin/console app:admin:create admin@example.test
   ```

   Cette adresse est un exemple, pas un compte préexistant. Le programme
   demande prénom, nom, mot de passe masqué (15 à 72 octets) et confirmation.
   Il refuse le mode non interactif et ne promeut pas un compte déjà présent.
   Aucun mot de passe ne doit être transmis en argument. Le compte s’ajoute aux
   huit utilisateurs de démonstration ; les fixtures ne fournissent pas de connexion.
   Un futur provisionnement automatisé devra utiliser un coffre de secrets et un
   canal d’entrée dédié ; aucun mode non interactif n’est livré.
3. Lancer `php -S 127.0.0.1:8000 -t public` puis ouvrir
   <http://127.0.0.1:8000/admin/login>. Se connecter avec le compte créé.
   Quitter par **Déconnexion**, puis confirmer. Le menu et le tableau de bord
   utilisent des formulaires POST protégés par CSRF pour fermer la session.

Le fournisseur Doctrine retrouve le compte par e-mail normalisé. Symfony
hache les mots de passe et limite les échecs de connexion. Le message d’erreur
ne distingue pas une adresse inconnue d’un mot de passe incorrect. Les cookies
de session sont HttpOnly, SameSite=Lax et Secure en HTTPS ; servir le
back-office en HTTPS hors développement local.

## Navigation et permissions

Le tableau de bord présente des comptages SQL de comptes, véhicules, villes,
trajets (dont publiés et terminés), réservations confirmées et avis. Le menu
conduit au référentiel, aux trajets, à leur historique ou à l’accueil public.
Toutes les opérations ci-dessous requièrent `ROLE_ADMIN`.

| Objet | Liste et détail | Création | Modification | Suppression |
| --- | --- | --- | --- | --- |
| Utilisateur | Oui | CLI seulement | Prénom et nom | Non |
| Ville | Oui | Oui | Nom et coordonnées ; slug stable | Si inutilisée |
| Véhicule | Oui | Oui | Marque, modèle et couleur | Si inutilisé, y compris historiquement |
| Trajet | Oui | Brouillon | Capacité du brouillon non verrouillé | Non |
| Étape | Oui | Ajouter en fin de brouillon non verrouillé, via le trajet | Horaires uniquement, brouillon non verrouillé | Non |
| Segment | Oui | Ajouter entre deux étapes consécutives d’un brouillon non verrouillé, via le trajet | Prix et distance uniquement, brouillon non verrouillé | Non |
| Réservation | Oui | Non | Non | Non |
| Paiement simulé | Oui | Non | Non | Non |
| Avis | Oui | Non | Non | Non |

Les listes sont paginées. Les recherches et filtres varient par objet :
utilisateurs par identité, trajets par état et conducteur, étapes par trajet
ou ville, réservations par référence, état et passager, paiements par état
et dates, avis par note et destinataire. Les horaires de départ sont visibles
dans l’itinéraire du trajet, pas dans le filtre de la liste des trajets.

## Saisir et protéger les données

- Pour une ville, fournir les deux coordonnées ou aucune. Pour un véhicule,
  choisir son propriétaire et saisir la capacité hors conducteur. Propriétaire,
  immatriculation et capacité ne sont plus modifiables après création.
- Créer un brouillon, choisir un véhicule du conducteur, puis utiliser
  **Ajouter une étape** et **Ajouter un segment** sur le trajet. Pour une date,
  saisir l’heure marocaine avec son décalage explicite, au format
  `AAAA-MM-JJTHH:MM±HH:MM`. Le premier arrêt n’a pas d’arrivée ; un arrêt
  sans départ termine l’itinéraire. Pour prolonger un brouillon, donner d’abord
  une heure de départ à son dernier arrêt. Les étapes ne changent ni de ville
  ni de position depuis ce back-office.
- Un segment relie la position choisie à la suivante, sur le même trajet.
  Saisir un montant entier en **centimes MAD** et la distance facultative en
  mètres ; les listes et détails affichent par exemple **75,00 MAD**.
- Les champs d’e-mail, de rôles, de mot de passe et les états publiés ne sont
  jamais éditables. Les réservations, paiements et avis sont en lecture seule,
  y compris par URL directe. Aucune suppression en lot ni autocomplétion
  administrative générique n’est activée.
- Les formulaires d’écriture n’utilisent pas l’entité Doctrine comme objet
  d’entrée. Symfony rejette les champs supplémentaires et les jetons invalides.
  La suppression d’une ville ou d’un véhicule passe par une confirmation
  suivie d’un POST. Les clés étrangères bloquent une référence concurrente.
- Pour un itinéraire, le serveur vérifie le brouillon avant d’afficher le
  formulaire, puis verrouille et relit la ligne du trajet avant de modifier
  quoi que ce soit. Le marqueur de première confirmation est permanent :
  annuler une réservation ne rend pas son itinéraire éditable.

## Dépannage et limites

- **Redirection vers la connexion :** ouvrir une session administrateur.
  **403 après connexion :** ce compte n’a pas le rôle requis ou le trajet n’est
  plus modifiable. **422 :** vérifier les champs, les dépendances ou le jeton ;
  recharger le formulaire si la session a expiré.
- Après plusieurs essais, patienter une minute. Une erreur de doublon CLI ne
  modifie pas le compte existant.
- Ne pas effacer la base de développement pour relancer les tests. Préparer
  la base de test isolée, migrée et vide ; lancer `php bin/phpunit` ou
  `php bin/phpunit tests/Functional/Admin`.
- La publication, les réservations, les annulations, les remboursements et
  les avis passent par les [services métier](REGLES_METIER.md) et ne sont pas
  déclenchables depuis EasyAdmin. L’authentification publique reste différée.
  Aucune passerelle financière ou géographique n’est appelée.
