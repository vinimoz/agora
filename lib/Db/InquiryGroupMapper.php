<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Db;

use Exception;
use OCA\Agora\UserSession;
use OCA\Agora\Exceptions\ForbiddenException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * @template-extends QBMapper<InquiryGroup>
 */
class InquiryGroupMapper extends QBMapper
{
    public const TABLE = InquiryGroup::TABLE;
    public const CONCAT_SEPARATOR = ',';

    /**
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function __construct(
        IDBConnection $db,
        private UserSession $userSession,
        private GroupRelationMapper $groupRelationMapper,
        private UserRelationMapper $userRelationMapper,
        private ParticipationMapper $participationMapper,
        private ShareMapper $shareMapper,
        private LotterySelectionMapper $lotterySelectionMapper,
        private LoggerInterface $logger,
    ) {
        parent::__construct($db, InquiryGroup::TABLE, InquiryGroup::class);
    }

    /**
     * List all InquiryGroups (no soft-delete filter — use findActive() for that).
     *
     * @return InquiryGroup[]
     */
    public function list(): array
    {
        $qb = $this->buildQuery();
        $qb->orderBy('title', 'ASC')
     ->addOrderBy(self::TABLE . '.id', 'ASC');

        $inquiryGroups = $this->findEntities($qb);

        $this->hydrate($inquiryGroups);
        return $inquiryGroups;
    }
    /**
     * Find an InquiryGroup by its ID
     */
    public function find(int $id): InquiryGroup
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

        $inquiryGroup = $this->findEntity($qb);
        $this->hydrateOne($inquiryGroup);

