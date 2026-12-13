<?php

namespace App\Form;

use App\Entity\ShippingMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ShippingModeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $number = ['html5' => true, 'scale' => 2, 'attr' => ['min' => '0.01', 'step' => '0.01']];

        $builder
            ->add('name', TextType::class, ['label' => 'Nom', 'empty_data' => '', 'attr' => ['maxlength' => 50]])
            ->add('icon', ChoiceType::class, ['label' => 'Icône', 'choices' => ShippingMode::ICONS])
            ->add('position', IntegerType::class, ['label' => 'Ordre d’affichage'])
            ->add('active', CheckboxType::class, ['label' => 'Proposé aux clients', 'required' => false])
            ->add('minDays', IntegerType::class, ['label' => 'Délai minimal (jours)', 'attr' => ['min' => 1]])
            ->add('maxDays', IntegerType::class, ['label' => 'Délai maximal (jours)', 'attr' => ['min' => 1]])
            ->add('billingUnit', ChoiceType::class, ['label' => 'Facturation', 'choices' => ShippingMode::UNITS])
            ->add('currency', ChoiceType::class, ['label' => 'Devise', 'choices' => ShippingMode::CURRENCIES])
            ->add('price', NumberType::class, ['label' => 'Tarif par kg ou m³'] + $number)
            ->add('minQuantity', NumberType::class, [
                'label' => 'Minimum facturé (kg ou m³)',
                'required' => false,
                'help' => '0,2 = 200 g pour un mode au kilo.',
                'html5' => true,
                'scale' => 3,
                'attr' => ['min' => '0.001', 'step' => '0.001'],
            ])
            ->add('reducedPrice', NumberType::class, ['label' => 'Tarif réduit (facultatif)', 'required' => false] + $number)
            ->add('reducedFrom', NumberType::class, ['label' => 'Tarif réduit à partir de (kg ou m³)', 'required' => false] + $number)
            ->add('description', TextareaType::class, [
                'label' => 'Description reprise dans les offres',
                'required' => false,
                'attr' => ['rows' => 6],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ShippingMode::class]);
    }
}
