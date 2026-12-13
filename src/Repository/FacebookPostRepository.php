<?php

namespace App\Repository;

use App\Entity\FacebookPost;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FacebookPost>
 */
class FacebookPostRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FacebookPost::class);
    }

    /** @return FacebookPost[] */
    public function findLatest(int $limit = 100): array
    {
        return $this->findBy([], ['publishedAt' => 'DESC'], $limit);
    }

    /** @return FacebookPost[] */
    public function findVisible(int $limit): array
    {
        return $this->findBy(['visible' => true], ['publishedAt' => 'DESC'], $limit);
    }

    /** @return FacebookPost[] */
    public function findVisibleSince(\DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.visible = true')
            ->andWhere('p.publishedAt >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();
    }
}
