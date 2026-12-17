<?php

declare(strict_types=1);

namespace Siganushka\ProductBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Siganushka\ProductBundle\Entity\AbstractProduct;
use Siganushka\ProductBundle\Repository\ProductRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('siganushka:product:price-update', 'Update the lowest and highest prices for a product based on its product variants.')]
class ProductPriceUpdateCommand extends Command
{
    /**
     * @param ProductRepository<AbstractProduct> $repository
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $repository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('product-id', InputArgument::OPTIONAL, 'Update specified product.')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Update all products.')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $batchSize = 100;
        $id = $input->getArgument('product-id');
        if (\is_string($id)) {
            $products = $this->repository->findBy(compact('id'));
            if (0 === \count($products)) {
                $output->writeln(\sprintf('<error>The specified product id "%s" was not found.</error>', $id));

                return Command::FAILURE;
            }

            $total = \count($products);
            $batches = [$products];
        } elseif ($input->getOption('all')) {
            $total = (int) $this->repository->createQueryBuilder('p')
                ->select('COUNT(p.id)')
                ->getQuery()
                ->getSingleScalarResult()
            ;

            $batches = 0 === $total ? [] : $this->fetchProductBatches($batchSize);
        } else {
            $output->writeln('<error>You can either specify a product id or use the --all option to update all products.</error>');

            return Command::INVALID;
        }

        if (0 === $total) {
            return Command::SUCCESS;
        }

        $successfully = 0;
        $classMetadata = $this->entityManager->getClassMetadata(AbstractProduct::class);

        foreach ($batches as $batch) {
            foreach ($batch as $product) {
                ++$successfully;

                /** @var array<string, int|string> */
                $identifiers = $classMetadata->getIdentifierValues($product);
                $identifier = implode('-', $identifiers);

                $message = \sprintf('[%d/%d] #%s',
                    $successfully,
                    $total,
                    $identifier,
                );

                $output->writeln(\sprintf('%s processing...', $message));

                $product->recalculatePriceRange();
            }

            $this->entityManager->flush();
            $this->entityManager->clear();
        }

        return Command::SUCCESS;
    }

    /**
     * @return iterable<int, array<int, AbstractProduct>>
     */
    private function fetchProductBatches(int $batchSize): iterable
    {
        $lastId = null;
        while (true) {
            $idsQb = $this->repository->createQueryBuilder('p')
                ->select('p.id')
                ->orderBy('p.id', 'ASC')
                ->setMaxResults($batchSize)
            ;

            if (null !== $lastId) {
                $idsQb
                    ->where('p.id > :lastId')
                    ->setParameter('lastId', $lastId)
                ;
            }

            /** @var list<int|string> $ids */
            $ids = $idsQb->getQuery()->getSingleColumnResult();
            if ([] === $ids) {
                break;
            }

            $lastId = end($ids);

            /** @var array<int, AbstractProduct> $products */
            $products = $this->repository->createQueryBuilder('p')
                ->leftJoin('p.variants', 'v')
                ->addSelect('v')
                ->where('p.id IN (:ids)')
                ->setParameter('ids', $ids)
                ->orderBy('p.id', 'ASC')
                ->getQuery()
                ->getResult()
            ;

            yield $products;
        }
    }
}
