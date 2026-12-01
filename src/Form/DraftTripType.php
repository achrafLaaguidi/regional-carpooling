<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Vehicle;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class DraftTripType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['creating']) {
            $builder->add('vehicle', EntityType::class, [
                'class' => Vehicle::class, 'label' => 'Mon véhicule', 'placeholder' => 'Choisir un véhicule',
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('v')
                    ->where('IDENTITY(v.owner) = :owner')->setParameter('owner', $options['owner'])->orderBy('v.id', 'DESC'),
                'constraints' => [new Assert\NotNull()],
            ]);
        }
        $builder->add('capacity', ExactIntegerType::class, [
            'label' => 'Places proposées', 'attr' => ['inputmode' => 'numeric'],
            'constraints' => [new Assert\NotNull(), new Assert\Positive()],
        ])->add('stops', CollectionType::class, [
            'label' => false, 'entry_type' => DraftStopType::class, 'allow_add' => true, 'allow_delete' => true,
            'constraints' => [new Assert\Count(min: 2, max: 12)],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['creating' => false, 'csrf_token_id' => 'driver_trip']);
        $resolver->setRequired('owner');
        $resolver->setAllowedTypes('owner', 'int');
        $resolver->setAllowedTypes('creating', 'bool');
    }
}
