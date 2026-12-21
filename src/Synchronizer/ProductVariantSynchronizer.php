<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Synchronizer;

use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Entity\AbstractProductOption;
use Siganushka\ProductBundle\Entity\AbstractProductVariant;
use Siganushka\ProductBundle\Model\ProductVariantChoice;
use Siganushka\ProductBundle\Model\ProductVariantChoiceGenerator;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;

/**
 * Reconciles the variants of a product with the cartesian product of its options.
 *
 * Existing variants are kept by code so their price, stock and enabled state survive,
 * missing combinations are created disabled and stale combinations are removed.
 */
class ProductVariantSynchronizer
{
    public function __construct(private readonly ProductVariantRepository $repository)
    {
    }

    /**
     * @param iterable<int, AbstractProductOption> $options the options the variants must match,
     *                                                      which may differ from the product collection
     *                                                      while a form is still being submitted
     *
     * @return array{array<int, AbstractProductVariant>, array<int, AbstractProductVariant>}
     */
    public function synchronize(AbstractProduct $product, iterable $options): array
    {
        $choices = ProductVariantChoiceGenerator::generate($options);

        $existing = [];
        $existingCodes = [];
        foreach ($product->getVariants() as $variant) {
            $code = $variant->getCode();
            $existing[$code] = $variant;
            $existingCodes[] = $code;
        }

        $choiceCodes = array_map(static fn (ProductVariantChoice $choice): string => $choice->code, $choices);
        if ($existingCodes === $choiceCodes) {
            foreach ($choices as $choice) {
                $variant = $existing[$choice->code];
                if ($variant->getName() !== $choice->name) {
                    $variant->setName($choice->name);
                }
            }

            return [[], []];
        }

        // Rebuild the collection in the order of the generated choices.
        $product->getVariants()->clear();

        $added = [];
        foreach ($choices as $choice) {
            $variant = $existing[$choice->code] ?? null;
            unset($existing[$choice->code]);

            if (null === $variant) {
                $added[] = $variant = $this->repository->createNew($choice)->setEnabled(false);
            } elseif ($variant->getName() !== $choice->name) {
                $variant->setName($choice->name);
            }

            $product->addVariant($variant);
        }

        // Whatever is left no longer matches any combination.
        array_walk($existing, static fn (AbstractProductVariant $item) => $item->setProduct(null));

        return [$added, array_values($existing)];
    }
}
