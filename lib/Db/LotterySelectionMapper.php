<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<LotterySelection>
 */
class LotterySelectionMapper extends QBMapper
{
    public const TABLE = LotterySelection::TABLE;

    public function __construct(
        IDBConnection $db,
    ) {
        parent::__construct($db, self::TABLE, LotterySelection::class);
    }

    /**
     * Find selections by run ID
     *
     * @return LotterySelection[]
     */
    public function findByRunId(int $runId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('run_id', $qb->createNamedParameter($runId, IQueryBuilder::PARAM_INT)))
            ->orderBy('rank', 'ASC');

        return $this->findEntities($qb);
    }

    /**
 * Find selection by ID
 *
 * @throws \OCP\AppFramework\Db\DoesNotExistException
 */
    public function find(int $id): LotterySelection
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

        return $this->findEntity($qb);
    }

    /**
     * Target IDs (of $targetType) where the user has an **accepted** lottery
     * selection on the participation row for that target.
     *
     * @param  int[] $targetIds
     * @return int[] target_id list
     */
    public function findAcceptedTargetIdsForUser(
        string $targetType,
        array $targetIds,
        string $userId,
    ): array {
        if (empty($targetIds) || $userId === '') {
            return [];
        }

        $qb = $this->db->getQueryBuilder();
        $qb->selectDistinct('p.target_id')
           ->from(LotterySelection::TABLE, 'ls')
           ->innerJoin(
               'ls',
               Participation::TABLE,
               'p',
               $qb->expr()->eq('p.id', 'ls.participation_id')
           )
           ->where($qb->expr()->eq('p.target_type', $qb->createNamedParameter($targetType, IQueryBuilder::PARAM_STR)))
           ->andWhere($qb->expr()->in('p.target_id', $qb->createNamedParameter($targetIds, IQueryBuilder::PARAM_INT_ARRAY)))
           ->andWhere($qb->expr()->eq('ls.selected_user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
           ->andWhere($qb->expr()->eq('ls.status', $qb->createNamedParameter(LotterySelection::STATUS_ACCEPTED, IQueryBuilder::PARAM_STR)));

        $stmt = $qb->executeQuery();
        $ids = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        $stmt->closeCursor();
        return $ids;
    }

    /**
     * Find selections by participation ID
     *
     * @return LotterySelection[]
     */
    public function findByParticipationId(int $participationId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('participation_id', $qb->createNamedParameter($participationId, IQueryBuilder::PARAM_INT)))
            ->orderBy('selected_at', 'DESC');

        return $this->findEntities($qb);
    }

    /**
     * Find selections by user ID
     *
     * @return LotterySelection[]
     */
    public function findByUserId(string $userId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('selected_user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->orderBy('selected_at', 'DESC');

        return $this->findEntities($qb);
    }

    /**
     * Find selection by user and participation
     */
    public function findByUserAndParticipation(string $userId, int $participationId): ?LotterySelection
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('selected_user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->eq('participation_id', $qb->createNamedParameter($participationId, IQueryBuilder::PARAM_INT)))
            ->setMaxResults(1);

        try {
            return $this->findEntity($qb);
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return null;
        }
    }

    /**
 * Delete all selections for a given participation.
 */
    public function deleteByParticipationId(int $participationId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq(
                'participation_id',
                $qb->createNamedParameter($participationId, IQueryBuilder::PARAM_INT)
            ));

        return $qb->executeStatement();
    }

    /**
     * Find pending selections that are about to expire
     *
     * @return LotterySelection[]
     */
    public function findExpiring(int $threshold): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter(LotterySelection::STATUS_PENDING, IQueryBuilder::PARAM_STR)))
            ->andWhere($qb->expr()->lt('expires_at', $qb->createNamedParameter($threshold, IQueryBuilder::PARAM_INT)));

        return $this->findEntities($qb);
    }

    /**
     * Count selections by run ID
     */
    public function countByRunId(int $runId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'count'))
            ->from($this->getTableName())
            ->where($qb->expr()->eq('run_id', $qb->createNamedParameter($runId, IQueryBuilder::PARAM_INT)));

        $result = $qb->executeQuery()->fetch();
        return (int) ($result['count'] ?? 0);
    }

    /**
     * Update selection status
     */
    public function updateStatus(int $id, string $status, ?int $acceptedAt = null): ?LotterySelection
    {
        $selection = $this->find($id);
        if ($selection === null) {
            return null;
        }

        $selection->setStatus($status);
        if ($acceptedAt !== null) {
            $selection->setAcceptedAt($acceptedAt);
        }
        return $this->update($selection);
    }

    /**
     * Count selections by status
     */
    public function countByStatus(string $status): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'count'))
            ->from($this->getTableName())
            ->where($qb->expr()->eq('status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR)));

        $result = $qb->executeQuery()->fetch();
        return (int) ($result['count'] ?? 0);
    }
}
