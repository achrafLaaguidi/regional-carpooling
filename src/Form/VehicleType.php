<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['brand' => ['Marque', 80], 'model' => ['Modèle', 80], 'color' => ['Couleur', 40]] as $field => [$label, $limit]) {
            $builder->add($field, TextType::class, [
                'label' => $label, 'attr' => ['maxlength' => $limit],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: $limit)],
            ]);
        }
        if ($options['creating']) {
            $builder->add('registration', TextType::class, [
                'label' => 'Immatriculation (non publique)', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 40)],
            ])->add('capacity', ExactIntegerType::class, [
                'label' => 'Capacité passagers', 'attr' => ['inputmode' => 'numeric'],
                'constraints' => [new Assert\NotNull(), new Assert\Positive()],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['creating' => false, 'csrf_token_id' => 'driver_vehicle']);
        $resolver->setAllowedTypes('creating', 'bool');
    }
}
