<?php

namespace App\Form;

use App\Entity\DiscountCode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class DiscountCodeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('code', TextType::class, [
                'label' => 'Code',
                'attr' => [
                    'placeholder' => 'SAVE10',
                ],
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'Discount type',
                'choices' => [
                    'Percentage (%)' => DiscountCode::TYPE_PERCENTAGE,
                    'Fixed amount (RON)' => DiscountCode::TYPE_FIXED,
                ],
            ])
            ->add('value', NumberType::class, [
                'label' => 'Value',
                'scale' => 2,
                'html5' => true,
                'attr' => [
                    'step' => '0.01',
                    'min' => '0.01',
                    'placeholder' => '10',
                ],
            ])
            ->add('expiresAt', DateTimeType::class, [
                'label' => 'Expiry date (optional)',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
            ])
            ->add('maxUses', IntegerType::class, [
                'label' => 'Max uses (optional)',
                'required' => false,
                'attr' => [
                    'min' => '1',
                    'placeholder' => 'Unlimited',
                ],
            ])
            ->add('isActive', CheckboxType::class, [
                'label' => 'Active',
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DiscountCode::class,
        ]);
    }
}
