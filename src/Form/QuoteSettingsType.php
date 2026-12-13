<?php

namespace App\Form;

use App\Entity\QuoteSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;

class QuoteSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('quotesEnabled', CheckboxType::class, [
                'label' => 'Demandes de devis activées',
                'required' => false,
                'help' => 'Décochez pour bloquer l’envoi des demandes de devis sur le site public (le formulaire reste visible avec un message).',
                'attr' => [
                    'class' => 'form-check-input',
                ],
                'label_attr' => [
                    'class' => 'form-check-label',
                ],
            ])
            ->add('itemPrice', IntegerType::class, [
                'label' => 'Prix par article (en Ariary)',
                'constraints' => [
                    new NotBlank([
                        'message' => 'Veuillez entrer un prix par article',
                    ]),
                    new Positive([
                        'message' => 'Le prix par article doit être positif',
                    ]),
                ],
                'attr' => [
                    'min' => 1,
                    'class' => 'form-control',
                ],
                'help' => 'Prix de chaque article au-delà des 2 articles gratuits du compte.',
            ])
            ->add('airExpressPricePerKg', IntegerType::class, [
                'label' => 'Aérien express (MGA par kg)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'attr' => ['min' => 1],
            ])
            ->add('airNormalPricePerKg', IntegerType::class, [
                'label' => 'Aérien normal (MGA par kg)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'attr' => ['min' => 1],
            ])
            ->add('airMinWeightGrams', IntegerType::class, [
                'label' => 'Aérien : poids minimal facturé (g)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'attr' => ['min' => 1],
            ])
            ->add('seaPricePerCbm', IntegerType::class, [
                'label' => 'Maritime (dollars par m³)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'attr' => ['min' => 1],
            ])
            ->add('seaReducedPricePerCbm', IntegerType::class, [
                'label' => 'Maritime : tarif réduit (dollars par m³)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'attr' => ['min' => 1],
            ])
            ->add('seaReducedFromCbm', NumberType::class, [
                'label' => 'Tarif réduit à partir de (m³)',
                'constraints' => [new NotBlank(message: 'Valeur obligatoire'), new Positive(message: 'La valeur doit être positive')],
                'scale' => 2,
                'html5' => true,
                'attr' => ['min' => '0.01', 'step' => '0.01'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => QuoteSettings::class,
        ]);
    }
} 