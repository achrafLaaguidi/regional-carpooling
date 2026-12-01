<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\City;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class TripSearchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['origin' => 'Départ', 'destination' => 'Arrivée'] as $field => $label) {
            $builder->add($field, EntityType::class, [
                'class' => City::class, 'label' => $label, 'choice_label' => 'name', 'placeholder' => 'Choisir une ville',
                'query_builder' => static fn (EntityRepository $cities) => $cities->createQueryBuilder('c')->orderBy('c.name', 'ASC'),
                'constraints' => [new Assert\NotNull(message: 'Choisissez une ville.')],
            ]);
        }
        $builder->add('date', DateType::class, [
            'label' => 'Date d’embarquement', 'widget' => 'single_text', 'input' => 'string',
            'constraints' => [new Assert\NotBlank(message: 'Choisissez une date.')],
        ])->add('seats', ExactIntegerType::class, [
            'label' => 'Places souhaitées', 'required' => false, 'attr' => ['inputmode' => 'numeric'],
            'constraints' => [new Assert\Positive(message: 'Saisissez un nombre de places positif.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['method' => 'GET', 'csrf_protection' => false]);
    }
}
