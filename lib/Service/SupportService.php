<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Service;

use OCA\Agora\Db\Inquiry;
use OCA\Agora\Db\InquiryMapper;
use OCA\Agora\Db\InquiryTypeMapper;
use OCA\Agora\Db\OptionMapper;
use OCA\Agora\Db\Support;
use OCA\Agora\Db\SupportEngine;
use OCA\Agora\Db\SupportMapper;
use OCA\Agora\Exceptions\ForbiddenException;
use OCA\Agora\UserSession;
use OCP\AppFramework\Db\DoesNotExistException;

use Psr\Log\LoggerInterface;

class SupportService
{
    private array $supportsCache = [];

    public function __construct(
        private InquiryMapper $inquiryMapper,
        private InquiryTypeMapper $inquiryTypeMapper,
        private SupportMapper $supportMapper,
        private SupportResultService $supportResultService,
        private SupportEngineService $engineService,
        private TrendingService $trendingService,
        private LoggerInterface $logger,
        private UserSession $userSession,
        private OptionMapper $optionMapper,
    ) {
    }

    /**
     * Allow a vote, its change or its removal only for the current user,
     * on an option of the inquiry and on an active engine of the inquiry,
     * or with the right to support when no engine is used, and only
     * while the inquiry is neither expired nor archived
     *
     * @throws ForbiddenException
     */
    private function requestVote(
        Inquiry $inquiry,
        string $userId,
        int $optionId,
        ?int $engineId,
        bool $isDelete = false
    ): void {
        $isOwn = $inquiry->matchUser($userId);

        if (!$isOwn) {
            if (!$isDelete) {
                throw new ForbiddenException('Supports of other users cannot be changed');
            }
            // Moderator deleting someone else's ballot.
            $inquiry->request(Inquiry::PERMISSION_SUPPORT_DELETE);
        }

        if ($engineId !== null) {
            $inquiry->request(Inquiry::PERMISSION_INQUIRY_VIEW);
            $engine = $this->engineService->getEngine($engineId);
            if ($engine === null
                || $engine->getStatus() !== SupportEngine::STATUS_ACTIVE
                || ($engine->getInquiryId() !== $inquiry->getId()
                    && !$this->groupEngineCovers($engine, $inquiry, $optionId))
            ) {
                throw new ForbiddenException('Support engine is not open for this inquiry');
            }
            // Engine ballots are participation-gated (complex vote).
            if (!$isOwn || !$inquiry->canParticipate(ParticipationLevel::VOTE)) {
                // $isOwn already handled above (non-own only allowed for delete)
                throw new ForbiddenException('Not allowed to vote on this inquiry');
            }
        } elseif ($isOwn) {
            $inquiry->request(Inquiry::PERMISSION_SUPPORT_ADD);
        }

        if ($inquiry->getExpired() || $inquiry->getArchived() > 0) {
            throw new ForbiddenException('Inquiry is closed');
        }

        if ($optionId > 0) {
            try {
                $option = $this->optionMapper->get($optionId);
            } catch (DoesNotExistException $e) {
                throw new ForbiddenException('Option does not belong to this inquiry');
            }
            if ($option->getTargetId() !== $inquiry->getId()) {
                throw new ForbiddenException('Option does not belong to this inquiry');
            }
        }
    }
    /**
     * A group engine covers an inquiry of its group only through its
     * targets, which were checked against the inquiries its editor may
     * edit
     */
    private function groupEngineCovers(SupportEngine $engine, Inquiry $inquiry, int $optionId): bool
    {
        if (!in_array($engine->getInquiryGroupId(), $inquiry->getInquiryGroups(), true)) {
            return false;
        }
        $targetIds = array_map('intval', $engine->getTargetIds());
        if ($engine->getTargetType() === SupportEngine::TARGET_INQUIRY) {
            return in_array($inquiry->getId(), $targetIds, true);
        }
        return $optionId > 0 && in_array($optionId, $targetIds, true);
    }

