<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Db;

use OCA\Agora\UserSession;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\Search\ISearchQuery;
use Psr\Log\LoggerInterface;

/**
 * @template-extends QBMapper<Option>
 */
class OptionMapper extends QBMapper
{
    public const TABLE = Option::TABLE;
    public const CONCAT_SEPARATOR = ',';
    public const SUPPORT_RESULT_TABLE = SupportResult::TABLE;
    public const INQUIRY_TABLE = Inquiry::TABLE;

    /** @var array<int, Inquiry> */
    private array $inquiryCache = [];

    public function __construct(
        IDBConnection $db,
        private UserSession $userSession,
        private IGroupManager $groupManager,
        private InquiryMapper $inquiryMapper,
        private GroupRelationMapper $groupRelationMapper,
        private UserRelationMapper $userRelationMapper,
        protected LoggerInterface $logger,
    ) {
        parent::__construct($db, Option::TABLE, Option::class);
    }

    // ====================================================================
    // MAIN QUERY METHODS
    // ====================================================================
    protected function hydrateOptions(array $options): void
    {

        if (empty($options)) {
            return;
        }

        foreach ($options as $option) {
            $this->loadDynamicFields($option);
        }

        // Batch-load parent inquiries (avoids N+1 — main-only improvement)
        $missing = [];
        foreach ($options as $option) {
            $tid = (int)$option->getTargetId();
            if ($tid > 0 && !isset($this->inquiryCache[$tid])) {
                $missing[$tid] = true;
            }
        }

        if (!empty($missing)) {
            $ids = array_keys($missing);
            try {
                $loaded = $this->inquiryMapper->findByIds($ids, withRoles: true);
                foreach ($loaded as $id => $inquiry) {
                    $this->inquiryCache[(int)$id] = $inquiry;
                }

            } catch (\Throwable $e) {
                $this->logger->warning('OptionMapper::hydrateOptions failed', [
                    'ids' => $ids,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        foreach ($options as $option) {
            $tid = (int)$option->getTargetId();
            if ($tid > 0 && isset($this->inquiryCache[$tid])) {
                $option->setParentInquiry($this->inquiryCache[$tid]);
            }
        }
    }

    public function get(int $id, bool $getDeleted = false, bool $withRoles = false): Option
    {
        $qb = $this->buildQuery($withRoles);
        $qb->andWhere($qb->expr()->eq(self::TABLE . '.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

        if (!$getDeleted) {
            $qb->andWhere($qb->expr()->eq(self::TABLE . '.deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));
        }

        $option = $this->findEntity($qb);
        $this->hydrateOption($option);

        return $option;
    }

    public function find(int $id): Option
    {
        return $this->get($id, false, true);
    }

    public function findByTargetId(int $targetId): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere($qb->expr()->eq(self::TABLE . '.target_id', $qb->createNamedParameter($targetId, IQueryBuilder::PARAM_INT)))
           ->orderBy(self::TABLE . '.sort_order', 'ASC')
           ->addOrderBy(self::TABLE . '.created', 'ASC');

        $options = $this->findEntities($qb);
        $this->hydrateOptions($options);

        return $options;
    }

    public function findByParentId(int $parentId): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere($qb->expr()->eq(self::TABLE . '.parent_id', $qb->createNamedParameter($parentId, IQueryBuilder::PARAM_INT)))
           ->orderBy(self::TABLE . '.sort_order', 'ASC')
           ->addOrderBy(self::TABLE . '.created', 'ASC');

        $options = $this->findEntities($qb);
        $this->hydrateOptions($options);

        return $options;
    }

    public function findWithChildren(int $targetId): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere($qb->expr()->eq(self::TABLE . '.target_id', $qb->createNamedParameter($targetId, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->eq(self::TABLE . '.parent_id', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)))
           ->orderBy(self::TABLE . '.sort_order', 'ASC')
           ->addOrderBy(self::TABLE . '.created', 'ASC');

        $parentOptions = $this->findEntities($qb);
        $this->hydrateOptions($parentOptions);

        foreach ($parentOptions as $parentOption) {
            $childOptions = $this->findByParentId($parentOption->getId());
            $parentOption->setChildren($childOptions);
        }

        return $parentOptions;
    }

    // ====================================================================
    // QUERY BUILDING
    // ====================================================================

    protected function buildQuery(bool $withRoles = false): IQueryBuilder
    {
        $qb = $this->db->getQueryBuilder();
        $currentUserId = $this->userSession->getCurrentUserId();

        $qb->select(self::TABLE . '.*')
           ->from($this->getTableName(), self::TABLE)
           ->where($qb->expr()->eq(self::TABLE . '.deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));

        // Join inquiry context (also joins inquiry_current_user_support)
        $this->joinInquiryContext($qb, self::TABLE);

        // Filter by the *parent inquiry's* visibility
        // ─── CHANGED: was applyVisibilityFilter (option-level) ───
        $this->applyInquiryVisibilityFilter($qb, $currentUserId);

        if ($withRoles) {
            $this->joinHasSupported($qb, self::TABLE, $currentUserId);
            $this->addSupportValueSubquery($qb, self::TABLE, $currentUserId);
            $this->addParticipantsCountSubquery($qb, self::TABLE);
            $this->addCommentsCountSubquery($qb, self::TABLE);
            $this->addSupportsCountSubquery($qb, self::TABLE);
            $this->addMiscsSubquery($qb, self::TABLE);
            $this->addSupportResultSubquery($qb, self::TABLE);

            // Group by option columns for PostgreSQL
            $qb->groupBy(self::TABLE . '.id');
            $qb->addGroupBy(self::TABLE . '.target_id');
            $qb->addGroupBy(self::TABLE . '.parent_id');
            $qb->addGroupBy(self::TABLE . '.type');
            $qb->addGroupBy(self::TABLE . '.title');
            $qb->addGroupBy(self::TABLE . '.text');
            $qb->addGroupBy(self::TABLE . '.owner');
            $qb->addGroupBy(self::TABLE . '.created');
            $qb->addGroupBy(self::TABLE . '.updated');
            $qb->addGroupBy(self::TABLE . '.show_results');
            $qb->addGroupBy(self::TABLE . '.deleted');
            $qb->addGroupBy(self::TABLE . '.archived');
            $qb->addGroupBy(self::TABLE . '.option_status');
            $qb->addGroupBy(self::TABLE . '.allow_comment');
            $qb->addGroupBy(self::TABLE . '.support_feature');
            $qb->addGroupBy(self::TABLE . '.family');
            $qb->addGroupBy(self::TABLE . '.sort_order');
            // ─── REMOVED: addGroupBy('visibility') ───

            // Group by inquiry columns added in joinInquiryContext
            $qb->addGroupBy('inquiry.id');
            $qb->addGroupBy('inquiry.visibility');
            $qb->addGroupBy('inquiry.owner');
        }

        return $qb;
    }

    // ====================================================================
    // VISIBILITY FILTER (delegated to parent inquiry)
    // ====================================================================

    /**
     * Filter options by the visibility of their parent inquiry.
     * Mirrors InquiryMapper::applyVisibilityFilter(), but applied on
     * the joined `inquiry` alias.
     */
    protected function applyInquiryVisibilityFilter(
        IQueryBuilder &$qb,
        ?string $currentUserId
    ): void {
        // If the parent inquiry is missing (orphaned option), hide it.
        $qb->andWhere($qb->expr()->isNotNull('inquiry.id'));

        if ($currentUserId === null) {
            $qb->andWhere(
                $qb->expr()->eq(
                    'inquiry.visibility',
                    $qb->createNamedParameter(Inquiry::VISIBILITY_EVERYONE)
                )
            );
            return;
        }

        $userGroupIds = $this->getUserGroupIds($currentUserId);

        $orConditions = [];

        // 1. Owner of the inquiry can always see its options
        $orConditions[] = $qb->expr()->eq(
            'inquiry.owner',
            $qb->createNamedParameter($currentUserId)
        );

        // 2. Everyone
        $orConditions[] = $qb->expr()->eq(
            'inquiry.visibility',
            $qb->createNamedParameter(Inquiry::VISIBILITY_EVERYONE)
        );

        // 3. Private (owner already covered)
        $orConditions[] = $qb->expr()->andX(
            $qb->expr()->eq('inquiry.visibility', $qb->createNamedParameter(Inquiry::VISIBILITY_PRIVATE)),
            $qb->expr()->eq('inquiry.owner', $qb->createNamedParameter($currentUserId))
        );

        // 4. Groups
        if (!empty($userGroupIds)) {
            $visibleInquiryIds = $this->groupRelationMapper->getTargetIdsForGroups(
                GroupRelation::TARGET_INQUIRY,
                GroupRelation::RELATION_VISIBILITY,
                $userGroupIds
            );

            if (!empty($visibleInquiryIds)) {
                $orConditions[] = $qb->expr()->andX(
                    $qb->expr()->eq('inquiry.visibility', $qb->createNamedParameter(Inquiry::VISIBILITY_GROUPS)),
                    $qb->expr()->in(
                        'inquiry.id',
                        $qb->createNamedParameter($visibleInquiryIds, IQueryBuilder::PARAM_INT_ARRAY)
                    )
                );
            }
        }

        // 5. Users
        $userVisibleInquiryIds = $this->userRelationMapper->getTargetIdsForUsers(
            UserRelation::TARGET_INQUIRY,
            UserRelation::RELATION_VISIBILITY,
            [$currentUserId]
        );

        if (!empty($userVisibleInquiryIds)) {
            $orConditions[] = $qb->expr()->andX(
                $qb->expr()->eq('inquiry.visibility', $qb->createNamedParameter(Inquiry::VISIBILITY_USERS)),
                $qb->expr()->in(
                    'inquiry.id',
                    $qb->createNamedParameter($userVisibleInquiryIds, IQueryBuilder::PARAM_INT_ARRAY)
                )
            );
        }

        // 6. Participants of the inquiry
        $orConditions[] = $qb->expr()->andX(
            $qb->expr()->eq('inquiry.visibility', $qb->createNamedParameter(Inquiry::VISIBILITY_PARTICIPANTS)),
            $qb->expr()->isNotNull('inquiry_current_user_support.user_id')
        );

        $qb->andWhere($qb->expr()->orX(...$orConditions));
    }

    private function getUserGroupIds(string $userId): array
    {
        try {
            $user = $this->userSession->getCurrentUser();
            $groups = $user->getGroups();
            if ($groups) {
                return array_values($user->getGroups());
            }

            if ($user instanceof \OCP\IUser) {
                return $this->groupManager->getUserGroupIds($user);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Could not get user groups: ' . $e->getMessage(), [
                'app' => 'agora',
                'userId' => $userId,
            ]);
        }
        return [];
    }

    // ====================================================================
    // INQUIRY CONTEXT JOIN
    // ====================================================================

    protected function joinInquiryContext(
        IQueryBuilder &$qb,
        string $fromAlias,
        string $joinAlias = 'inquiry'
    ): void {
        $currentUserId = $this->userSession->getCurrentUserId();

        $qb->addSelect([
            $joinAlias . '.id AS target_id',
            $joinAlias . '.visibility AS inquiry_visibility',
        ]);

        $qb->leftJoin(
            $fromAlias,
            self::INQUIRY_TABLE,
            $joinAlias,
            $qb->expr()->andX(
                $qb->expr()->eq($joinAlias . '.id', $fromAlias . '.target_id'),
                $qb->expr()->eq($joinAlias . '.deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT))
            )
        );

        $qb->leftJoin(
            $joinAlias,
            Support::TABLE,
            'inquiry_current_user_support',
            $qb->expr()->andX(
                $qb->expr()->eq('inquiry_current_user_support.inquiry_id', $joinAlias . '.id'),
                $qb->expr()->eq('inquiry_current_user_support.user_id', $qb->createNamedParameter($currentUserId, IQueryBuilder::PARAM_STR)),
                $qb->expr()->isNull('inquiry_current_user_support.support_engine_id')
            )
        );
    }

    public function renameUserId(string $oldUserId, string $newUserId, int $inquiryId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update(Option::TABLE)
            ->set('user_id', $qb->createNamedParameter($newUserId))
            ->where($qb->expr()->eq('inquiry_id', $qb->createNamedParameter($inquiryId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($oldUserId)));
        $qb->executeStatement();
    }

    /**
     * Get all options of a given type key.
     *
     * @param  string $optionType The inquiry type key (e.g. 'debate', 'poll')
     * @return Option[]
     */
    public function findByType(string $optionType): array
    {
        $qb = $this->buildQuery();
        $qb->andWhere(
            $qb->expr()->eq(
                self::TABLE . '.type',
                $qb->createNamedParameter($optionType, IQueryBuilder::PARAM_STR)
            )
        );
        $qb->orderBy(self::TABLE . '.created', 'DESC');

        return $this->findEntities($qb);
    }

    // ====================================================================
    // HYDRATION
    // ====================================================================

    protected function hydrateOption(Option $option): void
    {
        $this->loadDynamicFields($option);
        $this->loadParentInquiry($option);
    }

    protected function loadParentInquiry(Option $option): void
    {
        if ($option->getTargetId() > 0) {
            try {
                $inquiry = $this->inquiryMapper->find($option->getTargetId());
                $option->setParentInquiry($inquiry);
            } catch (\Exception $e) {
                $this->logger->warning('Could not load parent inquiry for option: ' . $e->getMessage(), [
                    'app' => 'agora',
                    'optionId' => $option->getId(),
                    'targetId' => $option->getTargetId()
                ]);
            }
        }
    }

    // ====================================================================
    // SUBQUERIES
    // ====================================================================

    protected function joinHasSupported(
        IQueryBuilder &$qb,
        string $fromAlias,
        ?string $currentUserId,
        string $joinAlias = 'current_user_support'
    ): void {
        if ($currentUserId === null) {
            $qb->addSelect('0 AS has_supported');
            return;
        }

        $userIdParam = $qb->createNamedParameter($currentUserId, IQueryBuilder::PARAM_STR);

        $qb->addSelect(
            $qb->createFunction(
                'COALESCE(' .
                '(SELECT 1 FROM ' . $this->getFullTableName(Support::TABLE) . ' s ' .
                'WHERE s.option_id = ' . $fromAlias . '.id ' .
                'AND s.user_id = ' . $userIdParam . ' ' .
                'AND s.support_engine_id IS NULL ' .
                'LIMIT 1), 0) AS has_supported'
            )
        );
    }

    protected function addSupportValueSubquery(
        IQueryBuilder &$qb,
        string $tableAlias,
        ?string $currentUserId
    ): void {
        if ($currentUserId === null) {
            $qb->addSelect('NULL AS support_value');
            return;
        }

        $userIdParam = $qb->createNamedParameter($currentUserId, IQueryBuilder::PARAM_STR);

        $qb->addSelect(
            $qb->createFunction(
                '(SELECT s.value FROM ' . $this->getFullTableName(Support::TABLE) . ' s ' .
                'WHERE s.option_id = ' . $tableAlias . '.id ' .
                'AND s.user_id = ' . $userIdParam . ' ' .
                'AND s.support_engine_id IS NULL ' .
                'LIMIT 1) AS support_value'
            )
        );
    }

    protected function addSupportsCountSubquery(
        IQueryBuilder &$qb,
        string $tableAlias,
        string $alias = 'count_supports'
    ): void {
        $qb->addSelect(
            $qb->createFunction(
                'COALESCE(' .
                '(SELECT COUNT(s.id) FROM ' . $this->getFullTableName(Support::TABLE) . ' s ' .
                'WHERE s.option_id = ' . $tableAlias . '.id ' .
                'AND s.support_engine_id IS NULL), 0) AS ' . $alias
            )
        );
    }

    protected function addCommentsCountSubquery(
        IQueryBuilder &$qb,
        string $tableAlias,
        string $alias = 'count_comments'
    ): void {
        $qb->addSelect(
            $qb->createFunction(
                'COALESCE(' .
                '(SELECT COUNT(c.id) FROM ' . $this->getFullTableName(Comment::TABLE) . ' c ' .
                'WHERE c.option_id = ' . $tableAlias . '.id ' .
                'AND c.deleted = 0), 0) AS ' . $alias
            )
        );
    }

    protected function addParticipantsCountSubquery(
        IQueryBuilder &$qb,
        string $tableAlias,
        string $alias = 'count_participants'
    ): void {
        $qb->addSelect(
            $qb->createFunction(
                'COALESCE(' .
                '(SELECT COUNT(DISTINCT s.user_id) FROM ' . $this->getFullTableName(Support::TABLE) . ' s ' .
                'WHERE s.option_id = ' . $tableAlias . '.id ' .
                'AND s.support_engine_id IS NULL), 0) AS ' . $alias
            )
        );
    }

    protected function addSupportResultSubquery(
        IQueryBuilder &$qb,
        string $tableAlias
    ): void {
        $dbProvider = $this->db->getDatabaseProvider();
        $table = '*PREFIX*' . self::SUPPORT_RESULT_TABLE;

        if ($dbProvider === IDBConnection::PLATFORM_POSTGRES) {
            $qb->addSelect($qb->createFunction(
                "COALESCE(
                    (SELECT json_agg(json_build_object(
                        'id', sr.id,
                        'support_engine_id', sr.support_engine_id,
                        'target_type', sr.target_type,
                        'target_id', sr.target_id,
                        'result', sr.result,
                        'updated', sr.updated
                    ))
                    FROM $table sr
                    WHERE sr.target_type = 'option' AND sr.target_id = {$tableAlias}.id),
                    '[]'::json
                )::text AS support_result"
            ));
        } else {
            $qb->addSelect($qb->createFunction(
                "COALESCE(
                    (SELECT CONCAT('[', GROUP_CONCAT(
                        JSON_OBJECT(
                            'id', sr.id,
                            'support_engine_id', sr.support_engine_id,
                            'target_type', sr.target_type,
                            'target_id', sr.target_id,
                            'result', sr.result,
                            'updated', sr.updated
                        ) SEPARATOR ','
                    ), ']')
                    FROM $table sr
                    WHERE sr.target_type = 'option' AND sr.target_id = {$tableAlias}.id),
                    '[]'
                ) AS support_result"
            ));
        }
    }

    protected function addMiscsSubquery(
        IQueryBuilder &$qb,
        string $tableAlias,
        string $alias = 'misc_settings_concat'
    ): void {
        $platform = $this->db->getDatabasePlatform()->getName();

        if ($platform === 'postgresql') {
            $qb->addSelect(
                $qb->createFunction(
                    '(SELECT COALESCE(' .
                    'string_agg(CONCAT(m.key, \':\', m.value), \',\'), ' .
                    '\'\') FROM ' . $this->getFullTableName(OptionMisc::TABLE) . ' m ' .
                    'WHERE m.option_id = ' . $tableAlias . '.id' .
                    ') AS ' . $alias
                )
            );
        } else {
            $qb->addSelect(
                $qb->createFunction(
                    '(SELECT GROUP_CONCAT(CONCAT(m.key, \':\', m.value) SEPARATOR \',\') ' .
                    'FROM ' . $this->getFullTableName(OptionMisc::TABLE) . ' m ' .
                    'WHERE m.option_id = ' . $tableAlias . '.id) AS ' . $alias
                )
            );
        }
    }

    // ====================================================================
    // HELPERS
    // ====================================================================

    private function getFullTableName(string $tableName): string
    {
        return $this->db->getQueryBuilder()->getTableName($tableName);
    }

    private function loadDynamicFields(Option $option): void
    {
        $optionId = $option->getId();

        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
           ->from(OptionMisc::TABLE)
           ->where($qb->expr()->eq('option_id', $qb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)));

        $result = $qb->executeQuery();
        while ($row = $result->fetch()) {
            if (isset($row['key'], $row['value'])) {
                $option->setMiscField($row['key'], $row['value']);
            }
        }
        $result->closeCursor();
    }

    private function castValueByType($value, array $fieldDef)
    {
        $type = $fieldDef['type'] ?? 'string';

        if ($value === null) {
            return null;
        }

        switch ($type) {
            case 'integer':
            case 'int':
                return (int)$value;
            case 'boolean':
            case 'bool':
                return (bool)$value;
            case 'float':
            case 'double':
                return (float)$value;
            case 'datetime':
                return is_numeric($value) ? (int)$value : $value;
            case 'json':
            case 'object':
            case 'array':
                if (is_string($value)) {
                    return $value;
                }
                if (is_array($value) || is_object($value)) {
                    return json_encode($value, JSON_UNESCAPED_UNICODE);
                }
                return (string)$value;
            case 'enum':
                $allowed = $fieldDef['allowed_values'] ?? [];
                if (in_array($value, $allowed, true)) {
                    return $value;
                }
                return $fieldDef['default'] ?? null;
            case 'string':
            default:
                return (string)$value;
        }
    }

    public function saveDynamicFields(Option $option, array $fieldsDefinition): void
    {
        $optionId = $option->getId();
        if (empty($fieldsDefinition)) {
            return;
        }

        $deleteQb = $this->db->getQueryBuilder();
        $deleteQb->delete(OptionMisc::TABLE)
                 ->where($deleteQb->expr()->eq('option_id', $deleteQb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)))
                 ->executeStatement();

        foreach ($fieldsDefinition as $fieldDef) {
            $key = $fieldDef['key'];
            $value = $this->castValueByType($fieldDef['default'] ?? null, $fieldDef);

            $insertQb = $this->db->getQueryBuilder();
            $insertQb->insert(OptionMisc::TABLE)
                     ->values([
                         'option_id' => $insertQb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT),
                         'key' => $insertQb->createNamedParameter($key, IQueryBuilder::PARAM_STR),
                         'value' => $insertQb->createNamedParameter((string)$value, IQueryBuilder::PARAM_STR),
                     ])
                     ->executeStatement();

            $option->setMiscField($key, $value);
        }
    }

    public function updateDynamicFields(Option $option, array $fieldsToUpdate, array $fieldsDefinition): void
    {
        $optionId = $option->getId();
        if (empty($fieldsToUpdate)) {
            return;
        }

        foreach ($fieldsToUpdate as $key => $value) {
            $key = (string)$key;

            $fieldDef = array_filter($fieldsDefinition, fn ($f) => $f['key'] === $key);
            $fieldDef = array_shift($fieldDef) ?: ['type' => 'string', 'default' => null];

            $value = $this->castValueByType($value ?? $fieldDef['default'], $fieldDef);

            $checkQb = $this->db->getQueryBuilder();
            $existing = $checkQb->select('id')
                                ->from(OptionMisc::TABLE)
                                ->where($checkQb->expr()->eq('option_id', $checkQb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)))
                                ->andWhere($checkQb->expr()->eq('key', $checkQb->createNamedParameter($key, IQueryBuilder::PARAM_STR)))
                                ->executeQuery()
                                ->fetchOne();

            if ($existing) {
                $updateQb = $this->db->getQueryBuilder();
                $updateQb->update(OptionMisc::TABLE)
                         ->set('value', $updateQb->createNamedParameter((string)$value, IQueryBuilder::PARAM_STR))
                         ->where($updateQb->expr()->eq('id', $updateQb->createNamedParameter($existing, IQueryBuilder::PARAM_INT)))
                         ->executeStatement();
            } else {
                $insertQb = $this->db->getQueryBuilder();
                $insertQb->insert(OptionMisc::TABLE)
                         ->values([
                             'option_id' => $insertQb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT),
                             'key' => $insertQb->createNamedParameter($key, IQueryBuilder::PARAM_STR),
                             'value' => $insertQb->createNamedParameter((string)$value, IQueryBuilder::PARAM_STR),
                         ])
                         ->executeStatement();
            }

            $option->setMiscField($key, $value);
        }
    }

    public function getMaxSortOrder(int $targetId): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->select($qb->func()->max('sort_order'))
           ->from($this->getTableName())
           ->where($qb->expr()->eq('target_id', $qb->createNamedParameter($targetId, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->eq('deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));

        $result = $qb->executeQuery()->fetch();
        return (int)($result['max_sort'] ?? 0);
    }

    // ====================================================================
    // OTHER QUERY METHODS
    // ====================================================================

    public function findForMe(string $userId): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere(
            $qb->expr()->eq(self::TABLE . '.owner', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR))
        );

        $options = $this->findEntities($qb);
        $this->hydrateOptions($options);

        return $options;
    }

    public function listByOwner(string $userId): array
    {
        return $this->findForMe($userId);
    }

    public function findForAdmin(string $userId): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere($qb->expr()->neq(self::TABLE . '.owner', $qb->createNamedParameter($userId, IQueryBuilder::PARAM_STR)));

        $options = $this->findEntities($qb);
        $this->hydrateOptions($options);

        return $options;
    }

    public function search(ISearchQuery $query): array
    {
        $qb = $this->buildQuery(true);
        $qb->andWhere(
            $qb->expr()->orX(
                ...array_map(
                    function (string $token) use ($qb) {
                        return $qb->expr()->iLike(
                            self::TABLE . '.title',
                            $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($token) . '%', IQueryBuilder::PARAM_STR)
                        );
                    },
                    explode(' ', $query->getTerm())
                )
            )
        );

        $options = $this->findEntities($qb);
        $this->hydrateOptions($options);

        return $options;
    }

    // ====================================================================
    // CRUD OPERATIONS
    // ====================================================================

    public function archiveExpiredOptions(int $offset): int
    {
        $archiveDate = time();
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
           ->set('archived', $qb->createNamedParameter($archiveDate, IQueryBuilder::PARAM_INT))
           ->where($qb->expr()->lt('updated', $qb->createNamedParameter($offset, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->gt('updated', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->eq('archived', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));
        return $qb->executeStatement();
    }

    public function setOptionStatus(int $optionId, string $status): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
           ->set('option_status', $qb->createNamedParameter($status, IQueryBuilder::PARAM_STR))
           ->set('updated', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
           ->where($qb->expr()->eq('id', $qb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)));
        $qb->executeStatement();
    }

    public function deleteArchivedOptions(int $offset): int
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
           ->where($qb->expr()->lt('archived', $qb->createNamedParameter($offset, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->gt('archived', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));
        return $qb->executeStatement();
    }

    public function updateSortOrder(int $optionId, int $sortOrder): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
           ->set('sort_order', $qb->createNamedParameter($sortOrder, IQueryBuilder::PARAM_INT))
           ->set('updated', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
           ->where($qb->expr()->eq('id', $qb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)));
        $qb->executeStatement();
    }

    public function reorderOptions(array $optionIds): void
    {
        $qb = $this->db->getQueryBuilder();
        $timestamp = time();

        foreach ($optionIds as $index => $optionId) {
            $qb->update($this->getTableName())
               ->set('sort_order', $qb->createNamedParameter($index, IQueryBuilder::PARAM_INT))
               ->set('updated', $qb->createNamedParameter($timestamp, IQueryBuilder::PARAM_INT))
               ->where($qb->expr()->eq('id', $qb->createNamedParameter($optionId, IQueryBuilder::PARAM_INT)))
               ->executeStatement();
        }
    }

    public function deleteByUserId(string $userId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
           ->where('owner = :userId')
           ->setParameter('userId', $userId);
        $qb->executeStatement();
    }

    public function deleteByTargetId(int $targetId): void
    {
        $qb = $this->db->getQueryBuilder();
        $qb->update($this->getTableName())
           ->set('deleted', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
           ->set('updated', $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT))
           ->where($qb->expr()->eq('target_id', $qb->createNamedParameter($targetId, IQueryBuilder::PARAM_INT)))
           ->andWhere($qb->expr()->eq('deleted', $qb->expr()->literal(0, IQueryBuilder::PARAM_INT)));
        $qb->executeStatement();
    }
}
