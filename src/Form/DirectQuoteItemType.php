<?php

namespace App\Form;

use App\Entity\QuoteItem;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\NotBlank;

class DirectQuoteItemType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('productUrl', TextType::class, [
                'label' => 'Lien du produit',
                'constraints' => [
                    new NotBlank([
                        'message' => 'Le lien du produit est obligatoire',
                        'groups' => ['direct'],
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control quote-direct-url',
                    'placeholder' => 'Lien 1688, Taobao, Pinduoduo, lien court ou code partagé',
                ],
            ])
            ->add('photoFile', FileType::class, [
                'label' => 'Capture d\'écran de la page',
                'required' => false,
                'mapped' => false,
                'constraints' => [
                    new File([
                        'maxSize' => '5M',
                        'mimeTypes' => [
                            'image/jpeg',
                            'image/png',
                            'image/gif',
                            'image/webp',
                        ],
                        'mimeTypesMessage' => 'Veuillez télécharger une image valide (JPEG, PNG, GIF, WEBP)',
                        'groups' => ['direct'],
                    ]),
                ],
                'attr' => [
                    'class' => 'form-control-file quote-direct-screenshot',
                    'accept' => 'image/*',
                ],
            ])
            ->add('variantName', TextType::class, [
                'label' => 'Nom de la variante',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Tel qu\'il apparaît sur l\'application',
                ],
            ])
            ->add('priceCnyClient', NumberType::class, [
                'label' => 'Prix unitaire affiché (yuans)',
                'required' => false,
                'scale' => 2,
                'attr' => [
                    'class' => 'form-control quote-direct-price-cny',
                    'placeholder' => 'Prix en ¥',
                    'step' => '0.01',
                    'min' => 0,
                ],
            ])
            ->add('ifUnavailable', ChoiceType::class, [
                'label' => 'Si indisponible',
                'choices' => [
                    'Me contacter' => QuoteItem::IF_UNAVAILABLE_CONTACT,
                    'Remplacer par une variante proche' => QuoteItem::IF_UNAVAILABLE_REPLACE,
                    'Annuler la ligne' => QuoteItem::IF_UNAVAILABLE_CANCEL,
                ],
                'expanded' => true,
                'multiple' => false,
                'data' => QuoteItem::IF_UNAVAILABLE_CANCEL,
                'constraints' => [
                    new NotBlank([
                        'message' => 'Indiquez quoi faire si l\'article est indisponible',
                        'groups' => ['direct'],
                    ]),
                ],
                'attr' => ['class' => 'quote-direct-choices'],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'Note',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 2,
                    'placeholder' => 'Précisions pour l\'équipe',
                ],
            ])
            ->add('variants', CollectionType::class, [
                'entry_type' => QuoteItemVariantType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => 'Variantes',
                'attr' => ['class' => 'quote-direct-variants'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => QuoteItem::class,
            'validation_groups' => ['direct'],
        ]);
    }
}