    /**
     * Get supports for a target without causing dirty reads
     * Uses cache within the request to avoid multiple DB reads
     */
    private function getSupportsForTarget(int $inquiryId, int $optionId): array
    {
        $cacheKey = "{$inquiryId}_{$optionId}";

        if (!isset($this->supportsCache[$cacheKey])) {
            $this->supportsCache[$cacheKey] = $this->supportMapper->findByInquiryIdAndOption($inquiryId, $optionId);
        }

        return $this->supportsCache[$cacheKey];
    }

    public function addSupport(
        int $inquiryId,
        string $userId,
        mixed $value = 1,
        int $optionId = 0,
        int $weight = 1,
        ?int $engineId = null
    ): Support {
        $engineId = ($engineId === 0) ? null : $engineId;

        // Case 4: group-scoped aggregate ballot — inquiry_id = 0, option_id = 0.
        if ($inquiryId === 0 && $engineId !== null) {
            $engine = $this->engineService->getEngine($engineId);
            if ($engine === null
                || $engine->getStatus() !== SupportEngine::STATUS_ACTIVE
            ) {
                throw new ForbiddenException('Support engine is not open');
            }
            if ($engine->getInquiryGroupId() <= 0) {
                throw new ForbiddenException('Support engine is not group-scoped');
            }

            $normalizedValue = is_array($value) ? $value : (array) $value;
            $this->validateEngineModeSupportValue(
                $engine->getEngine(),
                $normalizedValue
            );

            $existing = $this->supportMapper->findSupport(0, $userId, 0, $engineId);

            if ($existing !== null) {
                $existing->setValue($normalizedValue);
                $existing->setWeight($weight);
                $existing->setUpdated(time());
                $existing->setSupportEngineId($engineId);
                $support = $this->supportMapper->updateSupport($existing, $engineId);
            } else {
                $support = $this->supportMapper->addSupport(
                    0,
                    $userId,
                    $normalizedValue,
                    0,
                    $weight,
                    $engineId
                );
            }

            // Recalculate from the engine's full ballot set, not one row.
            $this->supportResultService->calculateFromSupports(
                0,
                0,
                $this->supportMapper->findBySupportEngineId($engineId),
                $engineId
            );

            return $support;
        }

        // --- existing behaviour below (Cases 1/2/3a/3b) ---
        $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);

        $this->requestVote($inquiry, $userId, $optionId, $engineId, isDelete: false);

        if ($engineId !== null) {
            $engine = $this->engineService->getEngine($engineId);
            if ($engine === null || $engine->getStatus() !== SupportEngine::STATUS_ACTIVE) {
                throw new ForbiddenException('Support engine is not open for this inquiry');
            }
            if ($optionId !== 0) {
                // Engine ballots cover every target of the engine at once;
                // a single-target ballot row would split the aggregate.
                throw new \InvalidArgumentException(
                    'Engine ballots must be cast at optionId = 0 with a multi-target payload'
                );
            }
        }

        $normalizedValue = $this->normalizeToJsonFormat($inquiry, $value, $engineId);
        $this->validateSupportValue($inquiry, $normalizedValue, $engineId);

        $existing = $this->supportMapper->findSupport($inquiryId, $userId, $optionId, $engineId);

        $support = null;
        $isNew = false;

        if ($existing !== null) {
            $existing->setValue($normalizedValue);
            $existing->setWeight($weight);
            $existing->setUpdated(time());
            if ($engineId !== null) {
                $existing->setSupportEngineId($engineId);
            }
            $support = $this->supportMapper->updateSupport($existing, $engineId);
        } else {
            $support = $this->supportMapper->addSupport(
                $inquiryId,
                $userId,
                $normalizedValue,
                $optionId,
                $weight,
                $engineId
            );
            $isNew = true;
        }

        $cacheKey = "{$inquiryId}_{$optionId}";
        unset($this->supportsCache[$cacheKey]);

