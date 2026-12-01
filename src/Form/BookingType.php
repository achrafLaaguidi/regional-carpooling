<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

final class BookingType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (['from', 'to', 'quantity'] as $field) {
            $builder->add($field, HiddenType::class, ['constraints' => [
                new Assert\NotBlank(),
                new Assert\Regex(pattern: '/\A[1-9][0-9]{0,9}\z/'),
                new Assert\Range(min: 1, max: 2147483647),
            ]]);
        }
        $builder->add('operationId', HiddenType::class, ['constraints' => [
            new Assert\NotBlank(),
            new Assert\Regex(pattern: '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i'),
        ]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_token_id' => 'public_booking', 'extra_fields_message' => 'Le formulaire contient des champs non autorisés.']);
    }
}
