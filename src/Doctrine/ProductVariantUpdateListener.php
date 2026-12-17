<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Doctrine;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\PersistentCollection;
use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Entity\AbstractProductOption;
use Siganushka\ProductBundle\Entity\AbstractProductOptionValue;
use Siganushka\ProductBundle\Entity\AbstractProductVariant;
use Siganushka\ProductBundle\Synchronizer\ProductVariantSynchronizer;

/**
 * Enforces the "variants always equal the cartesian product of options" invariant at flush time,
 * so every write path (forms, controllers, fixtures, commands) keeps them in sync.
 */
class ProductVariantUpdateListener
{
    public function __construct(private readonly ProductVariantSynchronizer $synchronizer)
    {
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $em = $event->getObjectManager();
        $uow = $em->getUnitOfWork();

        $pendingEntities = array_merge(
            $uow->getScheduledEntityInsertions(),
            array_filter(
                $uow->getScheduledEntityUpdates(),
                static fn (object $entity): bool => !$entity instanceof AbstractProduct,
            ),
            $uow->getScheduledEntityDeletions(),
            $uow->getScheduledCollectionUpdates(),
            $uow->getScheduledCollectionDeletions(),
        );

        /** @var \SplObjectStorage<AbstractProduct, null> */
        $pendingProducts = new \SplObjectStorage();
        foreach ($pendingEntities as $entity) {
            if ($entity instanceof PersistentCollection) {
                $entity = $entity->getOwner();
            }

            $product = match (true) {
                $entity instanceof AbstractProduct => $entity,
                $entity instanceof AbstractProductOption => $entity->getProduct(),
                $entity instanceof AbstractProductOptionValue => $entity->getOption()?->getProduct(),
                default => null,
            };

            $product && $pendingProducts->offsetSet($product);
        }

        foreach ($pendingProducts as $product) {
            if (!$em->contains($product) || $uow->isScheduledForDelete($product)) {
                continue;
            }

            /** @var \SplObjectStorage<AbstractProductVariant, string|null> */
            $previousNames = new \SplObjectStorage();
            foreach ($product->getVariants() as $variant) {
                $previousNames->offsetSet($variant, $variant->getName());
            }

            [$added, $removed] = $this->synchronizer->synchronize($product, $product->getOptions());

            foreach ($added as $variant) {
                $em->persist($variant);
                // Change sets were computed before this listener runs, so new
                // insertions must be computed explicitly to be flushed.
                $uow->computeChangeSet($em->getClassMetadata($variant::class), $variant);
            }

            foreach ($product->getVariants() as $variant) {
                if ($previousNames->offsetExists($variant)
                    && $previousNames->offsetGet($variant) !== $variant->getName()
                    && $em->contains($variant)
                    && !$uow->isScheduledForInsert($variant)) {
                    $uow->recomputeSingleEntityChangeSet($em->getClassMetadata($variant::class), $variant);
                }
            }

            foreach ($removed as $variant) {
                $uow->isScheduledForDelete($variant) || $em->remove($variant);
            }
        }
    }
}
