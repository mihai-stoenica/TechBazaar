<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Product;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'attr' => [
                    'placeholder' => 'Phone model A',
                ],
            ])
            ->add('category', EntityType::class, [
                'class' => Category::class,
                'choice_label' => 'name',
                'placeholder' => 'Select a category',
                'label' => 'Category',
            ])
            ->add('price', NumberType::class, [
                'label' => 'Price (RON)',
                'scale' => 2,
                'html5' => true,
                'attr' => [
                    'step' => '0.01',
                    'min' => '0.01',
                    'placeholder' => '1999.00',
                ],
            ])
            ->add('stock', IntegerType::class, [
                'label' => 'Stock',
                'attr' => [
                    'min' => '0',
                    'placeholder' => '12',
                ],
            ])
            ->add('specs', TextareaType::class, [
                'label' => 'Specifications (JSON)',
                'required' => false,
                'attr' => [
                    'rows' => 4,
                    'placeholder' => '{"Display": "6.1 in", "RAM": "8 GB", "Storage": "128 GB"}',
                ],
            ])
            ->add('imageFile', FileType::class, [
                'label' => 'Product photo (JPG, PNG, WebP)',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File(
                        maxSize: '4M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                        mimeTypesMessage: 'Please upload a valid JPG, PNG, or WebP image.',
                    ),
                ],
            ]);

        $builder->get('specs')->addModelTransformer(new CallbackTransformer(
            static function (?array $specs): string {
                if (empty($specs)) {
                    return '';
                }

                return (string) json_encode($specs, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            },
            static function (?string $json): array {
                $trimmed = trim((string) $json);
                if ($trimmed === '') {
                    return [];
                }

                $decoded = json_decode($trimmed, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                    throw new TransformationFailedException('Specifications must be valid JSON (e.g. {"Display": "6.1 in"}).');
                }

                return $decoded;
            }
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Product::class,
        ]);
    }
}
