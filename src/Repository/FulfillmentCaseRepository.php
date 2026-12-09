<?php

namespace App\Repository;

use App\Entity\FulfillmentCase;
use App\Entity\ImportOrder;
use App\Entity\Quote;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FulfillmentCase>
 */
class FulfillmentCaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FulfillmentCase::class);
    }

    public function findOneByQuote(Quote $quote): ?FulfillmentCase
    {
        return $this->findOneBy(['quote' => $quote]);
    }

    public function findOneByImportOrder(ImportOrder $order): ?FulfillmentCase
    {
        return $this->findOneBy(['importOrder' => $order]);
    }

    /**
     * @return FulfillmentCase[]
     */
    public function findOpenWithDetails(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.lines', 'l')->addSelect('l')
            ->leftJoin('c.shipments', 's')->addSelect('s')
            ->leftJoin('c.quote', 'q')->addSelect('q')
            ->leftJoin('c.importOrder', 'o')->addSelect('o')
            ->orderBy('c.updatedAt', 'DESC')
            ->addOrderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
