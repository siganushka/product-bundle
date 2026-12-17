<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Doctrine;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Mapping\OneToManyAssociationMapping;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\UnitOfWork;
use PHPUnit\Framework\TestCase;
use Siganushka\ProductBundle\Doctrine\ProductVariantUpdateListener;
use Siganushka\ProductBundle\Entity\AbstractProductVariant;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;
use Siganushka\ProductBundle\Synchronizer\ProductVariantSynchronizer;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOption;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOptionValue;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductVariant;

class ProductVariantUpdateListenerTest extends TestCase
{
    public function testSynchronizeVariantsWhenOptionIsAdded(): void
    {
        $product = new TestProduct('T-Shirt');
        $this->synchronize($product);

        $default = $this->variantOf($product, 'default');

        // 已有一个默认变体，新增带值的选项后应被红/蓝组合替换
        $color = new TestProductOption('Color');
        $color->addValue(new TestProductOptionValue('red', 'Red'));
        $color->addValue(new TestProductOptionValue('blue', 'Blue'));
        $product->addOption($color);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledCollectionUpdates')->willReturn([
            $this->createCollection($product, 'options', TestProductOption::class, 'product'),
        ]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::exactly(2))->method('persist');
        $em->expects(static::once())->method('remove')->with($default);
        $uow->expects(static::exactly(2))->method('computeChangeSet');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertSame(['red', 'blue'], $this->codes($product));
    }

    public function testSynchronizeVariantsWhenValueIsAdded(): void
    {
        $color = new TestProductOption('Color');
        $color->addValue($red = new TestProductOptionValue('red', 'Red'));

        $product = new TestProduct('T-Shirt');
        $product->addOption($color);
        $this->synchronize($product);

        $variant = $this->variantOf($product, 'red');

        $color->addValue(new TestProductOptionValue('blue', 'Blue'));

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledCollectionUpdates')->willReturn([
            $this->createCollection($color, 'values', TestProductOptionValue::class, 'option'),
        ]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::once())->method('persist');
        $em->expects(static::never())->method('remove');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertSame(['red', 'blue'], $this->codes($product));
        static::assertSame(spl_object_id($variant), spl_object_id($this->variantOf($product, 'red')));
    }

    public function testSynchronizeVariantsWhenValueIsRemoved(): void
    {
        $color = new TestProductOption('Color');
        $color->addValue($red = new TestProductOptionValue('red', 'Red'));
        $color->addValue($blue = new TestProductOptionValue('blue', 'Blue'));

        $product = new TestProduct('T-Shirt');
        $product->addOption($color);
        $this->synchronize($product);

        $variant = $this->variantOf($product, 'red');

        $removed = $this->variantOf($product, 'blue');

        $color->removeValue($blue);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledCollectionUpdates')->willReturn([
            $this->createCollection($color, 'values', TestProductOptionValue::class, 'option'),
        ]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::never())->method('persist');
        $em->expects(static::once())->method('remove')->with($removed);

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertSame(['red'], $this->codes($product));
        static::assertSame(spl_object_id($variant), spl_object_id($this->variantOf($product, 'red')));
        static::assertSame([$red], $color->getValues()->toArray());
    }

    public function testSynchronizeVariantsWhenOptionIsRemoved(): void
    {
        $color = new TestProductOption('Color');
        $color->addValue(new TestProductOptionValue('red', 'Red'));
        $color->addValue(new TestProductOptionValue('blue', 'Blue'));

        $product = new TestProduct('T-Shirt');
        $product->addOption($color);
        $this->synchronize($product);

        $product->removeOption($color);

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledCollectionUpdates')->willReturn([
            $this->createCollection($product, 'options', TestProductOption::class, 'product'),
        ]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::once())->method('persist');
        $em->expects(static::exactly(2))->method('remove');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertSame(['default'], $this->codes($product));
    }

    public function testIgnorePendingVariants(): void
    {
        $product = new TestProduct('T-Shirt');
        $product->addVariant(new TestProductVariant());

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledEntityUpdates')->willReturn([$this->variantOf($product, 'default')]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::never())->method('persist');
        $em->expects(static::never())->method('remove');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));
    }

    public function testIgnorePendingProductScalarUpdates(): void
    {
        $product = new TestProduct('T-Shirt');

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledEntityUpdates')->willReturn([$product]);

        $em = $this->createEntityManager($uow);
        $em->expects(static::never())->method('persist');
        $em->expects(static::never())->method('remove');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));
        static::assertCount(0, $product->getVariants());
    }

    public function testRecomputeChangeSetWhenExistingVariantNameChanges(): void
    {
        $color = new TestProductOption('Color');
        $red = new TestProductOptionValue('red', 'Red');
        $color->addValue($red);

        $product = new TestProduct('T-Shirt');
        $product->addOption($color);
        $this->synchronize($product);

        $variant = $this->variantOf($product, 'red');
        // 模拟未通过反向集合刷新的历史名称，flush 同步时应更新并重算变更集
        $variant->setName('OldName');

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledEntityUpdates')->willReturn([$red]);
        $uow->expects(static::once())->method('recomputeSingleEntityChangeSet');

        $em = $this->createEntityManager($uow);
        $em->expects(static::never())->method('persist');
        $em->expects(static::never())->method('remove');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertSame('Red', $variant->getName());
    }

    public function testSkipProductScheduledForDeletion(): void
    {
        $product = new TestProduct('T-Shirt');
        $product->addOption(new TestProductOption('Color'));

        $uow = $this->createMock(UnitOfWork::class);
        $uow->method('getScheduledEntityInsertions')->willReturn([$product->getOptions()->first()]);
        $uow->method('isScheduledForDelete')
            ->willReturnCallback(static fn (object $entity) => $product === $entity)
        ;

        $em = $this->createEntityManager($uow);
        $em->expects(static::never())->method('persist');

        $this->createListener()->onFlush(new OnFlushEventArgs($em));

        static::assertCount(0, $product->getVariants());
    }

    private function createListener(): ProductVariantUpdateListener
    {
        return new ProductVariantUpdateListener($this->createSynchronizer());
    }

    private function createSynchronizer(): ProductVariantSynchronizer
    {
        $repository = $this->createMock(ProductVariantRepository::class);
        $repository->method('createNew')->willReturnCallback(
            static fn (...$args) => new TestProductVariant(...$args)
        );

        return new ProductVariantSynchronizer($repository);
    }

    private function synchronize(TestProduct $product): void
    {
        $this->createSynchronizer()->synchronize($product, $product->getOptions());
    }

    /**
     * @return EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createEntityManager(UnitOfWork $uow): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getUnitOfWork')->willReturn($uow);
        $em->method('contains')->willReturn(true);

        return $em;
    }

    /**
     * @return list<string>
     */
    private function codes(TestProduct $product): array
    {
        $codes = [];
        foreach ($product->getVariants() as $variant) {
            $codes[] = $variant->getCode();
        }

        return $codes;
    }

    private function variantOf(TestProduct $product, string $code): AbstractProductVariant
    {
        foreach ($product->getVariants() as $variant) {
            if ($code === $variant->getCode()) {
                return $variant;
            }
        }

        static::fail(\sprintf('Variant "%s" not found.', $code));
    }

    /**
     * @param class-string $targetEntity
     *
     * @return PersistentCollection<int, object>
     */
    private function createCollection(object $owner, string $fieldName, string $targetEntity, string $mappedBy): PersistentCollection
    {
        $mapping = OneToManyAssociationMapping::fromMappingArray([
            'fieldName' => $fieldName,
            'sourceEntity' => $owner::class,
            'targetEntity' => $targetEntity,
            'mappedBy' => $mappedBy,
            'isOwningSide' => false,
        ]);

        $collection = new PersistentCollection(null, null, new ArrayCollection());
        $collection->setOwner($owner, $mapping);

        return $collection;
    }
}
