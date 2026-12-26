<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Repository;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Siganushka\GenericBundle\Repository\GenericEntityRepository;
use Siganushka\ProductBundle\Dto\ProductQueryDto;
use Siganushka\ProductBundle\Entity\AbstractProduct;

/**
 * @template T of AbstractProduct = AbstractProduct
 *
 * @extends GenericEntityRepository<T>
 */
class ProductRepository extends GenericEntityRepository
{
    /**
     * @deprecated since 1.4, use createQueryBuilderWithQueryDto() instead.
     */
    public function createQueryBuilderFromDto(string $alias, ProductQueryDto $dto): QueryBuilder
    {
        return $this->createQueryBuilderWithQueryDto($alias, $dto);
    }

    #[\Override]
    public function prepareQuery(Query $query): Query
    {
        $query->setFetchMode($this->getClassName(), 'img', ClassMetadata::FETCH_EAGER);
        $query->setFetchMode($this->getClassName(), 'options', ClassMetadata::FETCH_EAGER);
        $query->setFetchMode($this->getClassName(), 'variants', ClassMetadata::FETCH_EAGER);

        return $query;
    }
}
