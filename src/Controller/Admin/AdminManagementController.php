<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\DraftWriter;
use App\Domain\Money;
use App\Form\ExactIntegerType;
use App\Entity\{City, Trip, TripSegment, TripStop, User, Vehicle};
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\{ForeignKeyConstraintViolationException, UniqueConstraintViolationException};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\{FormBuilderInterface, FormError};
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints\{Length, NotBlank, NotNull, Range};

#[Route('/admin/gestion')]
#[IsGranted('ROLE_ADMIN')]
final class AdminManagementController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DraftWriter $drafts,
    ) {
    }

    #[Route('/utilisateur/{id}/profil', name: 'admin_manage_user', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editUser(Request $request, #[MapEntity(id: 'id')] User $user): Response
    {
        $form = $this->builder('user_profile_'.$user->getId(), ['firstName' => $user->getFirstName(), 'lastName' => $user->getLastName()]);
        $this->text($form, 'firstName', 'Prénom', 80);
        $this->text($form, 'lastName', 'Nom', 80);

        return $this->handle($request, $form, 'Modifier le profil', 'user', function (array $data) use ($user): void {
            $user->rename($data['firstName'], $data['lastName'], new DateTimeImmutable());
            $this->em->flush();
        });
    }

    #[Route('/ville/nouvelle', name: 'admin_manage_city_new', methods: ['GET', 'POST'])]
    #[Route('/ville/{id}/modifier', name: 'admin_manage_city', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function city(Request $request, #[MapEntity(id: 'id')] ?City $city = null): Response
    {
        if ($request->attributes->has('id') && $city === null) {
            throw $this->createNotFoundException();
        }
        $form = $this->builder('city_'.($city?->getId() ?? 'new'), [
            'name' => $city?->getName(), 'latitude' => $city?->getLatitude(), 'longitude' => $city?->getLongitude(),
        ]);
        $this->text($form, 'name', 'Nom', 100);
        if ($city === null) {
            $this->text($form, 'slug', 'Identifiant (slug)', 100);
        }
        $this->text($form, 'latitude', 'Latitude', 11, false);
        $this->text($form, 'longitude', 'Longitude', 11, false);

        return $this->handle($request, $form, $city === null ? 'Ajouter une ville' : 'Modifier la ville', 'city', function (array $data) use ($city): void {
            if ($city === null) {
                $this->em->persist(new City($data['name'], $data['slug'], $data['latitude'], $data['longitude']));
            } else {
                $city->reviseDetails($data['name'], $data['latitude'], $data['longitude']);
            }
            $this->em->flush();
        }, 'Utilisez un slug unique et deux coordonnées valides, ou laissez les deux coordonnées vides.');
    }

    #[Route('/vehicule/nouveau', name: 'admin_manage_vehicle_new', methods: ['GET', 'POST'])]
    #[Route('/vehicule/{id}/modifier', name: 'admin_manage_vehicle', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function vehicle(Request $request, #[MapEntity(id: 'id')] ?Vehicle $vehicle = null): Response
    {
        if ($request->attributes->has('id') && $vehicle === null) {
            throw $this->createNotFoundException();
        }
        $form = $this->builder('vehicle_'.($vehicle?->getId() ?? 'new'), [
            'brand' => $vehicle?->getBrand(), 'model' => $vehicle?->getModel(), 'color' => $vehicle?->getColor(),
        ]);
        if ($vehicle === null) {
            $this->entity($form, 'owner', 'Propriétaire', User::class);
            $this->text($form, 'registration', 'Immatriculation', 40);
            $this->integer($form, 'capacity', 'Places hors conducteur', 1);
        }
        $this->text($form, 'brand', 'Marque', 80);
        $this->text($form, 'model', 'Modèle', 80);
        $this->text($form, 'color', 'Couleur', 40);

        return $this->handle($request, $form, $vehicle === null ? 'Ajouter un véhicule' : 'Modifier le véhicule', 'vehicle', function (array $data) use ($vehicle): void {
            if ($vehicle === null) {
                $this->em->persist(new Vehicle(
                    $data['owner'], $data['brand'], $data['model'], $data['color'], $data['registration'],
                    $data['capacity'], new DateTimeImmutable(),
                ));
            } else {
                $vehicle->describe($data['brand'], $data['model'], $data['color']);
            }
            $this->em->flush();
        });
    }

    #[Route('/ville/{id}/supprimer', name: 'admin_remove_city_confirm', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function removeCity(Request $request, #[MapEntity(id: 'id')] City $city): Response
    {
        return $this->remove($request, $city, 'city', TripStop::class, 'city');
    }

    #[Route('/vehicule/{id}/supprimer', name: 'admin_remove_vehicle_confirm', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function removeVehicle(Request $request, #[MapEntity(id: 'id')] Vehicle $vehicle): Response
    {
        return $this->remove($request, $vehicle, 'vehicle', Trip::class, 'vehicle');
    }

    #[Route('/trajet/nouveau', name: 'admin_manage_trip_new', methods: ['GET', 'POST'])]
    #[Route('/trajet/{id}/capacite', name: 'admin_manage_trip', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function trip(Request $request, #[MapEntity(id: 'id')] ?Trip $trip = null): Response
    {
        if ($request->attributes->has('id') && $trip === null) {
            throw $this->createNotFoundException();
        }
        if ($trip !== null) {
            $this->drafts->assertEditable($trip);
        }
        $form = $this->builder('trip_'.($trip?->getId() ?? 'new'), ['capacity' => $trip?->getSeatCapacity()]);
        if ($trip === null) {
            $this->entity($form, 'driver', 'Conducteur', User::class);
            $this->entity($form, 'vehicle', 'Véhicule', Vehicle::class);
        }
        $this->integer($form, 'capacity', 'Capacité offerte', 1);

        return $this->handle($request, $form, $trip === null ? 'Créer un brouillon' : 'Modifier la capacité du brouillon', 'trip', function (array $data) use ($trip): void {
            if ($trip === null) {
                $this->em->persist(new Trip($data['driver'], $data['vehicle'], $data['capacity'], new DateTimeImmutable()));
                $this->em->flush();
            } else {
                $this->drafts->write($trip, static fn (Trip $fresh) => $fresh->reviseDraftCapacity($data['capacity'], new DateTimeImmutable()));
            }
        }, 'Le véhicule doit appartenir au conducteur et la capacité offerte ne peut dépasser celle du véhicule.');
    }

    #[Route('/trajet/{id}/etape', name: 'admin_manage_stop_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function stop(Request $request, #[MapEntity(id: 'id')] Trip $trip): Response
    {
        $this->drafts->assertEditable($trip);
        $form = $this->builder('stop_'.$trip->getId());
        $this->entity($form, 'city', 'Ville', City::class);
        $this->text($form, 'arrival', 'Arrivée (date, heure du Maroc et décalage)', 22, false);
        $this->text($form, 'departure', 'Départ (date, heure du Maroc et décalage)', 22, false);

        return $this->handle($request, $form, 'Ajouter une étape en fin de trajet', 'trip', function (array $data) use ($trip): void {
            $arrival = self::localTime($data['arrival']);
            $departure = self::localTime($data['departure']);
            $cityId = $data['city']->getId();
            $this->drafts->write($trip, function (Trip $fresh) use ($cityId, $arrival, $departure): void {
                $city = $this->em->find(City::class, $cityId) ?? throw $this->createNotFoundException();
                $this->em->persist($fresh->appendScheduledStop($city, $arrival, $departure));
            });
        }, 'Vérifiez la ville, l’ordre des horaires et le décalage de l’heure marocaine.', 'Format ISO à la minute : AAAA-MM-JJTHH:MM±HH:MM. Pas d’arrivée au premier arrêt, pas de départ à l’arrêt final.');
    }

    #[Route('/trajet/{id}/segment', name: 'admin_manage_segment_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function segment(Request $request, #[MapEntity(id: 'id')] Trip $trip): Response
    {
        $this->drafts->assertEditable($trip);
        $form = $this->builder('segment_'.$trip->getId());
        $this->integer($form, 'position', 'Position de l’étape de départ (0 pour la première)', 0, 2_147_483_646);
        $this->integer($form, 'price', 'Prix en centimes MAD', 0, Money::MAX_CENTS);
        $this->integer($form, 'distance', 'Distance en mètres', 1, 2_147_483_647, false);

        return $this->handle($request, $form, 'Ajouter un segment entre deux étapes consécutives', 'trip', function (array $data) use ($trip): void {
            $this->drafts->write($trip, function (Trip $fresh) use ($data): void {
                $stops = $fresh->getStops();
                $position = $data['position'];
                if (!isset($stops[$position], $stops[$position + 1])) {
                    throw new \InvalidArgumentException('Missing adjacent stops.');
                }
                $this->em->persist($fresh->addSegment($stops[$position], $stops[$position + 1], $data['price'], $data['distance']));
            });
        }, 'Le segment doit relier deux étapes adjacentes du brouillon et ne doit pas déjà exister.');
    }

    #[Route('/etape/{id}/horaires', name: 'admin_manage_stop', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editStop(Request $request, #[MapEntity(id: 'id')] TripStop $stop): Response
    {
        $trip = $stop->getTrip();
        $this->drafts->assertEditable($trip);
        $timezone = new DateTimeZone('Africa/Casablanca');
        $form = $this->builder('stop_edit_'.$stop->getId(), [
            'arrival' => $stop->getScheduledArrivalAt()?->setTimezone($timezone)->format('Y-m-d\TH:iP'),
            'departure' => $stop->getScheduledDepartureAt()?->setTimezone($timezone)->format('Y-m-d\TH:iP'),
        ]);
        $this->text($form, 'arrival', 'Arrivée', 22, false);
        $this->text($form, 'departure', 'Départ', 22, false);

        return $this->handle($request, $form, 'Modifier les horaires de l’étape', 'trip_stop', function (array $data) use ($trip, $stop): void {
            $arrival = self::localTime($data['arrival']);
            $departure = self::localTime($data['departure']);
            $this->drafts->write($trip, function (Trip $fresh) use ($stop, $arrival, $departure): void {
                foreach ($fresh->getStops() as $candidate) {
                    if ($candidate->getId() === $stop->getId()) {
                        $this->em->refresh($candidate);
                        $candidate->rescheduleDraft($arrival, $departure);
                        return;
                    }
                }
                throw $this->createNotFoundException();
            });
        }, 'Les horaires doivent respecter les étapes voisines.', 'Format ISO : AAAA-MM-JJTHH:MM±HH:MM (heure du Maroc).');
    }

    #[Route('/segment/{id}/tarif', name: 'admin_manage_segment', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function editSegment(Request $request, #[MapEntity(id: 'id')] TripSegment $segment): Response
    {
        $trip = $segment->getTrip();
        $this->drafts->assertEditable($trip);
        $form = $this->builder('segment_edit_'.$segment->getId(), [
            'price' => $segment->getPriceCents(), 'distance' => $segment->getDistanceMeters(),
        ]);
        $this->integer($form, 'price', 'Prix en centimes MAD', 0, Money::MAX_CENTS);
        $this->integer($form, 'distance', 'Distance en mètres', 1, 2_147_483_647, false);

        return $this->handle($request, $form, 'Modifier le tarif et la distance', 'trip_segment', function (array $data) use ($trip, $segment): void {
            $this->drafts->write($trip, function (Trip $fresh) use ($segment, $data): void {
                foreach ($fresh->getSegments() as $candidate) {
                    if ($candidate->getId() === $segment->getId()) {
                        $this->em->refresh($candidate);
                        $candidate->reviseDraftPricing($data['price'], $data['distance']);
                        return;
                    }
                }
                throw $this->createNotFoundException();
            });
        });
    }

    private function remove(Request $request, City|Vehicle $entity, string $list, string $class, string $relation): Response
    {
        $form = $this->builder('remove_'.$list.'_'.$entity->getId());

        return $this->handle($request, $form, 'Confirmer la suppression : '.(string) $entity, $list, function () use ($entity, $class, $relation): void {
            if ($this->em->getRepository($class)->count([$relation => $entity]) !== 0) {
                throw new \DomainException('Dependent objects exist.');
            }
            // The restrictive FK also covers a reference created after this check.
            $this->em->remove($entity);
            $this->em->flush();
        }, 'Suppression refusée : cet objet est utilisé.', null, 'Confirmer la suppression');
    }

    private function builder(string $tokenId, array $data = []): FormBuilderInterface
    {
        return $this->container->get('form.factory')->createNamedBuilder('admin_change', data: $data, options: [
            'csrf_protection' => true, 'csrf_token_id' => 'admin_'.$tokenId,
            'csrf_message' => 'Le formulaire a expiré. Rechargez la page.',
            'extra_fields_message' => 'Le formulaire contient des champs non autorisés.',
        ]);
    }

    private function handle(Request $request, FormBuilderInterface $builder, string $title, string $list, callable $save, string $error = 'Vérifiez les valeurs saisies.', ?string $help = null, string $submit = 'Enregistrer'): Response
    {
        $form = $builder->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $save($form->getData());
                $this->addFlash('success', 'Modification enregistrée.');

                return $this->redirectToRoute('admin_dashboard_'.$list.'_index', status: 303);
            } catch (UniqueConstraintViolationException) {
                $form->addError(new FormError('Cette valeur est déjà utilisée.'));
            } catch (ForeignKeyConstraintViolationException) {
                $form->addError(new FormError('Modification impossible : un objet lié a changé ou utilise cet enregistrement.'));
            } catch (\InvalidArgumentException|\DomainException) {
                $form->addError(new FormError($error));
            }
        }

        return $this->render('admin/management_form.html.twig', [
            'title' => $title, 'form' => $form->createView(), 'list_route' => 'admin_dashboard_'.$list.'_index',
            'help' => $help, 'submit' => $submit,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    private function text(FormBuilderInterface $form, string $field, string $label, int $length, bool $required = true): void
    {
        $constraints = [new Length(max: $length, maxMessage: 'Cette valeur est trop longue.')];
        if ($required) {
            $constraints[] = new NotBlank(message: 'Ce champ est obligatoire.');
        }
        $form->add($field, TextType::class, ['label' => $label, 'required' => $required, 'constraints' => $constraints]);
    }

    private function integer(FormBuilderInterface $form, string $field, string $label, int $min, int $max = 2_147_483_647, bool $required = true): void
    {
        $constraints = [new Range(min: $min, max: $max, notInRangeMessage: 'Valeur hors limites ({{ min }} à {{ max }}).')];
        if ($required) {
            $constraints[] = new NotNull(message: 'Ce champ est obligatoire.');
        }
        $form->add($field, ExactIntegerType::class, [
            'label' => $label, 'required' => $required, 'attr' => ['inputmode' => 'numeric'],
            'constraints' => $constraints, 'invalid_message' => 'Saisissez un nombre entier.',
        ]);
    }

    private function entity(FormBuilderInterface $form, string $field, string $label, string $class): void
    {
        $form->add($field, EntityType::class, [
            'label' => $label, 'class' => $class, 'placeholder' => 'Choisir',
            'constraints' => [new NotNull(message: 'Ce champ est obligatoire.')],
        ]);
    }

    private static function localTime(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:iP', $value);
        if ($date === false || $date->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('Y-m-d\TH:iP') !== $value) {
            throw new \InvalidArgumentException('Invalid Casablanca time or offset.');
        }

        return $date;
    }
}
