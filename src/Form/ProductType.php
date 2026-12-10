<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Form;

use Siganushka\MediaBundle\Form\Type\MediaType;
use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Form\Type\ProductOptionCollectionType;
use Siganushka\ProductBundle\Form\Type\ProductVariantCollectionType;
use Siganushka\ProductBundle\Model\ProductVariantChoiceGenerator;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Siganushka\ProductBundle\Synchronizer\ProductVariantSynchronizer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;

class ProductType extends AbstractType
{
    public function __construct(
        private readonly ProductRepository $repository,
        private readonly ProductVariantSynchronizer $synchronizer,
        #[Autowire('%siganushka_product.validation_groups%')]
        private readonly array $validationGroups)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('img', MediaType::class, [
                'label' => 'product.img',
                'rule' => 'product_img',
                'constraints' => new NotBlank(groups: ['siganushka_product']),
                'priority' => 0,
            ])
            ->add('name', TextType::class, [
                'label' => 'product.name',
                'constraints' => new NotBlank(groups: ['siganushka_product']),
                'priority' => -10,
            ])
            ->add('summary', TextType::class, [
                'label' => 'product.summary',
                'required' => false,
                'priority' => -20,
            ])
            ->add('options', ProductOptionCollectionType::class, [
                'label' => 'product.options',
                'required' => false,
                'priority' => -30,
            ])
            ->add('variants', ProductVariantCollectionType::class, [
                'label' => 'product.variants',
                'priority' => -35,
            ])
            ->add('minLimit', IntegerType::class, [
                'label' => 'product.min_limit',
                'constraints' => new GreaterThanOrEqual(1, groups: ['siganushka_product']),
                'required' => false,
                'priority' => -40,
            ])
            ->add('maxLimit', IntegerType::class, [
                'label' => 'product.max_limit',
                'constraints' => new GreaterThanOrEqual(
                    propertyPath: 'parent.all[minLimit].data',
                    message: 'This value should be greater than or equal to min limit.',
                    groups: ['siganushka_product'],
                ),
                'required' => false,
                'priority' => -50,
            ])
        ;

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $data = $event->getData();
            if (!$data instanceof AbstractProduct) {
                $event->setData($data = $this->repository->createNew());
            }

            $this->synchronizer->synchronize($data, $data->getOptions());
        });

        $builder->get('variants')->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            if (!\is_array($data = $event->getData())) {
                return;
            }

            $options = $event->getForm()->getParent()?->get('options')->getData();
            if (is_iterable($options)) {
                $choices = ProductVariantChoiceGenerator::generate($options);
                foreach ($data as $key => $value) {
                    if (!\array_key_exists($key, $choices)) {
                        unset($data[$key]);
                    }
                }
            }

            $event->setData($data);
        });

        $builder->get('options')->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm()->getParent();
            $product = $form?->getData();
            $options = $event->getData();

            if ($form && $product instanceof AbstractProduct && is_iterable($options)) {
                $this->synchronizer->synchronize($product, $options);
                $form->get('variants')->setData($product->getVariants());
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => $this->repository->getClassName(),
            'validation_groups' => $this->validationGroups,
        ]);
    }
}
