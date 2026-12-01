<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\{EmailType, PasswordType, RepeatedType};
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class RegistrationType extends AbstractType
{
    public function getParent(): string
    {
        return ProfileType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'attr' => ['maxlength' => 180, 'autocomplete' => 'email'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Saisissez votre adresse e-mail.'),
                    new Assert\Length(max: 180, maxMessage: 'Cette adresse e-mail est trop longue.', countUnit: Assert\Length::COUNT_BYTES),
                    new Assert\Callback(static function (?string $email, ExecutionContextInterface $context): void {
                        if ($email !== null && !filter_var(User::normalizeEmail($email), FILTER_VALIDATE_EMAIL)) {
                            $context->buildViolation('Saisissez une adresse e-mail valide.')->addViolation();
                        }
                    }),
                ],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les deux mots de passe doivent être identiques.',
                'options' => ['attr' => ['autocomplete' => 'new-password']],
                'first_options' => ['label' => 'Mot de passe', 'help' => 'Au moins 15 caractères, dans la limite de 72 octets.'],
                'second_options' => ['label' => 'Confirmez le mot de passe'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Saisissez un mot de passe.'),
                    new Assert\Length(min: 15, minMessage: 'Saisissez au moins {{ limit }} caractères.'),
                    new Assert\Length(max: 72, maxMessage: 'Le mot de passe est limité à {{ limit }} octets.', countUnit: Assert\Length::COUNT_BYTES),
                    new Assert\Regex(pattern: '/\A[^\x00]*\z/', message: 'Ce mot de passe contient un caractère interdit.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefault('csrf_token_id', 'public_registration');
    }
}
