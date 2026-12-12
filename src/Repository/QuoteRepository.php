<?php

namespace App\Repository;

use App\Entity\Quote;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Quote>
 *
 * @method Quote|null find($id, $lockMode = null, $lockVersion = null)
 * @method Quote|null findOneBy(array $criteria, array $orderBy = null)
 * @method Quote[]    findAll()
 * @method Quote[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class QuoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quote::class);
    }

    /**
     * @return Quote[] Returns an array of Quote objects
     */
    public function findByProcessed(bool $processed): array
    {
        return $this->createQueryBuilder('q')
            ->andWhere('q.processed = :processed')
            ->setParameter('processed', $processed)
            ->orderBy('q.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Quote[] Returns an array of Quote objects
     */
    public function findRecent(int $limit = 10): array
    {
        return $this->createQueryBuilder('q')
            ->orderBy('q.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Devis récents qui n'ont pas encore d'offre envoyée (statut pending ou in_progress).
     *
     * @return Quote[]
     */
    public function findRecentWithoutOfferSent(int $limit = 5): array
    {
        return $this->createQueryBuilder('q')
            ->where('q.status IN (:statuses)')
            ->setParameter('statuses', ['pending', 'in_progress'])
            ->orderBy('q.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Quote[]
     */
    public function findPendingWithUser(int $limit = 5): array
    {
        return $this->createQueryBuilder('q')
            ->leftJoin('q.user', 'u')
            ->addSelect('u')
            ->where('q.status = :status')
            ->setParameter('status', 'pending')
            ->orderBy('q.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Même chose que findRecentWithoutOfferSent mais avec user pré-chargé (évite N+1).
     *
     * @return Quote[]
     */
    public function findRecentWithoutOfferSentWithUser(int $limit = 5): array
    {
        return $this->createQueryBuilder('q')
            ->leftJoin('q.user', 'u')
            ->addSelect('u')
            ->where('q.status IN (:statuses)')
            ->setParameter('statuses', ['pending', 'in_progress'])
            ->orderBy('q.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Tous les devis dont le user_id est dans la liste (avec user pré-chargé).
     * Permet de détecter la fraude pour tous les users en une seule requête.
     *
     * @param int[] $userIds
     * @return Quote[]
     */
    public function findQuotesByUserIds(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }
        $userIds = array_unique(array_filter($userIds));
        if (empty($userIds)) {
            return [];
        }
        return $this->createQueryBuilder('q')
            ->leftJoin('q.user', 'u')
            ->addSelect('u')
            ->where('q.user IN (:ids)')
            ->setParameter('ids', $userIds)
            ->getQuery()
            ->getResult();
    }

    /**
     * Devis « complétés » : terminé, accepté, converti, expédié ou livré.
     *
     * @return Quote[]
     */
    public function findCompletedQuotes(): array
    {
        return $this->createQueryBuilder('q')
            ->where('q.status IN (:statuses)')
            ->setParameter('statuses', ['completed', 'accepted', 'converted', 'shipped', 'delivered'])
            ->orderBy('q.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les devis complétés (terminé, accepté, converti, expédié, livré).
     */
    public function countCompleted(): int
    {
        return (int) $this->createQueryBuilder('q')
            ->select('COUNT(q.id)')
            ->where('q.status IN (:statuses)')
            ->setParameter('statuses', ['completed', 'accepted', 'converted', 'shipped', 'delivered'])
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Devis pour le dashboard avec items et user pré-chargés (évite N+1).
     *
     * @param string[] $statuses un ou plusieurs statuts (ex. ['pending'], ['completed','accepted',...])
     * @return Quote[]
     */
    public function findForDashboard(array $statuses, string $order = 'DESC', ?string $search = null): array
    {
        if (empty($statuses)) {
            return [];
        }

        $qb = $this->createQueryBuilder('q')
            ->leftJoin('q.items', 'i')
            ->addSelect('i')
            ->leftJoin('q.user', 'u')
            ->addSelect('u')
            ->where('q.status IN (:statuses)')
            ->setParameter('statuses', $statuses)
            ->orderBy('q.createdAt', $order);

        $search = $search !== null ? trim($search) : '';
        if ($search !== '') {
            $qb->distinct();

            $orX = $qb->expr()->orX(
                $qb->expr()->like('LOWER(q.quoteNumber)', ':search'),
                $qb->expr()->like('LOWER(q.firstName)', ':search'),
                $qb->expr()->like('LOWER(q.lastName)', ':search'),
                $qb->expr()->like("LOWER(CONCAT(q.firstName, ' ', q.lastName))", ':search'),
                $qb->expr()->like('LOWER(q.email)', ':search'),
                $qb->expr()->like('LOWER(q.phone)', ':search'),
                $qb->expr()->like('LOWER(q.company)', ':search'),
                $qb->expr()->like('LOWER(i.productType)', ':search'),
                $qb->expr()->like('LOWER(i.otherProductType)', ':search'),
                $qb->expr()->like('LOWER(i.description)', ':search')
            );

            $idCandidate = ltrim($search, '#');
            if (ctype_digit($idCandidate)) {
                $orX->add($qb->expr()->eq('q.id', ':searchId'));
                $qb->setParameter('searchId', (int) $idCandidate);
            }

            $qb->andWhere($orX)
                ->setParameter('search', '%' . mb_strtolower($search) . '%');
        }

        $quotes = $qb->getQuery()->getResult();
        $this->preloadOffers($quotes);

        return $quotes;
    }

    /**
     * Devis marqués comme traités/complétés sans aucune offre PDF générée.
     *
     * @return Quote[]
     */
    public function findCompletedWithoutOfferPdf(): array
    {
        return $this->createQueryBuilder('q')
            ->where('q.status IN (:statuses)')
            ->andWhere(
                'NOT EXISTS (
                    SELECT 1 FROM App\Entity\QuoteOffer o2
                    WHERE o2.quote = q
                    AND o2.pdfFilePath IS NOT NULL
                    AND o2.pdfFilePath != :empty
                )'
            )
            ->setParameter('statuses', ['completed', 'accepted', 'converted', 'shipped', 'delivered'])
            ->setParameter('empty', '')
            ->orderBy('q.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Compte les devis par user_id pour une liste d'ids (une seule requête).
     *
     * @param int[] $userIds
     * @return array<int, int> [user_id => nombre de devis]
     */
    public function countByUserIds(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }
        $userIds = array_unique(array_filter($userIds));
        if (empty($userIds)) {
            return [];
        }
        $rs = $this->createQueryBuilder('q')
            ->select('IDENTITY(q.user) AS uid', 'COUNT(q.id) AS cnt')
            ->where('q.user IN (:ids)')
            ->setParameter('ids', $userIds)
            ->groupBy('q.user')
            ->getQuery()
            ->getArrayResult();
        $map = [];
        foreach ($rs as $row) {
            $map[(int) $row['uid']] = (int) $row['cnt'];
        }
        return $map;
    }

    /**
     * Compte le nombre de devis pour un utilisateur donné
     */
    public function countByUser(User $user): int
    {
        return $this->createQueryBuilder('q')
            ->select('COUNT(q.id)')
            ->where('q.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Tous les articles déjà enregistrés pour ce compte.
     */
    public function sumItemCountForUser(User $user): int
    {
        if ($user->getId() === null) {
            return 0;
        }

        return (int) $this->createQueryBuilder('q')
            ->select('COUNT(i.id)')
            ->join('q.items', 'i')
            ->where('q.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param int[] $userIds
     * @return array<int, int> [user_id => nombre d'articles]
     */
    public function sumItemCountByUserIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('q')
            ->select('IDENTITY(q.user) AS uid', 'COUNT(i.id) AS cnt')
            ->join('q.items', 'i')
            ->where('q.user IN (:ids)')
            ->setParameter('ids', $userIds)
            ->groupBy('q.user')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['uid']] = (int) $row['cnt'];
        }

        return $map;
    }

    /**
     * Articles des devis du même compte créés avant celui-ci.
     */
    public function sumPriorItemCount(Quote $quote): int
    {
        $user = $quote->getUser();
        if ($user === null || $user->getId() === null) {
            return 0;
        }

        $qb = $this->createQueryBuilder('q')
            ->select('COUNT(i.id)')
            ->join('q.items', 'i')
            ->where('q.user = :user')
            ->setParameter('user', $user);

        if ($quote->getId() !== null && $quote->getCreatedAt() !== null) {
            $qb->andWhere('(q.createdAt < :createdAt OR (q.createdAt = :createdAt AND q.id < :id))')
                ->setParameter('createdAt', $quote->getCreatedAt())
                ->setParameter('id', $quote->getId());
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param int[] $userIds
     * @return array<int, list<array{id: int, createdAt: \DateTimeInterface|string, itemCount: int}>>
     */
    public function itemStatsByUserIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter($userIds)));
        if ($userIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('q')
            ->select('IDENTITY(q.user) AS uid', 'q.id AS id', 'q.createdAt AS createdAt', 'COUNT(i.id) AS itemCount')
            ->leftJoin('q.items', 'i')
            ->where('q.user IN (:ids)')
            ->setParameter('ids', $userIds)
            ->groupBy('q.id')
            ->addGroupBy('q.createdAt')
            ->addGroupBy('q.user')
            ->orderBy('q.createdAt', 'ASC')
            ->addOrderBy('q.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $uid = (int) $row['uid'];
            $map[$uid][] = [
                'id' => (int) $row['id'],
                'createdAt' => $row['createdAt'],
                'itemCount' => (int) $row['itemCount'],
            ];
        }

        return $map;
    }

    /**
     * @param list<array{id: int|string, createdAt: \DateTimeInterface|string, itemCount: int|string}> $rows
     */
    public static function sumPriorFromRows(Quote $quote, array $rows): int
    {
        $user = $quote->getUser();
        if ($user === null || $user->getId() === null) {
            return 0;
        }

        $prior = 0;
        $quoteId = $quote->getId();
        $quoteAt = $quote->getCreatedAt()?->getTimestamp();

        foreach ($rows as $row) {
            $rowId = (int) $row['id'];
            $itemCount = (int) $row['itemCount'];
            if ($quoteId === null || $quoteAt === null) {
                $prior += $itemCount;
                continue;
            }
            if ($rowId === $quoteId) {
                continue;
            }

            $createdAt = $row['createdAt'];
            $rowAt = $createdAt instanceof \DateTimeInterface
                ? $createdAt->getTimestamp()
                : strtotime((string) $createdAt);

            if ($rowAt < $quoteAt || ($rowAt === $quoteAt && $rowId < $quoteId)) {
                $prior += $itemCount;
            }
        }

        return $prior;
    }

    public function save(Quote $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Compte les devis en attente (status = pending) non traités depuis plus de X jours.
     */
    public function countPendingOlderThanDays(int $days): int
    {
        $limit = (new \DateTimeImmutable())->modify("-{$days} days");

        return (int) $this->createQueryBuilder('q')
            ->select('COUNT(q.id)')
            ->where('q.status = :status')
            ->andWhere('q.createdAt <= :limit')
            ->setParameter('status', 'pending')
            ->setParameter('limit', $limit)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Trouve un devis avec ses offres pré-chargées
     */
    public function findOneWithOffers(int $id): ?Quote
    {
        return $this->createQueryBuilder('q')
            ->leftJoin('q.offers', 'o')
            ->addSelect('o')
            ->where('q.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Devis dont les frais sont passés ou doivent passer par Papi.
     *
     * @return Quote[]
     */
    public function findWithPapiPayment(): array
    {
        return $this->createQueryBuilder('q')
            ->leftJoin('q.items', 'i')
            ->addSelect('i')
            ->andWhere('q.paymentStatus IN (:statuses)')
            ->setParameter('statuses', ['pending', 'completed'])
            ->orderBy('q.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Charge un devis avec ses offres
     */
    public function loadWithOffers(int $id): ?Quote
    {
        return $this->createQueryBuilder('q')
            ->select('q', 'o')
            ->leftJoin('q.offers', 'o')
            ->where('q.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return array<string, int> numéro de devis => id
     */
    public function mapIdsByQuoteNumber(): array
    {
        $rows = $this->createQueryBuilder('q')
            ->select('q.id AS id', 'q.quoteNumber AS quoteNumber')
            ->andWhere('q.quoteNumber IS NOT NULL')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            if (is_string($row['quoteNumber']) && $row['quoteNumber'] !== '') {
                $map[$row['quoteNumber']] = (int) $row['id'];
            }
        }

        return $map;
    }

    /**
     * @param list<string> $statuses
     *
     * @return list<string>
     */
    public function listQuoteNumbersByPaymentStatus(array $statuses): array
    {
        if ($statuses === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('q')
            ->select('q.quoteNumber AS quoteNumber')
            ->andWhere('q.paymentStatus IN (:statuses)')
            ->andWhere('q.quoteNumber IS NOT NULL')
            ->setParameter('statuses', $statuses)
            ->getQuery()
            ->getArrayResult();

        $numbers = [];
        foreach ($rows as $row) {
            if (is_string($row['quoteNumber']) && $row['quoteNumber'] !== '') {
                $numbers[] = $row['quoteNumber'];
            }
        }

        return $numbers;
    }

    /**
     * @param list<Quote> $quotes
     */
    private function preloadOffers(array $quotes): void
    {
        if ($quotes === []) {
            return;
        }

        $this->createQueryBuilder('q')
            ->leftJoin('q.offers', 'o')
            ->addSelect('o')
            ->leftJoin('o.productProposals', 'p')
            ->addSelect('p')
            ->where('q IN (:quotes)')
            ->setParameter('quotes', $quotes)
            ->getQuery()
            ->getResult();
    }
}