        $currentSupports = $this->supportMapper->findByInquiryIdAndOption($inquiryId, $optionId);
        $this->supportsCache[$cacheKey] = $currentSupports;

        $this->supportResultService->calculateFromSupports(
            $inquiryId,
            $optionId,
            $currentSupports,
            $engineId
        );

        // Trending only makes sense for inquiry-scoped data.
        if ($inquiryId > 0) {
            $this->trendingService->updateTrendingScoresForInquiry($inquiryId);
            if ($engineId === null) {
                $this->trendingService->invalidateCache($inquiryId);
            }
        }

        return $support;
    }

    /**
     * Normalize majority judgment value
     * Majority judgment expects a grade string (e.g., "Excellent", "Good", "Fair", "Poor")
     */
    private function normalizeMajorityJudgmentValue(mixed $value): string
    {
        // If it's already a string, return it
        if (is_string($value)) {
            return $value;
        }

        // If it's an array with 'value' key (from frontend)
        if (is_array($value) && isset($value['value'])) {
            return (string)$value['value'];
        }

        // If it's an array with grade directly
        if (is_array($value) && isset($value['grade'])) {
            return (string)$value['grade'];
        }

        // Fallback
        return (string)$value;
    }

    private function validateEngineModeSupportValue(string $type, array $payload): void
    {
        switch ($type) {
            case 'binary':
                $allowed = [-1, 1];
                if (!isset($payload['scores']) || !is_array($payload['scores'])) {
                    throw new \InvalidArgumentException("Missing 'scores' object for $type engine");
                }
                foreach ($payload['scores'] as $optionId => $value) {
                    if (!in_array($value, $allowed, true)) {
                        throw new \InvalidArgumentException("Score for option $optionId must be one of: " . implode(', ', $allowed));
                    }
                }
                break;

            case 'ternary':
                $allowed = [-1, 0, 1];
                if (!isset($payload['scores']) || !is_array($payload['scores'])) {
                    throw new \InvalidArgumentException("Missing 'scores' object for $type engine");
                }
                foreach ($payload['scores'] as $optionId => $value) {
                    if (!in_array($value, $allowed, true)) {
                        throw new \InvalidArgumentException("Score for option $optionId must be one of: " . implode(', ', $allowed));
                    }
                }
                break;
            case 'score':
            case 'star':
                if (!isset($payload['scores']) || !is_array($payload['scores'])) {
                    throw new \InvalidArgumentException("Missing 'scores' object for $type engine");
                }
                $range = $type === 'score' ? [0, 10] : [1, 5];
                foreach ($payload['scores'] as $optionId => $value) {
                    if (!is_int($value) || $value < $range[0] || $value > $range[1]) {
                        throw new \InvalidArgumentException("Score for option $optionId must be between {$range[0]} and {$range[1]}");
                    }
                }
                break;
            case 'reaction':
                if (!isset($payload['reactions']) || !is_array($payload['reactions'])) {
                    throw new \InvalidArgumentException("Missing 'reactions' object");
                }
                foreach ($payload['reactions'] as $optionId => $reactions) {
                    if (!is_array($reactions)) {
                        throw new \InvalidArgumentException("Reactions for option $optionId must be an array");
                    }
                    foreach ($reactions as $r) {
                        if (!is_string($r) || $r === '') {
                            throw new \InvalidArgumentException('Reaction must be a non‑empty string');
                        }
                    }
                }
                break;

            case 'ranking':
            case 'condorcet':
            case 'borda':
                if (!isset($payload['ranking']) || !is_array($payload['ranking'])) {
                    throw new \InvalidArgumentException("Missing 'ranking' object");
                }
                foreach ($payload['ranking'] as $optionId => $rank) {
                    if (!is_int($rank) || $rank < 1) {
                        throw new \InvalidArgumentException('Rank must be a positive integer');
                    }
                }
                break;

            case 'majority_judgment':
                if (!isset($payload['grades']) || !is_array($payload['grades'])) {
                    throw new \InvalidArgumentException("Missing 'grades' object");
                }
                foreach ($payload['grades'] as $optionId => $grade) {
                    if (!is_string($grade) || $grade === '') {
                        throw new \InvalidArgumentException('Grade must be a non‑empty string');
                    }
                }
                break;

            case 'approval':
            case 'phased_voting':
                if (!isset($payload['selected']) || !is_array($payload['selected'])) {
                    throw new \InvalidArgumentException("Missing 'selected' array");
                }
                break;

            case 'quadratic':
            case 'token_weighted':
                if (!isset($payload['scores']) || !is_array($payload['scores'])) {
                    throw new \InvalidArgumentException("Missing 'scores' object");
                }
                // Quadratic: votes are positive integers; token_weighted: weights are positive integers
                foreach ($payload['scores'] as $optionId => $value) {
                    if (!is_int($value) || $value <= 0) {
                        throw new \InvalidArgumentException('Value must be a positive integer');
                    }
                }
                break;

            default:
                // Unknown engine – allow any structure (fallback)
                break;
        }
    }

    /**
     * Update trending scores for an inquiry
     * This is called when supports change in deliberative mode
    private function updateTrendingForInquiry(int $inquiryId): void
    {
        try {
            // Get existing deliberative result for this inquiry
            $result = $this->supportResultService->findByTargetAndEngine('inquiry', $inquiryId, null);

            if ($result !== null) {
                $resultData = $result->getResult();
                $resultData['trending'] = $this->trendingService->getTrendingScores($inquiryId);
                $result->setResult($resultData);

                $this->supportResultService->resultMapper->updateResult($result);

                $this->logger->debug('Updated trending scores for inquiry', ['inquiryId' => $inquiryId]);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to update trending scores', [
                'inquiryId' => $inquiryId,
                'error' => $e->getMessage()
            ]);
        }
    }
     */

    private function validateSupportValue(Inquiry $inquiry, array $normalizedValue, ?int $engineId = null): void
    {
        if ($engineId !== null) {
            // Engine mode – validate structured payload
            $engine = $this->engineService->getEngine($engineId);
            $type = $engine ? $engine->getEngine() : $inquiry->getSupportFeature();
            $this->validateEngineModeSupportValue($type, $normalizedValue);
            return;
        }

        // Deliberative mode – scalar/wrapped value
        $type = $inquiry->getSupportFeature();
        $isWrapped = array_key_exists('value', $normalizedValue) && count($normalizedValue) === 1;
        $value = $isWrapped ? $normalizedValue['value'] : $normalizedValue;

        switch ($type) {
            case 'binary':
            case 'ternary':
            case 'star':
            case 'score':
                // These are always wrapped (even in engine mode they use wrapper because not in complexTypes)
                $numericValue = is_numeric($value) ? (int)$value : null;
                if ($type === 'binary' && !in_array($numericValue, [-1, 1], true)) {
                    throw new \InvalidArgumentException('Binary value must be -1 or 1');
                }
                if ($type === 'ternary' && !in_array($numericValue, [-1, 0, 1], true)) {
                    throw new \InvalidArgumentException('Ternary value must be -1, 0, or 1');
                }
                if ($type === 'score' && (!is_int($value) || $value < 0 || $value > 10)) {
                    throw new \InvalidArgumentException('Score must be between 0 and 10');
                }
                if ($type === 'star' && (!is_int($value) || $value < 1 || $value > 5)) {
                    throw new \InvalidArgumentException('Star rating must be between 1 and 5');
                }
                break;

            case 'reaction':
                // $value can be string (deliberation: {"value":"❤️"}) or array (engine: ["❤️"])
                $reactions = is_array($value) ? $value : [$value];
                if (empty($reactions)) {
                    throw new \InvalidArgumentException('Reaction must have at least one emoji');
                }
                foreach ($reactions as $reaction) {
                    if (!is_string($reaction) || $reaction === '') {
                        throw new \InvalidArgumentException('Each reaction must be a non‑empty string');
                    }
                }
                if ($engineId !== null) {
                    $engine = $this->engineService->getEngine($engineId);
                    if ($engine) {
                        $config = $engine->getConfig();
                        $maxPerUser = $config['max_per_user'] ?? null;
                        if ($maxPerUser !== null && count($reactions) > $maxPerUser) {
                            throw new \InvalidArgumentException("Maximum {$maxPerUser} reactions allowed per user");
                        }
                    }
                }
                break;

            case 'majority_judgment':
                // $value can be numeric index (deliberation: {"value":4}) or string grade (engine: "Excellent")
                if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                    throw new \InvalidArgumentException('Majority judgment value cannot be empty');
                }
                // Allow any scalar – actual grade mapping happens in result calculation
                break;

            case 'approval_delib':
                if (!is_int($value) || $value !== 1) {
                    throw new \InvalidArgumentException('Approval value must be 1');
                }
                break;

            case 'approval':
            case 'ranking':
            case 'condorcet':
            case 'borda':
            case 'quadratic':
            case 'token_weighted':
            case 'phased_voting':
                // Complex structures – no additional validation needed
                break;

            default:
                $numericValue = is_numeric($value) ? (int)$value : null;
                if (!in_array($numericValue, [0, 1], true)) {
                    throw new \InvalidArgumentException('Invalid support value');
                }
                break;
        }
    }

    /**
     * Update support value
     */
    public function updateSupport(
        int $inquiryId,
        string $userId,
        mixed $value = 1,
        int $optionId = 0,
        int $weight = 1,
        ?int $engineId = null
    ): Support {
        return $this->addSupport($inquiryId, $userId, $value, $optionId, $weight, $engineId);
    }

    /**
     * Normalize support value to standard JSON format
     */
    private function normalizeToJsonFormat(Inquiry $inquiry, mixed $value, ?int $engineId): array
    {
        if ($engineId) {
            $engine = $this->engineService->getEngine($engineId);
            $type = $engine ? $engine->getEngine() : $inquiry->getSupportFeature();

            $this->logger->debug('Normalizing value', [
                'type' => $type,
                'original_value' => $value,
                'original_type' => gettype($value),
            ]);

            $complexTypes = [
                'ternary', 'binary', 'score', 'star', 'approval', 'ranking',
                'condorcet', 'borda', 'reaction', 'quadratic', 'token_weighted',
                'phased_voting', 'majority_judgment',
            ];
            if (in_array($type, $complexTypes, true)) {
                return is_array($value) ? $value : (array)$value;
            }
        }

        $type = $inquiry->getSupportFeature();
        return match ($type) {
            'binary'            => ['value' => $this->normalizeBinaryValue($value)],
            'ternary'           => ['value' => $this->normalizeTernaryValue($value)],
            'score'             => ['value' => $this->normalizeScoreValue($value)],
            'star'              => ['value' => $this->normalizeStarValue($value)],
            'reaction'          => ['value' => (string)$value],
            'approval_delib'    => ['value' => $this->normalizeApprovalValue($value)],
            'majority_judgment' => ['value' => $this->normalizeMajorityJudgmentValue($value)],
            default             => ['value' => $this->normalizeBinaryValue($value)],
        };
    }

    public function getSupportByGroupId(int $groupId): array
    {
        return $this->supportMapper->findByGroupId($groupId);
    }

    /**
     * Normalize binary value (0 or 1)
     */
    private function normalizeApprovalValue(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 1; // Always 1 if true, but false should never be sent
        }

        if (is_string($value)) {
            return match(strtolower($value)) {
                '1', 'yes', 'true', 'support', 'agree', '👍', '❤️', '🎉' => 1,
                default => 1 // Any non‑empty string → approve
            };
        }

        $intVal = (int)$value;
        return $intVal > 0 ? 1 : 1; // Any positive int → 1
    }

    /**
     * Normalize binary value (0 or 1)
     */
    private function normalizeBinaryValue(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : -1;
        }

        if (is_string($value)) {
            return match(strtolower($value)) {
                '1', 'yes', 'true', 'support', 'agree', '👍', '❤️', '🎉' => 1,
                '-1', 'no', 'false', 'oppose', 'disagree', '👎' => -1,
                default => -1
            };
        }

        $intVal = (int)$value;
        return (int)$value > 0 ? 1 : -1;
    }

    /**
     * Normalize ternary value (-1, 0, 1)
     */
    private function normalizeTernaryValue(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : -1;
        }

        if (is_string($value)) {
            return match(strtolower($value)) {
                '1', 'yes', 'true', 'support', 'agree', 'for', '👍', '❤️', '🎉' => 1,
                '-1', 'no', 'false', 'oppose', 'disagree', 'against', '👎' => -1,
                '0', 'abstain', 'neutral' => 0,
                default => 0
            };
        }

        $intVal = (int)$value;
        return min(1, max(-1, $intVal));
    }

    /**
     * Normalize score value (0-10)
     */
    private function normalizeScoreValue(mixed $value): int
    {
        $intVal = (int)$value;
        return min(10, max(0, $intVal));
    }

    /**
     * Normalize star value (1-5)
     */
    private function normalizeStarValue(mixed $value): int
    {
        $intVal = (int)$value;
        return min(5, max(1, $intVal));
    }

    public function delete(int $supportId): ?Support
    {
        $support = $this->supportMapper->findSupportById($supportId);   // throws DoesNotExistException
        // ensure it belongs to a known inquiry
        $ok = $this->removeSupport(
            $support->getInquiryId(),
            $support->getUserId(),
            $support->getOptionId(),
            $support->getSupportEngineId()
        );
        return $ok ? $support : null;
    }

    public function removeSupport(
        int $inquiryId,
        string $userId,
        int $optionId = 0,
        ?int $engineId = null
    ): bool {
        $engineId = ($engineId === 0) ? null : $engineId;

        // Case 4: group-scoped aggregate — inquiry_id = 0, option_id = 0.
        // Case 4: group-scoped aggregate ballot — inquiry_id = 0, option_id = 0.
        if ($inquiryId === 0 && $engineId !== null) {
            $engine = $this->engineService->getEngine($engineId);
            if ($engine === null
                || $engine->getStatus() !== SupportEngine::STATUS_ACTIVE
            ) {
                throw new ForbiddenException('Support engine is not open');
            }

            $deleted = $this->supportMapper->removeSupport(0, $userId, 0, $engineId);
            if (!$deleted) {
                return false;
            }

            $this->supportResultService->calculateFromSupports(
                0,
                0,
                $this->supportMapper->findBySupportEngineId($engineId),
                $engineId
            );

            return true;
        }
        // --- existing behaviour below ---
        $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        $this->requestVote($inquiry, $userId, $optionId, $engineId, isDelete: false);

        $deleted = $this->supportMapper->removeSupport($inquiryId, $userId, $optionId, $engineId);
        if (!$deleted) {
            return false;
        }

        $cacheKey = "{$inquiryId}_{$optionId}";
        unset($this->supportsCache[$cacheKey]);

        $currentSupports = $this->getSupportsForTarget($inquiryId, $optionId);

        $this->supportResultService->calculateFromSupports(
            $inquiryId,
            $optionId,
            array_values($currentSupports),
            $engineId
        );

        if ($inquiryId > 0) {
            $this->trendingService->updateTrendingScoresForInquiry($inquiryId);
            if ($engineId === null) {
                $this->trendingService->invalidateCache($inquiryId);
            }
        }

        return true;
    }

    public function deleteUserFromInquiry(int $inquiryId, bool $deleteOnlyOrphaned = false): int
    {
        $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        $inquiry->request(Inquiry::PERMISSION_INQUIRY_VIEW);

        $userId = $this->userSession->getCurrentUserId();
        $count  = $this->supportMapper->removeAllByUserForInquiry(
            $inquiryId,
            $userId,
            $deleteOnlyOrphaned
        );

        if ($count > 0) {
            $this->supportResultService->calculateFromSupports(
                $inquiryId,
                0,
                $this->supportMapper->findByInquiryId($inquiryId),
                null
            );
            $this->trendingService->updateTrendingScoresForInquiry($inquiryId);
            $this->trendingService->invalidateCache($inquiryId);
        }

        return $count;
    }

    /**
     * Remove all supports for an inquiry
     */
    public function removeAllSupportForInquiry(int $inquiryId, ?int $engineId = null): int
    {
        $this->inquiryMapper->get($inquiryId, withRoles: true)
             ->request(Inquiry::PERMISSION_SUPPORT_DELETE);

        $count = $this->supportMapper->removeAllSupportForInquiry($inquiryId, $engineId);

        if ($count > 0) {
            try {
                if ($engineId !== null) {
                    $this->supportResultService->calculateResults($engineId);
                } else {
                    // Everything was removed: refresh informal + every engine.
                    $this->supportResultService->calculateResults(null);
                    foreach ($this->engineService->getEnginesByInquiry($inquiryId) as $engine) {
                        $this->supportResultService->calculateResults($engine->getId());
                    }
                }
                $this->logger->info('Results recalculated after bulk removal');
            } catch (\Exception $e) {
                $this->logger->error('Failed to recalculate results after bulk removal: ' . $e->getMessage());
            }
        }

        return $count;
    }

    /**
     * Get all supports for a specific inquiry
     *
     * Returns all support votes (including those for options and the inquiry itself)
     * without any permission checks.
     *
     * @param int $inquiryId The inquiry ID
     * @return Support[] Array of Support entities
     */
    public function getSupportsByInquiry(int $inquiryId): array
    {
        try {
            $this->inquiryMapper
       ->get($inquiryId, withRoles: true)
       ->request(Inquiry::PERMISSION_INQUIRY_VIEW);
        } catch (ForbiddenException $e) {
            return [];
        }

        $this->logger->debug('Getting supports by inquiry', ['inquiryId' => $inquiryId]);

        return $this->hideOthersSupports(
            $this->supportMapper->findByInquiryId($inquiryId),
            $inquiryId
        );
    }

    /**
     * Get supports for a user
     */
    public function getSupportsForUser(string $userId): array
    {
        if ($userId !== $this->userSession->getCurrentUserId()) {
            throw new ForbiddenException('Supports of other users cannot be listed');
        }
        return $this->supportMapper->findByUserId($userId);
    }

    /**
     * Get supports for an inquiry
     */
    public function list(int $inquiryId, bool $wRoles = true): array
    {
        try {
            if ($wRoles) {
                $this->inquiryMapper
        ->get($inquiryId, withRoles: $wRoles)
        ->request(Inquiry::PERMISSION_INQUIRY_VIEW);
            } else {
                $this->inquiryMapper->get($inquiryId, withRoles: $wRoles);
            }
        } catch (\Exception $e) {
            $this->logger->error('Failed to list supports: ' . $e->getMessage());
            return [];
        }

        return $this->hideOthersSupports($this->supportMapper->findByInquiryId($inquiryId), $inquiryId);
    }

    /**
     * Get supports by inquiry ID
     */
    public function getSupportByInquiryId(int $inquiryId): array
    {
        $this->inquiryMapper->get($inquiryId, withRoles: true)->request(Inquiry::PERMISSION_INQUIRY_VIEW);
        return $this->hideOthersSupports($this->supportMapper->findByInquiryId($inquiryId), $inquiryId);
    }

    /**
     * Get single support
     */
    public function getSupport(int $inquiryId, string $userId, ?int $optionId = null, ?int $engineId = null): ?Support
    {
        return $this->supportMapper->findSupport(
            $inquiryId,
            $userId,
            $optionId ?? 0,
            $engineId
        );
    }

    /**
     * Get supports by engine ID
     */
    public function getSupportByEngineId(int $engineId): array
    {
        $engine = $this->engineService->getEngine($engineId);
        if ($engine === null) {
            return [];
        }
        if ($engine->getInquiryId() > 0) {
            try {
                $this->inquiryMapper->get($engine->getInquiryId(), withRoles: true)
               ->request(Inquiry::PERMISSION_INQUIRY_VIEW);
            } catch (ForbiddenException $e) {
                return [];
            }
        }
        return $this->hideOthersSupports(
            $this->supportMapper->findBySupportEngineId($engineId),
            $engine->getInquiryId()
        );
    }

    /**
     * Count supports by inquiry
     */
    public function countByInquiry(int $inquiryId, ?int $engineId = null): int
    {
        return $this->supportMapper->countByInquiry($inquiryId, $engineId ?? 0);
    }

    /**
     * Count supports by user
     */
    public function countByUser(string $userId): int
    {
        return $this->supportMapper->countByUser($userId);
    }

    /**
     * Total number of supports per inquiry type.
     *
     * @return array<string, int> Map of inquiry_type key => support count
     */
    public function getStatsGroupedByType(): array
    {
        $types = $this->inquiryTypeMapper->findAll();
        $stats = [];

        foreach ($types as $type) {
            $inquiries = $this->inquiryMapper->findByType($type->getInquiryType());
            $count = 0;
            foreach ($inquiries as $inquiry) {
                $count += $this->supportMapper->countByInquiry($inquiry->getId());
            }
            $stats[$type->getInquiryType()] = $count;
        }

        return $stats;
    }

    /**
     * Generate support hash
     */
    public function generateHash(Support $support): string
    {
        return hash(
            'sha256',
            $support->getInquiryId() . '_'
            . $support->getOptionId() . '_'
            . $support->getUserId() . '_'
            . $support->getCreated()
        );
    }

    /**
     * Batch add supports
     */
    public function batchAddSupports(
        int $inquiryId,
        string $userId,
        array $supports,
        ?int $engineId = null
    ): array {
        $results = [];
        foreach ($supports as $support) {
            $results[] = $this->addSupport(
                $inquiryId,
                $userId,
                $support['value'] ?? 0,
                $support['optionId'] ?? 0,
                $support['weight'] ?? 1,
                $engineId
            );
        }
        return $results;
    }
    /**
     * Filter support rows so a user cannot see other users' supports
     * unless they are allowed to. Other users' rows are dropped, not
     * emptied: their user and option ids would still tell who chose what.
     *
     * @param  Support[] $supports
     * @return Support[]
     */
    private function hideOthersSupports(array $supports, int $inquiryId): array
    {
        if (empty($supports)) {
            return [];
        }

        $inquiry = null;
        try {
            $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        } catch (\Exception $e) {
            $inquiry = null;
        }

        $currentUserId = $this->userSession->getCurrentUserId();

        $maySeeAll = false;
        if ($inquiry !== null) {
            $maySeeAll = $inquiry->getIsAllowed(Inquiry::PERMISSION_INQUIRY_RESULTS_VIEW);
        }

        // Engines hiding results until close: drop other users' rows,
        // their user and option ids would still tell who chose what.
        $hiddenEngineIds = $maySeeAll
            ? $this->supportResultService->getHiddenEngineIds($inquiryId)
            : [];

        $filtered = [];
        foreach ($supports as $support) {
            $isOwn = $support->getUserId() === $currentUserId;

            if ($isOwn) {
                $filtered[] = $support;
                continue;
            }

            if ($maySeeAll && !in_array($support->getSupportEngineId(), $hiddenEngineIds, true)) {
                $filtered[] = $support;
            }
        }

        return $filtered;
    }
}
