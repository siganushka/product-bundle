<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\GenericBundle\Dto\DateRangeDto;
use Siganushka\ProductBundle\Dto\ProductQueryDto;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Siganushka\ProductBundle\Tests\Fixtures\TestProduct;

class ProductRepositoryTest extends TestCase
{
    public function testCreateQueryBuilderFromDto(): void
    {
        $repository = $this->createRepository();

        $dto = new ProductQueryDto(
            name: 'Shirt',
            lowestPrice: 100,
            highestPrice: 500,
            createdAt: new DateRangeDto(
                startAt: new \DateTimeImmutable('2026-01-01'),
                endAt: new \DateTimeImmutable('2026-12-31'),
            ),
        );

        $qb = $repository->createQueryBuilderFromDto('p', $dto);
        $dql = $qb->getDQL();

        static::assertStringContainsString('SELECT p', $dql);
        static::assertStringContainsString('ORDER BY p.id DESC', $dql);
        static::assertStringContainsString('p.name LIKE', $dql);
        static::assertStringContainsString('p.lowestPrice >=', $dql);
        static::assertStringContainsString('p.highestPrice <=', $dql);
        static::assertStringContainsString('p.createdAt >=', $dql);
        static::assertStringContainsString('p.createdAt <=', $dql);
    }

    public function testPrepareQueryAppliesDefaultFetchModes(): void
    {
        $query = $this->createMock(Query::class);
        $fetchModes = [];
        $query->expects(static::exactly(3))
            ->method('setFetchMode')
            ->willReturnCallback(static function (string $class, string $field, int $fetchMode) use (&$fetchModes, $query): Query {
                $fetchModes[] = [$class, $field, $fetchMode];

                return $query;
            })
        ;

        $repository = $this->createRepository();

        static::assertSame($query, $repository->prepareQuery($query));
        static::assertSame([
            [TestProduct::class, 'img', ClassMetadata::FETCH_EAGER],
            [TestProduct::class, 'options', ClassMetadata::FETCH_EAGER],
            [TestProduct::class, 'variants', ClassMetadata::FETCH_EAGER],
        ], $fetchModes);
    }

    /**
     * @return ProductRepository<TestProduct>
     */
    private function createRepository(): ProductRepository
    {
        $metadata = new ClassMetadata(TestProduct::class);
        $metadata->setIdentifier(['id']);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturn($metadata);
        $em->method('createQueryBuilder')->willReturnCallback(static fn () => new QueryBuilder($em));

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new ProductRepository($registry, TestProduct::class);
    }
}
