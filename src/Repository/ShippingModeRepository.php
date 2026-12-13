<?php

namespace App\Repository;

use App\Entity\FulfillmentCase;
use App\Entity\FulfillmentShipment;
use App\Entity\ImportOrder;
use App\Entity\Quote;
use App\Entity\ShippingMode;
use App\Entity\ShippingOption;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ShippingMode>
 */
class ShippingModeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShippingMode::class);
    }

    /** @return list<ShippingMode> */
    public function findOrdered(): array
    {
        return $this->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** Un mode utilisé par un devis, une offre, une commande ou un envoi ne se supprime pas. */
    public function isUsed(ShippingMode $mode): bool
    {
        $queries = [
            [Quote::class, 'e.shippingMethod LIKE :value', '%"'.$mode->getCode().'"%'],
            [ShippingOption::class, 'e.name = :value', $mode->getName()],
            [ImportOrder::class, 'e.shippingType IN (:value)', [$mode->getCode(), str_replace('aerien_', 'air_', $mode->getCode())]],
            [FulfillmentCase::class, 'e.preferredMode = :value', $mode->getCode()],
            [FulfillmentShipment::class, 'e.shippingMode = :value', $mode->getCode()],
        ];

        foreach ($queries as [$class, $condition, $value]) {
            $count = (int) $this->getEntityManager()
                ->createQuery(sprintf('SELECT COUNT(e.id) FROM %s e WHERE %s', $class, $condition))
                ->setParameter('value', $value)
                ->getSingleScalarResult();
            if ($count > 0) {
                return true;
            }
        }

        return false;
    }
}
