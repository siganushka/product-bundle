<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Tests\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Siganushka\ProductBundle\Repository\ProductVariantRepository;
use Siganushka\ProductBundle\Tests\Fixtures\TestProductVariant;

class ProductVariantRepositoryTest extends TestCase
{
    public function testCreateQueryBuilderByEnabled(): void
    {
        $repository = $this->createRepository();

        $qb = $repository->createQueryBuilderByEnabled('v', true);

        static::assertStringContainsString('SELECT v', $qb->getDQL());
        static::assertStringContainsString('v.enabled = :enabled', $qb->getDQL());
        static::assertStringContainsString('ORDER BY v.id DESC', $qb->getDQL());
        static::assertTrue($qb->getParameter('enabled')?->getValue());

        $qbDisabled = $repository->createQueryBuilderByEnabled('v', false);
        static::assertFalse($qbDisabled->getParameter('enabled')?->getValue());
    }

    /**
     * @return ProductVariantRepository<TestProductVariant>
     */
    private function createRepository(): ProductVariantRepository
    {
        $metadata = new ClassMetadata(TestProductVariant::class);
        $metadata->setIdentifier(['id']);

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getClassMetadata')->willReturn($metadata);
        $em->method('createQueryBuilder')->willReturnCallback(static fn () => new QueryBuilder($em));

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($em);

        return new ProductVariantRepository($registry, TestProductVariant::class);
    }
}
