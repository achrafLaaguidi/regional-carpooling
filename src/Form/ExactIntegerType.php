<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\{AbstractType, CallbackTransformer, FormBuilderInterface};
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;

final class ExactIntegerType extends AbstractType
{
    public function getParent(): string
    {
        return TextType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (?int $value): string => $value === null ? '' : (string) $value,
            static function (?string $value): ?int {
                if ($value === null || $value === '') {
                    return null;
                }
                if (!preg_match('/^(?:0|[1-9][0-9]{0,9})\z/', $value)
                    || (strlen($value) === 10 && strcmp($value, '2147483647') > 0)
                ) {
                    throw new TransformationFailedException('An exact non-negative SQL integer is required.');
                }

                return (int) $value;
            },
        ));
    }
}
