<?php

declare(strict_types=1);

namespace App\Form;

use App\Domain\Money;
use App\Entity\City;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class DraftStopType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('city', EntityType::class, [
            'class' => City::class, 'label' => 'Ville', 'choice_label' => 'name', 'placeholder' => 'Choisir',
            'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('c')->orderBy('c.name', 'ASC'),
            'constraints' => [new Assert\NotNull()],
        ]);
        foreach (['arrival' => 'Arrivée locale', 'departure' => 'Départ local'] as $field => $label) {
            $builder->add($field, TextType::class, [
                'label' => $label, 'required' => false, 'attr' => ['placeholder' => '2026-12-15T08:30+01:00', 'maxlength' => 22],
                'constraints' => [new Assert\Length(max: 22)],
            ]);
        }
        $builder->add('price', ExactIntegerType::class, [
            'label' => 'Prix du segment précédent (centimes MAD)', 'required' => false, 'attr' => ['inputmode' => 'numeric'],
            'constraints' => [new Assert\Range(min: 0, max: Money::MAX_CENTS)],
        ]);
    }
}
