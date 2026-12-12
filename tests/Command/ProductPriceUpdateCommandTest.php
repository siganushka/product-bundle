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

        $iterQuery = $this->createMock(Query::class);
        $iterQuery->expects(static::once())->method('toIterable')->willReturn(new \ArrayIterator([$product1, $product2]));

        $iterQb = $this->createMock(QueryBuilder::class);
        $iterQb->expects(static::once())->method('getQuery')->willReturn($iterQuery);

        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(static::exactly(2))
            ->method('createQueryBuilder')
            ->with('p')
            ->willReturnOnConsecutiveCalls($countQb, $iterQb)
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
