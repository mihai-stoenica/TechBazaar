<?php

namespace App\Form;

use App\Entity\Review;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ReviewType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('rating', ChoiceType::class, [
                'label' => 'Rating',
                'placeholder' => 'Select rating',
                'choices' => [
                    '5 ★ — Excellent' => 5,
                    '4 ★ — Very good' => 4,
                    '3 ★ — Average' => 3,
                    '2 ★ — Fair' => 2,
                    '1 ★ — Poor' => 1,
                ],
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Your review',
                'attr' => [
                    'rows' => 3,
                    'placeholder' => 'Share your experience with this product...',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Review::class,
        ]);
    }
}
