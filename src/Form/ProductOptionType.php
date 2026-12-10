<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Form;

use Siganushka\ProductBundle\Form\Type\ProductOptionValuesCollectionType;
use Siganushka\ProductBundle\Form\Type\ProductOptionValuesTextType;
use Siganushka\ProductBundle\Repository\ProductOptionRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;

class ProductOptionType extends AbstractType
{
    public function __construct(
        private readonly ProductOptionRepository $repository,
        #[Autowire('%siganushka_product.validation_groups%')]
        private readonly array $validationGroups)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $type = $options['simple']
            ? ProductOptionValuesTextType::class
            : ProductOptionValuesCollectionType::class;

        $builder
            ->add('name', TextType::class, [
                'label' => 'product_option.name',
                'row_attr' => false === $options['label'] ? ['class' => 'w-25'] : [],
                'constraints' => new NotBlank(groups: ['siganushka_product']),
                'priority' => 0,
            ])
            ->add('values', $type, [
                'label' => 'product_option.values',
                'constraints' => new Count(min: 1, groups: ['siganushka_product']),
                'priority' => -10,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => $this->repository->getClassName(),
            'validation_groups' => $this->validationGroups,
            'simple' => false,
        ]);
    }
}
