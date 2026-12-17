<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Command;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use PHPUnit\Framework\TestCase;
use Siganushka\ProductBundle\Command\ProductPriceUpdateCommand;
use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Model\ProductVariantChoice;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductOptionValue;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductVariant;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ProductPriceUpdateCommandTest extends TestCase
{
    public function testExecuteWithoutArgumentsOrAllOption(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $repository = $this->createMock(ProductRepository::class);

        $tester = new CommandTester(new ProductPriceUpdateCommand($em, $repository));
        $statusCode = $tester->execute([]);

        static::assertSame(Command::INVALID, $statusCode);
        static::assertStringContainsString('You can either specify a product id or use the --all option', $tester->getDisplay());
    }

    public function testExecuteWithMissingProductId(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())
            ->method('findBy')
            ->with(['id' => '999'])
            ->willReturn([])
        ;

        $tester = new CommandTester(new ProductPriceUpdateCommand($em, $repository));
        $statusCode = $tester->execute(['product-id' => '999']);

        static::assertSame(Command::FAILURE, $statusCode);
        static::assertStringContainsString('The specified product id "999" was not found.', $tester->getDisplay());
    }

    public function testExecuteWithProductId(): void
    {
        $product = $this->createProductWithVariants(1, [100, 300]);

        $metadata = new ClassMetadata(TestProduct::class);
        $metadata->mapField(['fieldName' => 'id', 'type' => 'integer', 'id' => true]);
        $metadata->wakeupReflection(new RuntimeReflectionService());

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getClassMetadata')->with(AbstractProduct::class)->willReturn($metadata);
        $em->expects(static::once())->method('flush');
        $em->expects(static::once())->method('clear');

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())
            ->method('findBy')
            ->with(['id' => '1'])
            ->willReturn([$product])
        ;

        $tester = new CommandTester(new ProductPriceUpdateCommand($em, $repository));
        $statusCode = $tester->execute(['product-id' => '1']);

        static::assertSame(Command::SUCCESS, $statusCode);
        static::assertSame(100, $product->getLowestPrice());
        static::assertSame(300, $product->getHighestPrice());
        static::assertStringContainsString('[1/1] #1 processing...', $tester->getDisplay());
    }

    public function testExecuteWithAllOption(): void
    {
        $product1 = $this->createProductWithVariants(1, [200, 400]);
        $product2 = $this->createProductWithVariants(2, [50]);

        $metadata = new ClassMetadata(TestProduct::class);
        $metadata->mapField(['fieldName' => 'id', 'type' => 'integer', 'id' => true]);
        $metadata->wakeupReflection(new RuntimeReflectionService());

        $countQuery = $this->createMock(Query::class);
        $countQuery->expects(static::once())->method('getSingleScalarResult')->willReturn('2');

        $countQb = $this->createMock(QueryBuilder::class);
        $countQb->expects(static::once())->method('select')->with('COUNT(p.id)')->willReturnSelf();
        $countQb->expects(static::once())->method('getQuery')->willReturn($countQuery);

        $firstIdsQuery = $this->createMock(Query::class);
        $firstIdsQuery->expects(static::once())->method('getSingleColumnResult')->willReturn([1, 2]);

        $firstIdsQb = $this->createMock(QueryBuilder::class);
        $firstIdsQb->expects(static::once())->method('select')->with('p.id')->willReturnSelf();
        $firstIdsQb->expects(static::once())->method('orderBy')->with('p.id', 'ASC')->willReturnSelf();
        $firstIdsQb->expects(static::once())->method('setMaxResults')->with(100)->willReturnSelf();
        $firstIdsQb->expects(static::once())->method('getQuery')->willReturn($firstIdsQuery);

        $productsQuery = $this->createMock(Query::class);
        $productsQuery->expects(static::once())->method('getResult')->willReturn([$product1, $product2]);

        $productsQb = $this->createMock(QueryBuilder::class);
        $productsQb->expects(static::once())->method('leftJoin')->with('p.variants', 'v')->willReturnSelf();
        $productsQb->expects(static::once())->method('addSelect')->with('v')->willReturnSelf();
        $productsQb->expects(static::once())->method('where')->with('p.id IN (:ids)')->willReturnSelf();
        $productsQb->expects(static::once())->method('setParameter')->with('ids', [1, 2])->willReturnSelf();
        $productsQb->expects(static::once())->method('orderBy')->with('p.id', 'ASC')->willReturnSelf();
        $productsQb->expects(static::once())->method('getQuery')->willReturn($productsQuery);

        $secondIdsQuery = $this->createMock(Query::class);
        $secondIdsQuery->expects(static::once())->method('getSingleColumnResult')->willReturn([]);

        $secondIdsQb = $this->createMock(QueryBuilder::class);
        $secondIdsQb->expects(static::once())->method('select')->with('p.id')->willReturnSelf();
        $secondIdsQb->expects(static::once())->method('orderBy')->with('p.id', 'ASC')->willReturnSelf();
        $secondIdsQb->expects(static::once())->method('setMaxResults')->with(100)->willReturnSelf();
        $secondIdsQb->expects(static::once())->method('where')->with('p.id > :lastId')->willReturnSelf();
        $secondIdsQb->expects(static::once())->method('setParameter')->with('lastId', 2)->willReturnSelf();
        $secondIdsQb->expects(static::once())->method('getQuery')->willReturn($secondIdsQuery);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::exactly(4))
            ->method('createQueryBuilder')
            ->with('p')
            ->willReturnOnConsecutiveCalls($countQb, $firstIdsQb, $productsQb, $secondIdsQb)
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getClassMetadata')->with(AbstractProduct::class)->willReturn($metadata);
        $em->expects(static::once())->method('flush');
        $em->expects(static::once())->method('clear');

        $tester = new CommandTester(new ProductPriceUpdateCommand($em, $repository));
        $statusCode = $tester->execute(['--all' => true]);

        static::assertSame(Command::SUCCESS, $statusCode);
        static::assertSame(200, $product1->getLowestPrice());
        static::assertSame(400, $product1->getHighestPrice());
        static::assertSame(50, $product2->getLowestPrice());
        static::assertSame(50, $product2->getHighestPrice());
        static::assertStringContainsString('[1/2] #1 processing...', $tester->getDisplay());
        static::assertStringContainsString('[2/2] #2 processing...', $tester->getDisplay());
    }

    public function testExecuteWithAllOptionWhenEmpty(): void
    {
        $countQuery = $this->createMock(Query::class);
        $countQuery->expects(static::once())->method('getSingleScalarResult')->willReturn('0');

        $countQb = $this->createMock(QueryBuilder::class);
        $countQb->expects(static::once())->method('select')->with('COUNT(p.id)')->willReturnSelf();
        $countQb->expects(static::once())->method('getQuery')->willReturn($countQuery);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::once())
            ->method('createQueryBuilder')
            ->with('p')
            ->willReturn($countQb)
        ;

        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(static::never())->method('flush');
        $em->expects(static::never())->method('clear');

        $tester = new CommandTester(new ProductPriceUpdateCommand($em, $repository));
        $statusCode = $tester->execute(['--all' => true]);

        static::assertSame(Command::SUCCESS, $statusCode);
    }

    /**
     * @param array<int, int> $prices
     */
    private function createProductWithVariants(int $id, array $prices): TestProduct
    {
        $product = new TestProduct('Product '.$id);
        (new \ReflectionProperty($product, 'id'))->setValue($product, $id);

        foreach ($prices as $index => $price) {
            $choice = ProductVariantChoice::create(new TestProductOptionValue('v'.$index, 'V'.$index));
            $variant = (new TestProductVariant($choice))->setPrice($price);
            $product->addVariant($variant);
        }

        return $product;
    }
}
