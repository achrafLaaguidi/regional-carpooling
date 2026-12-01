<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['firstName' => ['Prénom', 'given-name'], 'lastName' => ['Nom', 'family-name']] as $field => [$label, $autocomplete]) {
            $builder->add($field, TextType::class, [
                'label' => $label,
                'attr' => ['maxlength' => 80, 'autocomplete' => $autocomplete],
                'constraints' => [
                    new Assert\NotBlank(message: 'Ce champ est obligatoire.'),
                    new Assert\Length(max: 80, maxMessage: 'Saisissez au maximum {{ limit }} caractères.'),
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'public_profile',
            'extra_fields_message' => 'Le formulaire contient des champs non autorisés.',
        ]);
    }
}
