# Modélisation — préparation

**Statut :** préliminaire. Le modèle sera conçu et validé en phase 2 ; ce
document ne définit ni tables, ni entités Doctrine, ni règles approuvées.

## Contexte

La plateforme vise à rapprocher conducteurs et passagers entre plusieurs villes
marocaines. Un même trajet peut traverser des étapes intermédiaires ; la
réservation d'une portion ne mobilise une place que sur l'intervalle concerné,
selon les règles à confirmer.

## Acteurs principaux

- **Conducteur** : prévoit un déplacement, propose des places et suit les
  réservations.
- **Passager** : recherche un itinéraire et réserve une ou plusieurs portions
  selon les règles à valider.

## Besoins fonctionnels préliminaires

Publier des trajets avec étapes, rechercher un trajet ou une portion, connaître
les places disponibles par segment, empêcher les surréservations concurrentes,
gérer les paiements simulés, les annulations et les évaluations. Ce sont des
objectifs repris du brief ; aucun n'est livré dans cette phase.

## Démarche prévue

1. Lire les documents officiels lorsqu'ils sont disponibles et valider les
   questions métier de [DECISIONS.md](DECISIONS.md).
2. Décrire les scénarios nominaux et limites (ordre des étapes, recouvrement
   des portions, annulations et concurrence) avant de choisir la structure.
3. Formaliser les agrégats et les invariants, attribuer chaque contrainte au
   domaine ou à MySQL, puis créer une migration qui correspond au modèle validé.

## Diagramme entité-relation Mermaid

Réservé à la phase 2. Aucun diagramme provisoire faisant autorité à ce stade.

## Cardinalités et contraintes de base

À déterminer après validation des scénarios : relations obligatoires,
unicités, clés étrangères, politique de suppression, cohérence d'ordre et
protection transactionnelle des futures réservations concurrentes.
