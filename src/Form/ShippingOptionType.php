<?php

namespace App\Form;

use App\Entity\ShippingOption;
use App\Shipping\ShippingCatalog;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;

class ShippingOptionType extends AbstractType
{
    public function __construct(private readonly ShippingCatalog $catalog)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $this->addNameField($event->getForm(), $event->getData()?->getName());
        });

        // Une offre ancienne garde le nom et la devise d'un mode renommé ou désactivé.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $option = $event->getData();
            if ($option instanceof ShippingOption && $option->getCurrency() === null) {
                $option->setCurrency($this->catalog->findByName($option->getName())?->getCurrency() ?? 'MGA');
            }
        });

        $builder
            ->add('description', TextareaType::class, [
                'label' => false,
                'required' => false,
                'attr' => [
                    'class' => 'form-control shipping-option-desc-input',
                    'rows' => 3,
                    'placeholder' => '',
                ],
            ])
            ->add('estimatedDeliveryDays', IntegerType::class, [
                'label' => 'Délai max de livraison',
                'required' => false,
                'attr' => [
                    'class' => 'form-control',
                    'min' => 1,
                ],
            ])
            ->add('price', NumberType::class, [
                'label' => 'Tarif',
                'scale' => 2,
                'html5' => true,
                'required' => true,
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => '0.00',
                    'step' => '0.01',
                ],
            ])
        ;
    }

    private function addNameField(FormInterface $form, ?string $current): void
    {
        $choices = [];
        foreach ($this->catalog->active() as $mode) {
            $choices[$mode->getName()] = $mode->getName();
        }
        if ($current !== null && $current !== '') {
            $choices[$current] = $current;
        }

        $form->add('name', ChoiceType::class, [
            'label' => 'Mode d\'expédition',
            'choices' => $choices,
            'choice_attr' => function (string $name): array {
                $mode = $this->catalog->findByName($name);

                return $mode === null ? [] : [
                    'data-currency' => $mode->getCurrency(),
                    'data-days' => (string) $mode->getMaxDays(),
                    'data-delay' => $mode->getDelayRange('–').' j',
                    'data-express' => $mode->getIcon() === 'zap' ? '1' : '0',
                    'data-description' => (string) $mode->getDescription(),
                ];
            },
            'placeholder' => 'Choisir un mode…',
            'required' => true,
            'attr' => [
                'class' => 'form-select shipping-option-name-input',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ShippingOption::class,
        ]);
    }
}
