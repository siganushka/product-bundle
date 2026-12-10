<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Form;

use Siganushka\ProductBundle\Entity\AbstractProductVariant;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;

class ProductVariantType extends AbstractType
{
    public function __construct(
        private readonly ProductVariantRepository $repository,
        #[Autowire('%siganushka_product.validation_groups%')]
        private readonly array $validationGroups)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('price', MoneyType::class, [
                'label' => 'product_variant.price',
                'constraints' => [
                    new NotBlank(groups: ['PriceRequired']),
                    new GreaterThanOrEqual(0, groups: ['siganushka_product']),
                ],
                'required' => false !== $options['label'],
                'priority' => -10,
            ])
            ->add('stock', IntegerType::class, [
                'label' => 'product_variant.stock',
                'constraints' => new GreaterThanOrEqual(0, groups: ['siganushka_product']),
                'required' => false,
                'priority' => -20,
            ])
        ;

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($options) {
            $data = $event->getData();
            if ($data instanceof AbstractProductVariant && \count($data->getOptionValues())) {
                $this->addCombinedFields($event->getForm(), $options['label']);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => $this->repository->getClassName(),
            'validation_groups' => function (FormInterface $form): array {
                $data = $form->getData();

                return $data instanceof AbstractProductVariant && $data->isEnabled()
                    ? [...$this->validationGroups, 'PriceRequired']
                    : $this->validationGroups;
            },
        ]);
    }

    public function addCombinedFields(FormInterface $form, mixed $label): void
    {
        $form
            ->add('name', TextType::class, [
                'label' => 'product_variant.name',
                'row_attr' => false === $label ? ['class' => 'w-50'] : [],
                'required' => false,
                'disabled' => true,
                'priority' => 0,
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => false === $label ? false : 'generic.enable',
                'label_attr' => ['class' => 'checkbox-switch'],
                'row_attr' => false === $label ? ['class' => 'w-0 align-middle'] : [],
                'required' => false,
                'priority' => false === $label ? 100 : -100,
            ])
        ;
    }
}