        return $inquiryGroup;
    }

    public function loadFieldsMisc(InquiryGroup $inquiryGroup): void
    {
        $this->loadDynamicFields($inquiryGroup);
    }

    public function update($entity): InquiryGroup
    {
        if (!$entity instanceof InquiryGroup) {
            return parent::update($entity);
        }
        if (!$entity->getIsAllowed(InquiryGroup::PERMISSION_EDIT)) {
            throw new \OCA\Agora\Exceptions\ForbiddenException(
                'Only owner, admin or group editor may modify inquiry group ' . $entity->getId()
            );
        }
        return parent::update($entity);
    }

    public function delete($entity): InquiryGroup
    {
        if (!$entity instanceof InquiryGroup) {
            return parent::delete($entity);
        }
        if (!$entity->getIsAllowed(InquiryGroup::PERMISSION_DELETE)) {
            throw new \OCA\Agora\Exceptions\ForbiddenException(
                'Only owner, admin or group editor may delete inquiry group ' . $entity->getId()
            );
        }
        return parent::delete($entity);
    }

    public function add(InquiryGroup $inquiryGroup): InquiryGroup
    {
        $userId = $this->userSession->getCurrentUserId();
        if ($userId === '') {
            throw new ForbiddenException('Must be logged in to create an inquiry group');
        }

        $isAdmin = $this->userSession->isAdmin();
        $isGroupEditor = false;
        try {
            $isGroupEditor = (bool) $this->userSession->isGroupEditor();
        } catch (\Throwable $e) {
            $isGroupEditor = false;
        }

        if (!$isAdmin && !$isGroupEditor) {
            throw new ForbiddenException(
                'Only admin or group editor may create an inquiry group'
            );
        }

        $inquiryGroup->setCreated(time());
        $inquiryGroup->setOwner($userId);
        return $this->insert($inquiryGroup);
    }

    protected function joinIsShared(
        IQueryBuilder &$qb,
        string $fromAlias,
        ?string $currentUserId,
        array $userGroups,
    ): void {
        if ($currentUserId === null || $currentUserId === '') {
            $qb->addSelect($qb->createFunction('0 AS is_shared'));
            return;
        }
        $sql = sprintf(
            "CASE WHEN EXISTS (
        SELECT 1 FROM `*PREFIX*%s` s
        WHERE s.group_id = %s.id
        AND s.deleted = 0
        AND s.type IN ('user','admin','group','email','contact','external')
        AND (s.user_id = :is_shared_user OR s.user_id IN (:is_shared_groups))
    ) THEN 1 ELSE 0 END AS is_shared",
            Share::TABLE,
            $fromAlias
        );

        $qb->addSelect($qb->createFunction($sql));
        $qb->setParameter('is_shared_user', $currentUserId, IQueryBuilder::PARAM_STR);
        $qb->setParameter('is_shared_groups', $userGroups ?: [''], IQueryBuilder::PARAM_STR_ARRAY);

    }

    private function loadParticipationLevels(array $inquiryGroups): void
    {
        if (empty($inquiryGroups)) {
            return;
        }

        $ids = array_values(array_unique(array_map(
            static fn ($g) => $g instanceof InquiryGroup ? (int)$g->getId() : (int)$g,
            $inquiryGroups
        )));
        if (empty($ids)) {
            return;
        }

        // 1. Policies — ALWAYS load (evaluateCanParticipate needs them, even for guests)
        $policies = $this->participationMapper->findByTargets(
            Participation::TARGET_INQUIRY_GROUP,
            $ids
        );
        foreach ($inquiryGroups as $group) {
            if ($group instanceof InquiryGroup) {
                $group->setParticipationPolicy($policies[(int)$group->getId()] ?? null, false);
            }
        }

        $userId = $this->userSession->getCurrentUserId();
        if ($userId === '') {
            return; // no levels for anonymous
        }

        $groupNames = $this->userSession->getCurrentUser()->getGroups();

        // 2. Relations — only if any policy is users/groups/null
        $needRelations = false;
        foreach ($ids as $id) {
            $p = $policies[$id] ?? null;
            $pt = $p?->getPolicyType();
            if ($p === null || $pt === Participation::POLICY_USERS || $pt === Participation::POLICY_GROUPS) {
                $needRelations = true;
                break;
            }
        }

        $userLevels = $needRelations
            ? $this->userRelationMapper->getParticipationLevelsForUserAndTargets(
                UserRelation::TARGET_INQUIRY_GROUP,
                $ids,
                $userId
            )
            : [];

        $groupLevels = $needRelations && !empty($groupNames)
            ? $this->groupRelationMapper->getParticipationLevelsForGroupsAndTargets(
                GroupRelation::TARGET_INQUIRY_GROUP,
                $ids,
                $groupNames
            )
            : [];

        // 3. Lottery grants — only if any policy is lottery
        $needLottery = false;
        foreach ($ids as $id) {
            if (($policies[$id] ?? null)?->getPolicyType() === Participation::POLICY_LOTTERY) {
                $needLottery = true;
                break;
            }
        }
        $acceptedLotteryIds = $needLottery
            ? array_flip($this->lotterySelectionMapper->findAcceptedTargetIdsForUser(
                Participation::TARGET_INQUIRY_GROUP,
                $ids,
                $userId
            ))
            : [];

        // 4. Shares — group shares (group_id column)
        $shareLevels = $this->shareMapper->findApplicableShareLevelsForTargets(
            'inquiry_group',
            $ids,
            $userId,
            $groupNames
        );

        // 5. Compute combined per group
        foreach ($inquiryGroups as $group) {
            if (!$group instanceof InquiryGroup) {
                continue;
            }
            $id = (int)$group->getId();
            $policy = $policies[$id] ?? null;
            $pt = $policy?->getPolicyType();

            if ($group->getOwner() === $userId) {
                $group->setParticipationLevel(ParticipationLevel::ALL);
                continue;
            }

            $level = 0;

            if ($policy !== null) {
                $config = $policy->getPolicyConfig() ?? [];
                if ($pt === Participation::POLICY_EVERYONE) {
                    $level |= (int) ($config['participation_level'] ?? ParticipationLevel::ALL);
                } elseif ($pt === Participation::POLICY_LOTTERY && isset($acceptedLotteryIds[$id])) {
                    $level |= (int) ($config['participation_level'] ?? ParticipationLevel::ALL);
                }
            }

            $usesRelations = $policy === null
                || $pt === Participation::POLICY_USERS
                || $pt === Participation::POLICY_GROUPS;
            if ($usesRelations) {
                $level |= $userLevels[$id]  ?? 0;
                $level |= $groupLevels[$id] ?? 0;
            }
            $level |= $shareLevels[$id] ?? 0;

            // InquiryGroup only supports VOTE and CREATE participation bits.
            $level &= (ParticipationLevel::VOTE | ParticipationLevel::CREATE);

            $group->setParticipationLevel($level);

        }
    }

    public function get(int $id, bool $getDeleted = false, bool $withMiscFields = true): InquiryGroup
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
        if (!$getDeleted) {
            $qb->andWhere($qb->expr()->eq(self::TABLE . '.deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));
        }
        $inquiryGroup = $this->findEntity($qb);
        $this->hydrateOne($inquiryGroup, $withMiscFields);
        return $inquiryGroup;
    }

    /**
     * @return InquiryGroup[]
     */
    public function findActive(): array
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.deleted', $qb->expr()->literal(0)))
           ->orderBy('created', 'ASC')->addOrderBy('title', 'ASC');
        $groups = $this->findEntities($qb);
        $this->hydrate($groups);
        return $groups;
    }

    /**
     * @return InquiryGroup[]
     */
    public function findExpired(): array
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->lt(self::TABLE . '.expire', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT)))
     ->andWhere($qb->expr()->isNotNull(self::TABLE . '.expire'))
     ->orderBy('created', 'ASC')
     ->addOrderBy('title', 'ASC');

        $inquiryGroups = $this->findEntities($qb);

        $this->hydrate($inquiryGroups);
        return $inquiryGroups;
    }

    /**
     * Get visibility groups for an inquiry group
     */
    public function getVisibilityGroupsForGroup(int $groupId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('group_id')
     ->from(GroupRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(GroupRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('target_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(GroupRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)));

        $result = $qb->executeQuery();
        $groupIds = $result->fetchAll(\PDO::FETCH_COLUMN);
        $result->closeCursor();

        return array_map('strval', $groupIds);
    }
    /**
     * Persist only the `visibility` column for a group.
     * Needed because InquiryGroup::setVisibility() is a hand-written
     * setter and OCP\Entity's update() only writes fields it tracked
     * as dirty via its magic setters.
     */
    public function saveVisibility(InquiryGroup $group): void
    {
        $qb = $this->db->getQueryBuilder();

        $qb->update(InquiryGroup::TABLE)
            ->set(
                'visibility',
                $qb->createNamedParameter($group->getVisibility(), IQueryBuilder::PARAM_STR)
            )
            ->where(
                $qb->expr()->eq(
                    'id',
                    $qb->createNamedParameter($group->getId(), IQueryBuilder::PARAM_INT)
                )
            );

        $qb->executeStatement();
    }

    /**
 * @param string[] $userGroupIds
 * @return int[]
 */
    private function getSharedGroupIdsForUser(string $userId, array $userGroupIds): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->selectDistinct('s.group_id')
            ->from(Share::TABLE, 's')
            ->where($qb->expr()->eq('s.deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNotNull('s.group_id'))
            ->andWhere($qb->expr()->in(
                's.type',
                $qb->createNamedParameter(
                    ['user', 'admin', 'group', 'public', 'email', 'contact', 'external'],
                    IQueryBuilder::PARAM_STR_ARRAY
                )
            ));

        $recipient = $qb->expr()->orX(
            $qb->expr()->eq('s.user_id', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
        );
        if (!empty($userGroupIds)) {
            $recipient->add($qb->expr()->in(
                's.user_id',
                $qb->createNamedParameter($userGroupIds, IQueryBuilder::PARAM_STR_ARRAY)
            ));
        }
        $qb->andWhere($recipient);

        $stmt = $qb->executeQuery();
        $ids = array_map(static fn (array $r): int => (int) $r['group_id'], $stmt->fetchAll());
        $stmt->closeCursor();

        return array_values(array_unique($ids));
    }

    private function getParticipantsVisibilityGroupIds(
        string $currentUserId,
        array $userGroupIds
    ): array {
        // 1. All groups with visibility=participants (non-deleted)
        $qb = $this->db->getQueryBuilder();
        $qb->select(self::TABLE . '.id')
            ->from($this->getTableName(), self::TABLE)
            ->where($qb->expr()->eq(
                self::TABLE . '.visibility',
                $qb->createNamedParameter(InquiryGroup::VISIBILITY_PARTICIPANTS)
            ))
            ->andWhere($qb->expr()->eq(
                self::TABLE . '.deleted',
                $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)
            ));

        $stmt = $qb->executeQuery();
        $allIds = array_map(static fn (array $r): int => (int) $r['id'], $stmt->fetchAll());
        $stmt->closeCursor();

        if (empty($allIds)) {
            return [];
        }

        // 2. Bulk-fetch policies (may be empty — do NOT early-return)
        $policyQb = $this->db->getQueryBuilder();
        $policyQb->select('*')
            ->from(Participation::TABLE)
            ->where($policyQb->expr()->eq(
                'target_type',
                $policyQb->createNamedParameter(Participation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)
            ))
            ->andWhere($policyQb->expr()->in(
                'target_id',
                $policyQb->createNamedParameter($allIds, IQueryBuilder::PARAM_INT_ARRAY)
            ));

        $pStmt = $policyQb->executeQuery();
        $policies = [];
        while ($row = $pStmt->fetch()) {
            $policies[(int) $row['target_id']] = $row;
        }
        $pStmt->closeCursor();

        // 3. Pre-resolve user / group participation memberships
        $userParticipationIds = $this->userRelationMapper->getTargetIdsForUsers(
            UserRelation::TARGET_INQUIRY_GROUP,
            UserRelation::RELATION_PARTICIPATION,
            [$currentUserId]
        );

        $groupParticipationIds = !empty($userGroupIds)
            ? $this->groupRelationMapper->getTargetIdsForGroups(
                GroupRelation::TARGET_INQUIRY_GROUP,
                GroupRelation::RELATION_PARTICIPATION,
                $userGroupIds
            )
            : [];

        // 4. Lottery wins — through Participation
        $userLotteryIds = [];
        try {
            $lotteryQb = $this->db->getQueryBuilder();
            $lotteryQb->selectDistinct('p.target_id')
                ->from(LotterySelection::TABLE, 'ls')
                ->innerJoin(
                    'ls',
                    Participation::TABLE,
                    'p',
                    $lotteryQb->expr()->eq('p.id', 'ls.participation_id')
                )
                ->where($lotteryQb->expr()->eq(
                    'p.target_type',
                    $lotteryQb->createNamedParameter(Participation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)
                ))
                ->andWhere($lotteryQb->expr()->in(
                    'p.target_id',
                    $lotteryQb->createNamedParameter($allIds, IQueryBuilder::PARAM_INT_ARRAY)
                ))
                ->andWhere($lotteryQb->expr()->eq(
                    'ls.selected_user_id',
                    $lotteryQb->createNamedParameter($currentUserId, IQueryBuilder::PARAM_STR)
                ))
                ->andWhere($lotteryQb->expr()->in(
                    'ls.status',
                    $lotteryQb->createNamedParameter(
                        [LotterySelection::STATUS_PENDING, LotterySelection::STATUS_ACCEPTED],
                        IQueryBuilder::PARAM_STR_ARRAY
                    )
                ));

            $lStmt = $lotteryQb->executeQuery();
            $userLotteryIds = array_map(
                static fn (array $r): int => (int) $r['target_id'],
                $lStmt->fetchAll()
            );
            $lStmt->closeCursor();
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Lottery lookup failed while expanding visibility=participants: ' . $e->getMessage(),
                ['app' => 'agora']
            );
        }

        // 5. Compute allowed set
        $allowed = [];
        foreach ($allIds as $groupId) {
            $policy = $policies[$groupId] ?? null;

            if ($policy === null) {
                if (in_array($groupId, $userParticipationIds, false)
                    || in_array($groupId, $groupParticipationIds, false)
                    || in_array($groupId, $userLotteryIds, false)) {
                    $allowed[] = $groupId;
                }
                continue;
            }

            switch ($policy['policy_type'] ?? null) {
                case Participation::POLICY_EVERYONE:
                    $allowed[] = $groupId;
                    break;

                case Participation::POLICY_USERS:
                    if (in_array($groupId, $userParticipationIds, false)) {
                        $allowed[] = $groupId;
                    }
                    break;

                case Participation::POLICY_GROUPS:
                    if (in_array($groupId, $groupParticipationIds, false)) {
                        $allowed[] = $groupId;
                    }
                    break;

                case Participation::POLICY_LOTTERY:
                    if (in_array($groupId, $userLotteryIds, false)) {
                        $allowed[] = $groupId;
                    }
                    break;

                default:
                    break;
            }
        }

        return $allowed;
    }

    private function getUserGroupIds(?string $userId): array
    {
        if ($userId === null || $userId === '') {
            return [];
        }
        try {
            return array_values($this->userSession->getCurrentUser()->getGroups());
        } catch (\Throwable $e) {
            $this->logger->error('Could not get user groups: ' . $e->getMessage(), [
                'app' => 'agora',
                'userId' => $userId,
            ]);
            return [];
        }
    }

    protected function applyVisibilityFilter(
        IQueryBuilder &$qb,
        ?string $currentUserId
    ): void {
        if ($currentUserId === null || $currentUserId === '') {
            $qb->andWhere(
                $qb->expr()->eq(
                    self::TABLE . '.visibility',
                    $qb->createNamedParameter(InquiryGroup::VISIBILITY_EVERYONE)
                )
            );
            return;
        }

        $userGroupIds = $this->getUserGroupIds($currentUserId);
        $orConditions = [];

        // 1. Owner override
        $orConditions[] = $qb->expr()->eq(
            self::TABLE . '.owner',
            $qb->createNamedParameter($currentUserId)
        );

        // 2. Everyone
        $orConditions[] = $qb->expr()->eq(
            self::TABLE . '.visibility',
            $qb->createNamedParameter(InquiryGroup::VISIBILITY_EVERYONE)
        );

        // 3. Private — owner only (kept for clarity alongside #1)
        $orConditions[] = $qb->expr()->andX(
            $qb->expr()->eq(self::TABLE . '.visibility', $qb->createNamedParameter(InquiryGroup::VISIBILITY_PRIVATE)),
            $qb->expr()->eq(self::TABLE . '.owner', $qb->createNamedParameter($currentUserId))
        );

        // 4. Groups — via GroupRelationMapper
        if (!empty($userGroupIds)) {
            $visibleGroupIds = $this->groupRelationMapper->getTargetIdsForGroups(
                GroupRelation::TARGET_INQUIRY_GROUP,
                GroupRelation::RELATION_VISIBILITY,
                $userGroupIds
            );
            if (!empty($visibleGroupIds)) {
                $orConditions[] = $qb->expr()->andX(
                    $qb->expr()->eq(self::TABLE . '.visibility', $qb->createNamedParameter(InquiryGroup::VISIBILITY_GROUPS)),
                    $qb->expr()->in(
                        self::TABLE . '.id',
                        $qb->createNamedParameter($visibleGroupIds, IQueryBuilder::PARAM_INT_ARRAY)
                    )
                );
            }
        }

        // 5. Users — via UserRelationMapper
        $userVisibleGroupIds = $this->userRelationMapper->getTargetIdsForUsers(
            UserRelation::TARGET_INQUIRY_GROUP,
            UserRelation::RELATION_VISIBILITY,
            [$currentUserId]
        );
        if (!empty($userVisibleGroupIds)) {
            $orConditions[] = $qb->expr()->andX(
                $qb->expr()->eq(self::TABLE . '.visibility', $qb->createNamedParameter(InquiryGroup::VISIBILITY_USERS)),
                $qb->expr()->in(
                    self::TABLE . '.id',
                    $qb->createNamedParameter($userVisibleGroupIds, IQueryBuilder::PARAM_INT_ARRAY)
                )
            );
        }

        // 6. Participants — audience derived from the Participation policy
        $participantGroupIds = $this->getParticipantsVisibilityGroupIds(
            $currentUserId,
            $userGroupIds
        );
        if (!empty($participantGroupIds)) {
            $orConditions[] = $qb->expr()->andX(
                $qb->expr()->eq(
                    self::TABLE . '.visibility',
                    $qb->createNamedParameter(InquiryGroup::VISIBILITY_PARTICIPANTS)
                ),
                $qb->expr()->in(
                    self::TABLE . '.id',
                    $qb->createNamedParameter($participantGroupIds, IQueryBuilder::PARAM_INT_ARRAY)
                )
            );
        }

        // 7. Shared with me — direct user share OR group share on this group
        $sharedGroupIds = $this->getSharedGroupIdsForUser($currentUserId, $userGroupIds);
        if (!empty($sharedGroupIds)) {
            $orConditions[] = $qb->expr()->in(
                self::TABLE . '.id',
                $qb->createNamedParameter($sharedGroupIds, IQueryBuilder::PARAM_INT_ARRAY)
            );
        }

        $qb->andWhere($qb->expr()->orX(...$orConditions));
    }

    public function saveVisibilityGroups(InquiryGroup $inquiryGroup): void
    {
        $this->deleteVisibilityGroupsForGroup($inquiryGroup->getId());

        $groupIds = $inquiryGroup->getVisibilityGroups() ?? [];
        if (empty($groupIds)) {
            return;
        }

        $now = time();
        foreach ($groupIds as $groupId) {
            if (empty($groupId)) {
                continue;
            }

            $qb = $this->db->getQueryBuilder();
            $qb->insert(GroupRelation::TABLE)
      ->values([
          'target_type' => $qb->createNamedParameter(GroupRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR),
          'target_id' => $qb->createNamedParameter($inquiryGroup->getId(), IQueryBuilder::PARAM_INT),
          'relation_type' => $qb->createNamedParameter(GroupRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR),
          'group_id' => $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_STR),
          'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
      ])
      ->executeStatement();
        }
    }

    public function deleteVisibilityGroupsForGroup(int $groupId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(GroupRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(GroupRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('target_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(GroupRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)));

        return $qb->executeStatement();
    }

    public function loadVisibilityGroupsForMultiple(array $groups): void
    {
        if (empty($groups)) {
            return;
        }

        $groupIds = array_map(fn ($group) => $group->getId(), $groups);

        $qb = $this->db->getQueryBuilder();
        $qb->select('target_id', 'group_id')
     ->from(GroupRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(GroupRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(GroupRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->in('target_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_INT_ARRAY)));

        $result = $qb->executeQuery();
        $rows = $result->fetchAll();
        $result->closeCursor();

        $groupsByTarget = [];
        foreach ($rows as $row) {
            $targetId = (int) $row['target_id'];
            $groupsByTarget[$targetId][] = (string) $row['group_id'];
        }

        foreach ($groups as $group) {
            $group->setVisibilityGroups($groupsByTarget[$group->getId()] ?? []);
        }
    }

    public function getVisibilityUsersForGroup(int $groupId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('user_id')
     ->from(UserRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(UserRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('target_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(UserRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)));

        $result = $qb->executeQuery();
        $userIds = $result->fetchAll(\PDO::FETCH_COLUMN);
        $result->closeCursor();

        return array_map('strval', $userIds);
    }

    public function saveVisibilityUsers(InquiryGroup $inquiryGroup): void
    {
        $this->deleteVisibilityUsersForGroup($inquiryGroup->getId());

        $userIds = $inquiryGroup->getVisibilityUsers() ?? [];
        if (empty($userIds)) {
            return;
        }

        $now = time();
        foreach ($userIds as $userId) {
            if (empty($userId)) {
                continue;
            }

            $qb = $this->db->getQueryBuilder();
            $qb->insert(UserRelation::TABLE)
      ->values([
          'target_type' => $qb->createNamedParameter(UserRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR),
          'target_id' => $qb->createNamedParameter($inquiryGroup->getId(), IQueryBuilder::PARAM_INT),
          'relation_type' => $qb->createNamedParameter(UserRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR),
          'user_id' => $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR),
          'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT),
      ])
      ->executeStatement();
        }
    }

    public function deleteVisibilityUsersForGroup(int $groupId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(UserRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(UserRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('target_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(UserRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)));

        return $qb->executeStatement();
    }

    public function loadVisibilityUsersForMultiple(array $groups): void
    {
        if (empty($groups)) {
            return;
        }

        $groupIds = array_map(fn ($group) => $group->getId(), $groups);

        $qb = $this->db->getQueryBuilder();
        $qb->select('target_id', 'user_id')
     ->from(UserRelation::TABLE)
     ->where($qb->expr()->eq('target_type', $qb->createNamedParameter(UserRelation::TARGET_INQUIRY_GROUP, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->eq('relation_type', $qb->createNamedParameter(UserRelation::RELATION_VISIBILITY, IQueryBuilder::PARAM_STR)))
     ->andWhere($qb->expr()->in('target_id', $qb->createNamedParameter($groupIds, IQueryBuilder::PARAM_INT_ARRAY)));

        $result = $qb->executeQuery();
        $rows = $result->fetchAll();
        $result->closeCursor();

        $usersByTarget = [];
        foreach ($rows as $row) {
            $targetId = (int) $row['target_id'];
            $usersByTarget[$targetId][] = (string) $row['user_id'];
        }

        foreach ($groups as $group) {
            $group->setVisibilityUsers($usersByTarget[$group->getId()] ?? []);
        }
    }

    /**
     * Add an inquiry to a group
     */
    public function addInquiryToGroup(int $inquiryId, int $groupId): void
    {
        $group = $this->find($groupId); // applies visibility filter too
        if (!$group->getIsAllowed(InquiryGroup::PERMISSION_ADD_INQUIRIES)) {
            throw new ForbiddenException(
                'Not allowed to add inquiry to group ' . $groupId
            );
        }
        $qb = $this->db->getQueryBuilder();
        $qb->insert(InquiryGroup::RELATION_TABLE)
            ->setValue('inquiry_id', $qb->createNamedParameter($inquiryId, IQueryBuilder::PARAM_INT))
            ->setValue('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT))
            ->executeStatement();
    }

    /**
     * Remove an inquiry from a group
     */
    public function removeInquiryFromGroup(int $inquiryId, int $groupId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete(InquiryGroup::RELATION_TABLE)
     ->where(
         $qb->expr()->andX(
             $qb->expr()->eq('inquiry_id', $qb->createNamedParameter($inquiryId, IQueryBuilder::PARAM_INT)),
             $qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT))
         )
     )
     ->executeStatement();
    }

    /**
     * Update the ordering of inquiries within a group.
     *
     * The relation table may or may not have an "order" column. If it does,
     * we persist it; otherwise we replace the relations (preserving the
     * logical order by re-inserting rows).
     *
     * @param int[] $inquiryIds ordered list of inquiry IDs
     */
    public function updateInquiryOrder(int $groupId, array $inquiryIds): void
    {
        $group = $this->find($groupId);
        if (!$group->getIsAllowed(InquiryGroup::PERMISSION_REORDER_INQUIRIES)) {
            throw new ForbiddenException('Not allowed to reorder inquiries in group ' . $groupId);
        }
        $inquiryIds = array_values(array_map('intval', $inquiryIds));

        // If an "order" column exists on the relation table, update it.
        if ($this->hasRelationOrderColumn()) {
            foreach ($inquiryIds as $index => $inquiryId) {
                $qb = $this->db->getQueryBuilder();
                $qb->update(InquiryGroup::RELATION_TABLE)
       ->set('order', $qb->createNamedParameter($index, IQueryBuilder::PARAM_INT))
       ->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
       ->andWhere($qb->expr()->eq('inquiry_id', $qb->createNamedParameter($inquiryId, IQueryBuilder::PARAM_INT)))
       ->executeStatement();
            }
            return;
        }

        // Fallback: rebuild the relations in the requested order.
        $this->db->beginTransaction();
        try {
            $qb = $this->db->getQueryBuilder();
            $qb->delete(InquiryGroup::RELATION_TABLE)
      ->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)))
      ->executeStatement();

            foreach ($inquiryIds as $inquiryId) {
                $this->addInquiryToGroup($inquiryId, $groupId);
            }
            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function hasRelationOrderColumn(): bool
    {
        static $hasOrder = null;
        if ($hasOrder !== null) {
            return $hasOrder;
        }
        try {
            $schema = $this->db->createSchema();
            $table = $schema->getTable($this->getTableName());
            $hasOrder = $table->hasColumn('order');
        } catch (\Throwable $e) {
            $hasOrder = false;
        }
        return $hasOrder;
    }

    public function tidyInquiryGroups(): void
    {
        $subquery = $this->db->getQueryBuilder();
        $subquery->selectDistinct('group_id')->from(InquiryGroup::RELATION_TABLE);

        $qb = $this->db->getQueryBuilder();
        $qb->delete(InquiryGroup::TABLE)
     ->where(
         $qb->expr()->notIn(
             'id',
             $qb->createFunction($subquery->getSQL()),
             IQueryBuilder::PARAM_INT_ARRAY
         )
     )
     ->executeStatement();
    }

    /**
     * @return int[]
     */
    public function getInquiryIdsForGroup(int $groupId): array
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select('inquiry_id')
     ->from(InquiryGroup::RELATION_TABLE)
     ->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)));

        $result = $qb->executeQuery();
        $inquiryIds = [];
        while ($row = $result->fetch()) {
            $inquiryIds[] = (int) $row['inquiry_id'];
        }
        $result->closeCursor();

        return $inquiryIds;
    }

    public function countInquiriesInGroup(int $groupId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->count('*', 'count'))
     ->from(InquiryGroup::RELATION_TABLE)
     ->where($qb->expr()->eq('group_id', $qb->createNamedParameter($groupId, IQueryBuilder::PARAM_INT)));

        $result = $qb->executeQuery();
        $count = (int) $result->fetchOne();
        $result->closeCursor();

        return $count;
    }

    /**
     * @return InquiryGroup[]
     */
    public function findByParentId(int $parentId): array
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.parent_id', $qb->createNamedParameter($parentId, IQueryBuilder::PARAM_INT)))
     ->orderBy('created', 'ASC')
     ->addOrderBy('title', 'ASC');

        $inquiryGroups = $this->findEntities($qb);
        $this->hydrate($inquiryGroups);

        return $inquiryGroups;
    }

    /**
     * @return InquiryGroup[]
     */
    public function findByType(string $type): array
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.type', $qb->createNamedParameter($type, IQueryBuilder::PARAM_STR)))
     ->orderBy('created', 'ASC')
     ->addOrderBy('title', 'ASC');

        $inquiryGroups = $this->findEntities($qb);
        $this->hydrate($inquiryGroups);

        return $inquiryGroups;
    }

    /**
     * @return InquiryGroup[]
     */
    public function findByStatus(string $status): array
    {
        $qb = $this->buildQuery();
        $qb->where($qb->expr()->eq(self::TABLE . '.group_status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR)))
     ->orderBy('created', 'ASC')
     ->addOrderBy('title', 'ASC');

        $inquiryGroups = $this->findEntities($qb);
        $this->hydrate($inquiryGroups);

        return $inquiryGroups;
    }

    /**
     * Persist dynamic fields for an inquiry group.
     *
     * @param array      $fieldsDefinition definitions with 'key', 'type', 'default', ...
     * @param array|null $miscValues       optional key => value overrides (used e.g. by clone/saveMiscFields)
     */
    public function saveDynamicFields(
        InquiryGroup $inquiryGroup,
        array $fieldsDefinition,
        ?array $miscValues = null,
    ): void {
        $inquiryGroupId = $inquiryGroup->getId();
        if (empty($fieldsDefinition)) {
            return;
        }

        $deleteQb = $this->db->getQueryBuilder();
        $deleteQb->delete(InquiryGroupMisc::TABLE)
       ->where($deleteQb->expr()->eq('inquiry_group_id', $deleteQb->createNamedParameter($inquiryGroupId, IQueryBuilder::PARAM_INT)))
       ->executeStatement();

        foreach ($fieldsDefinition as $fieldDef) {
            if (!isset($fieldDef['key'])) {
                continue;
            }

            $key = (string) $fieldDef['key'];

            if (is_array($miscValues) && array_key_exists($key, $miscValues)) {
                $raw = $miscValues[$key];
            } elseif (array_key_exists('default', $fieldDef)) {
                $raw = $fieldDef['default'];
            } else {
                $raw = null;
            }

            $value = $this->castValueByType($raw, $fieldDef);

            $insertQb = $this->db->getQueryBuilder();
            $insertQb->insert(InquiryGroupMisc::TABLE)
        ->values([
            'inquiry_group_id' => $insertQb->createNamedParameter($inquiryGroupId, IQueryBuilder::PARAM_INT),
            'key' => $insertQb->createNamedParameter($key, IQueryBuilder::PARAM_STR),
            'value' => $insertQb->createNamedParameter((string) $value, IQueryBuilder::PARAM_STR),
        ])
        ->executeStatement();

            $inquiryGroup->setMiscField($key, $value);
        }
    }

    /**
     * Update only the specified dynamic fields.
     */
    public function updateDynamicFields(InquiryGroup $inquiryGroup, array $fieldsToUpdate, array $fieldsDefinition): void
    {
        $inquiryGroupId = $inquiryGroup->getId();
        if (empty($fieldsToUpdate)) {
            return;
        }

        foreach ($fieldsToUpdate as $key => $value) {
            $key = (string) $key;

            $fieldDef = array_values(array_filter($fieldsDefinition, fn ($f) => ($f['key'] ?? null) === $key));
            $fieldDef = $fieldDef[0] ?? ['type' => 'string', 'default' => null];

            $value = $this->castValueByType($value ?? ($fieldDef['default'] ?? null), $fieldDef);

            $selectQb = $this->db->getQueryBuilder();
            $existing = $selectQb->select('id')
            ->from(InquiryGroupMisc::TABLE)
            ->where($selectQb->expr()->eq('inquiry_group_id', $selectQb->createNamedParameter($inquiryGroupId, IQueryBuilder::PARAM_INT)))
            ->andWhere($selectQb->expr()->eq('key', $selectQb->createNamedParameter($key, IQueryBuilder::PARAM_STR)))
            ->executeQuery()
            ->fetchOne();

            if ($existing !== false && $existing !== null) {
                $updateQb = $this->db->getQueryBuilder();
                $updateQb->update(InquiryGroupMisc::TABLE)
        ->set('value', $updateQb->createNamedParameter((string) $value, IQueryBuilder::PARAM_STR))
        ->where($updateQb->expr()->eq('id', $updateQb->createNamedParameter((int) $existing, IQueryBuilder::PARAM_INT)))
        ->executeStatement();
            } else {
                $insertQb = $this->db->getQueryBuilder();
                $insertQb->insert(InquiryGroupMisc::TABLE)
        ->values([
                'inquiry_group_id' => $insertQb->createNamedParameter($inquiryGroupId, IQueryBuilder::PARAM_INT),
                'key' => $insertQb->createNamedParameter($key, IQueryBuilder::PARAM_STR),
                'value' => $insertQb->createNamedParameter((string) $value, IQueryBuilder::PARAM_STR),
        ])
        ->executeStatement();
            }

            $inquiryGroup->setMiscField($key, $value);
        }
    }

    private function castValueByType(mixed $value, array $fieldDef): mixed
    {
        $type = $fieldDef['type'] ?? 'string';

        if ($value === null) {
            return null;
        }

        switch ($type) {
            case 'integer':
            case 'int':
            case 'number':
                return (int) $value;

            case 'boolean':
            case 'bool':
            case 'checkbox':
                return (bool) $value;

            case 'float':
            case 'double':
                return (float) $value;

            case 'datetime':
                return is_numeric($value) ? (int) $value : $value;

            case 'json':
            case 'array':
            case 'multiselect':
            case 'users':
                if (is_array($value) || is_object($value)) {
                    return json_encode($value);
                }
                return $value;

            case 'enum':
                $allowed = $fieldDef['allowed_values'] ?? [];
                if (in_array($value, $allowed, true)) {
                    return $value;
                }
                return $fieldDef['default'] ?? null;

            case 'string':
            case 'text':
            default:
                return (string) $value;
        }
    }

    private function loadDynamicFields(InquiryGroup $inquiryGroup): void
    {
        $inquiryGroupId = $inquiryGroup->getId();

        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
     ->from(InquiryGroupMisc::TABLE)
     ->where($qb->expr()->eq('inquiry_group_id', $qb->createNamedParameter($inquiryGroupId, IQueryBuilder::PARAM_INT)));

        $stmt = $qb->executeQuery();
        $storedData = $stmt->fetchAll();
        $stmt->closeCursor();

        foreach ($storedData as $data) {
            if (is_array($data) && isset($data['key'], $data['value'])) {
                $inquiryGroup->setMiscField((string) $data['key'], $data['value']);
            }
        }
    }

    public function loadDynamicFieldsForMultiple(array $inquiryGroups): void
    {
        if (empty($inquiryGroups)) {
            return;
        }

        $ids = array_map(fn ($group) => $group->getId(), $inquiryGroups);

        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
     ->from(InquiryGroupMisc::TABLE)
     ->where($qb->expr()->in('inquiry_group_id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

        $stmt = $qb->executeQuery();
        $allData = $stmt->fetchAll();
        $stmt->closeCursor();

        $groupedData = [];
        foreach ($allData as $data) {
            $groupId = (int) $data['inquiry_group_id'];
            $groupedData[$groupId][] = $data;
        }

        foreach ($inquiryGroups as $inquiryGroup) {
            $groupId = $inquiryGroup->getId();
            if (isset($groupedData[$groupId])) {
                foreach ($groupedData[$groupId] as $data) {
                    if (isset($data['key'], $data['value'])) {
                        $inquiryGroup->setMiscField((string) $data['key'], $data['value']);
                    }
                }
            }
        }
    }

    protected function buildQuery(): IQueryBuilder
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select(self::TABLE . '.*')
           ->from($this->getTableName(), self::TABLE);

        $currentUserId = $this->userSession->getCurrentUserId();
        $userGroups = $this->getUserGroupIds($currentUserId);

        $this->applyVisibilityFilter($qb, $currentUserId);
        $this->joinIsShared($qb, self::TABLE, $currentUserId, $userGroups);
        return $qb;
    }

    public function loadInquiryIds(InquiryGroup $inquiryGroup): void
    {
        $inquiryGroup->setInquiryIds($this->getInquiryIdsForGroup($inquiryGroup->getId()));
    }

    private function hydrate(array $inquiryGroups): void
    {
        if (empty($inquiryGroups)) {
            return;
        }
        $this->loadDynamicFieldsForMultiple($inquiryGroups);
        $this->loadVisibilityGroupsForMultiple($inquiryGroups);
        $this->loadVisibilityUsersForMultiple($inquiryGroups);
        $this->loadInquiryIdsForMultiple($inquiryGroups);
        $this->loadParticipationLevels($inquiryGroups);
    }

    private function hydrateOne(InquiryGroup $inquiryGroup, bool $withMiscFields = true): void
    {
        if ($withMiscFields) {
            $this->loadDynamicFields($inquiryGroup);
        }
        $inquiryGroup->setVisibilityGroups($this->getVisibilityGroupsForGroup($inquiryGroup->getId()));
        $inquiryGroup->setVisibilityUsers($this->getVisibilityUsersForGroup($inquiryGroup->getId()));
        $this->loadInquiryIds($inquiryGroup);
        $this->loadParticipationLevels([$inquiryGroup]);
    }

    public function loadInquiryIdsForMultiple(array $inquiryGroups): void
    {
        if (empty($inquiryGroups)) {
            return;
        }

        $ids = array_map(fn ($group) => $group->getId(), $inquiryGroups);

        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
     ->from(InquiryGroup::RELATION_TABLE)
     ->where($qb->expr()->in('group_id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

        $stmt = $qb->executeQuery();
        $allData = $stmt->fetchAll();
        $stmt->closeCursor();

        $groupedData = [];
        foreach ($allData as $data) {
            $groupId = (int) $data['group_id'];
            $groupedData[$groupId][] = (int) $data['inquiry_id'];
        }

        foreach ($inquiryGroups as $inquiryGroup) {
            $groupId = $inquiryGroup->getId();
            $inquiryGroup->setInquiryIds($groupedData[$groupId] ?? []);
        }
    }
}
