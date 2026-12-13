<?php

namespace App\Form;

use App\Shipping\ShippingCatalog;
use App\Entity\Quote;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

class QuoteType extends AbstractType
{
    public function __construct(private readonly ShippingCatalog $catalog)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $shippingChoices = [];
        foreach ($this->catalog->active() as $mode) {
            $shippingChoices[$mode->getFullLabel()] = $mode->getCode();
        }
        if (($options['request_mode'] ?? 'search') === 'direct') {
            $shippingChoices['Conseillez-moi dans le devis'] = 'advise';
        }

        $itemEntryType = ($options['request_mode'] ?? 'search') === 'direct'
            ? DirectQuoteItemType::class
            : QuoteItemType::class;

        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
                'attr' => [
                    'placeholder' => 'Votre prénom'
                ]
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'attr' => [
                    'placeholder' => 'Votre nom'
                ]
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'attr' => [
                    'placeholder' => 'Votre email'
                ]
            ])
            ->add('phone', TextType::class, [
                'label' => 'Téléphone',
                'attr' => [
                    'placeholder' => 'Votre numéro de téléphone'
                ]
            ])
            ->add('company', TextType::class, [
                'label' => 'Entreprise (optionnel)',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Votre entreprise'
                ]
            ])
            ->add('services', ChoiceType::class, [
                'label' => 'Services souhaités',
                'choices' => [
                    'Sourcing de produits et négociation avec les fournisseurs' => 'Sourcing et négociation',
                    'Logistique et transport, dédouanement et livraison' => 'Transport et logistique',
                ],
                'multiple' => true,
                'expanded' => true,
                'data' => ['Sourcing et négociation', 'Transport et logistique'], // Pré-cocher les deux options
                'row_attr' => [
                    'style' => 'display: none;' // Masquer complètement cette section
                ]
            ])
            ->add('shippingMethod', ChoiceType::class, [
                'label' => 'Choix de l\'envoi',
                'choices' => $shippingChoices,
                'expanded' => true,
                'multiple' => true,
                'required' => true,
                'attr' => [
                    'class' => 'shipping-method-options',
                ]
            ])
            ->add('additionalInfo', TextareaType::class, [
                'label' => 'Informations complémentaires (optionnel)',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Toute information supplémentaire qui pourrait nous aider à traiter votre demande',
                    'rows' => 4
                ]
            ])
            ->add('referralSource', ChoiceType::class, [
                'label' => 'Comment nous avez-vous connu ? (optionnel)',
                'required' => false,
                'choices' => [
                    'Recherche Google' => 'Recherche Google',
                    'Réseaux sociaux' => 'Réseaux sociaux',
                    'Recommandation' => 'Recommandation',
                    'Autre' => 'Autre'
                ],
                'placeholder' => 'Sélectionnez une option',
            ])
            ->add('privacyPolicy', CheckboxType::class, [
                'label' => false,
                'constraints' => [
                    new NotBlank([
                        'message' => 'Vous devez accepter la politique de confidentialité'
                    ])
                ]
            ])
            ->add('transactionReference', HiddenType::class, [
                'required' => false,
            ])
            ->add('items', CollectionType::class, [
                'entry_type' => $itemEntryType,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => 'Produits',
                'attr' => [
                    'class' => 'quote-items-collection'
                ]
            ])
        ;

        // Gestion dynamique du champ "Autre type de produit"
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $data = $event->getData();
            $form = $event->getForm();

            if (isset($data['productType']) && $data['productType'] === 'other') {
                $form->add('otherProductType', TextType::class, [
                    'label' => 'Précisez le type de produit *',
                    'required' => true,
                    'attr' => ['class' => 'form-control']
                ]);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Quote::class,
            'request_mode' => 'search',
            'validation_groups' => function ($form) {
                $mode = $form->getConfig()->getOption('request_mode') ?? 'search';

                return $mode === 'direct' ? ['Default', 'direct'] : ['Default', 'search'];
            },
        ]);
        $resolver->setAllowedValues('request_mode', ['search', 'direct']);
    }
} 