<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{ChoiceType, TextareaType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class ReviewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('rating', ChoiceType::class, [
            'label' => 'Note sur 5', 'choices' => [1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5],
            'placeholder' => 'Choisir une note', 'constraints' => [new Assert\NotNull()],
        ])->add('comment', TextareaType::class, [
            'label' => 'Commentaire (facultatif)', 'required' => false, 'attr' => ['maxlength' => 1000],
            'constraints' => [new Assert\Length(max: 1000)],
        ]);
    }
}
