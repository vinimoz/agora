<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Service;

use OCA\Agora\Db\LotteryRun;
use OCA\Agora\Db\LotteryRunMapper;
use OCA\Agora\Db\LotterySelection;
use OCA\Agora\Db\LotterySelectionMapper;
use OCA\Agora\Db\Participation;
use OCA\Agora\Db\ParticipationLevel;
use OCA\Agora\Db\ParticipationMapper;
use OCA\Agora\Db\UserRelation;
use OCA\Agora\Exceptions\Exception;
use OCA\Agora\Exceptions\ForbiddenException;
use OCA\Agora\UserSession;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

class ParticipationService
{
    public function __construct(
        private LotteryRunMapper $lotteryRunMapper,
        private LotterySelectionMapper $lotterySelectionMapper,
        private UserSession $userSession,
        private IGroupManager $groupManager,
        private IUserManager $userManager,
        private LoggerInterface $logger,
        private LotteryService $lotteryService,
        private ParticipationResolver $participationResolver,
        private ParticipationMapper $participationMapper,
        private MailService $mailService,
    ) {
    }

    // ====================================================================
    // PARTICIPATION POLICIES
    // ====================================================================

    public function getPolicy(string $targetType, int $targetId): ?Participation
    {
        return $this->participationMapper->findByTarget($targetType, $targetId);
    }

    public function getPolicyWithRelations(string $targetType, int $targetId): ?Participation
    {
        return $this->participationMapper->findByTargetWithRelations($targetType, $targetId);
    }

    public function setPolicy(
        string $targetType,
        int $targetId,
        string $policyType,
        array $policyConfig = []
    ): Participation {
        $participation = $this->participationMapper->findByTarget($targetType, $targetId);

        $this->logger->warning('Setting participation POLICY', [
            'targetType'   => $targetType,
            'targetId'     => $targetId,
            'policyType'   => $policyType,
            'hasExisting'  => $participation !== null,
            'policyConfig' => $policyConfig,
        ]);

        if ($participation === null) {
            $participation = new Participation();
            $participation->setTargetType($targetType);
            $participation->setTargetId($targetId);
            $participation->setCreatedAt(time());
            $participation->setCreatedBy($this->userSession->getCurrentUserId());
        }

        $userIds  = $policyConfig['user_ids']  ?? [];
        $groupIds = $policyConfig['group_ids'] ?? [];
        // unset($policyConfig['user_ids'], $policyConfig['group_ids']);

        // ──  normalize participation_level ──────────────
        if ($policyType !== Participation::POLICY_NONE) {
            $defaultLevel = $targetType === Participation::TARGET_INQUIRY_GROUP
                ? ParticipationLevel::GROUP_MASK
                : ParticipationLevel::ALL;
            $level = (int) ($policyConfig['participation_level'] ?? $defaultLevel);
            if (!ParticipationLevel::isValid($level)) {
                throw new Exception('participation_level must be a valid bitmask (0-15)');
            }
            // Group target: strip inquiry-only bits (comment, option).
            if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
                $level = ParticipationLevel::maskForGroup($level);
            }
            $policyConfig['participation_level'] = $level;
        }

        // ============ NORMALIZE FIRST (before persisting) ============
        if ($policyType === Participation::POLICY_LOTTERY) {

            if (!isset($policyConfig['count']) && isset($policyConfig['selection_size'])) {
                $policyConfig['count'] = (int)$policyConfig['selection_size'];
            }
            if (empty($groupIds) && !empty($policyConfig['source_groups'])) {
                $groupIds = $policyConfig['source_groups'];
            }
            if (empty($userIds) && !empty($policyConfig['source_users'])) {
                $userIds = $policyConfig['source_users'];
            }

            if (!isset($policyConfig['mode'])) {
                throw new Exception('Lottery mode is required');
            }
            if (!in_array($policyConfig['mode'], [
                Participation::LOTTERY_MODE_USERS,
                Participation::LOTTERY_MODE_GROUPS,
            ], true)) {
                throw new Exception('Invalid lottery mode');
            }
            $policyConfig['count'] ??= 1;
            if ($policyConfig['count'] < 1) {
                throw new Exception('Lottery count must be at least 1');
            }
        }

        $participation->setPolicyType($policyType);
        $participation->setPolicyConfig($policyConfig);
        $participation->setUpdatedAt(time());

        $this->logger->warning('Saving participation policy', [
            'policyType'   => $policyType,
            'policyConfig' => $policyConfig,
        ]);

        // ============ PERSIST ONCE ============
        if ($participation->getId() === null) {
            $participation = $this->participationMapper->insert($participation);
        } else {
            $participation = $this->participationMapper->update($participation);
        }

        // ============ PERSIST RELATIONS ============
        $defaultLevel = $policyType === Participation::POLICY_NONE
            ? 0
            : (int) ($policyConfig['participation_level'] ?? ParticipationLevel::ALL);
        if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
            $defaultLevel = ParticipationLevel::maskForGroup($defaultLevel);
        }

        if ($policyType === Participation::POLICY_USERS && !empty($userIds)) {
            $levels = $policyConfig['user_levels'] ?? [];
            $userLevels = [];
            foreach ($userIds as $uid) {
                $lv = (int) ($levels[$uid] ?? $defaultLevel);
                if (!ParticipationLevel::isValid($lv)) {
                    throw new Exception("Invalid participation level for user $uid: $lv");
                }
                if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
                    $lv = ParticipationLevel::maskForGroup($lv);
                }
                $userLevels[(string)$uid] = $lv;
            }

            $this->participationMapper->setUsersForParticipation(
                $targetId,
                $targetType,
                $userIds,
                $userLevels,
            );
        } elseif ($policyType === Participation::POLICY_GROUPS && !empty($groupIds)) {
            $levels = $policyConfig['group_levels'] ?? [];
            $groupLevels = [];
            foreach ($groupIds as $gid) {
                $lv = (int) ($levels[$gid] ?? $defaultLevel);
                if (!ParticipationLevel::isValid($lv)) {
                    throw new Exception("Invalid participation level for group $gid: $lv");
                }
                if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
                    $lv = ParticipationLevel::maskForGroup($lv);
                }
                $groupLevels[(string)$gid] = $lv;
            }
            $this->participationMapper->setGroupsForParticipation(
                $targetId,
                $targetType,
                $groupIds,
                $groupLevels,
            );
        } elseif ($policyType === Participation::POLICY_LOTTERY) {
            // pool rows carry level 0 — only LotterySelection grants
            if (($policyConfig['mode'] ?? '') === Participation::LOTTERY_MODE_GROUPS && !empty($groupIds)) {
                $this->participationMapper->setGroupsForParticipation(
                    $targetId,
                    $targetType,
                    $groupIds,
                    array_fill_keys(array_map('strval', $groupIds), 0),
                );
            } elseif (($policyConfig['mode'] ?? '') === Participation::LOTTERY_MODE_USERS && !empty($userIds)) {
                $this->participationMapper->setUsersForParticipation(
                    $targetId,
                    $targetType,
                    $userIds,
                    array_fill_keys(array_map('strval', $userIds), 0),
                );
            }
        }
        return $participation;
    }

    public function deletePolicy(string $targetType, int $targetId): bool
    {
        $participation = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($participation === null) {
            return false;
        }

        // Orphaned participation relations would otherwise keep granting access
        // through the resolver's "no policy → consult relations" fallback.
        $this->participationMapper->setUsersForParticipation($targetId, $targetType, []);
        $this->participationMapper->setGroupsForParticipation($targetId, $targetType, []);

        $this->participationMapper->delete($participation);

        return true;
    }

    /**
     * Accept a lottery selection.
     *
     * @throws DoesNotExistException  selection or participation not found
     * @throws \DomainException       already decided / expired / wrong user / run not validated
     */
    public function acceptLotterySelection(
        string $targetType,
        int $targetId,
        int $selectionId
    ): Participation {
        return $this->decideLotterySelection(
            $targetType,
            $targetId,
            $selectionId,
            LotterySelection::STATUS_ACCEPTED,
        );
    }

    /**
     * Decline a lottery selection.
     *
     * @throws DoesNotExistException  selection or participation not found
     * @throws \DomainException       already decided / expired / wrong user / run not validated
     */
    public function declineLotterySelection(
        string $targetType,
        int $targetId,
        int $selectionId
    ): Participation {
        return $this->decideLotterySelection(
            $targetType,
            $targetId,
            $selectionId,
            LotterySelection::STATUS_DECLINED,
        );
    }

    /**
     * Shared state-transition for accept/decline.
     */
    private function decideLotterySelection(
        string $targetType,
        int $targetId,
        int $selectionId,
        string $newStatus
    ): Participation {
        // 1. Resolve the participation row for this target.
        $participation = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($participation === null) {
            throw new DoesNotExistException('Participation policy not found for target');
        }

        // 2. Resolve the selection (throws DoesNotExistException if missing).
        $selection = $this->lotterySelectionMapper->find($selectionId);

        // 3. Selection must belong to this participation.
        if ($selection->getParticipationId() !== $participation->getId()) {
            throw new DoesNotExistException('Selection not found for this participation');
        }

        // 4. Only the selectee may decide.
        $currentUserId = $this->userSession->getCurrentUserId();
        if ($currentUserId === null || $currentUserId === '') {
            throw new ForbiddenException('Not authenticated');
        }
        if (!$this->selectionBelongsToUser($selection, $currentUserId)) {
            throw new \DomainException('This selection does not belong to you');
        }

        // 5. Parent run must be validated.
        $run = $this->lotteryRunMapper->find($selection->getRunId());
        if ($run === null || !$run->isValidated()) {
            throw new \DomainException('Lottery has not been validated yet');
        }

        // 6. State machine: only pending can transition.
        if ($selection->getStatus() !== LotterySelection::STATUS_PENDING) {
            throw new \DomainException(
                sprintf('Selection is already %s', $selection->getStatus())
            );
        }

        // 7. Deadline check (client derives 'expired', server enforces).
        $expiresAt = $selection->getExpiresAt();
        if ($expiresAt !== null && $expiresAt < time()) {
            $selection->setStatus(LotterySelection::STATUS_EXPIRED);
            $this->lotterySelectionMapper->update($selection);
            throw new \DomainException('Selection has expired');
        }

        // 8. Apply the transition.
        $selection->setStatus($newStatus);
        if ($newStatus === LotterySelection::STATUS_ACCEPTED) {
            $selection->setAcceptedAt(time());
        }
        $this->lotterySelectionMapper->update($selection);

        // 9. Return the hydrated policy so the controller can hand it back.
        $hydrated = $this->getPolicyWithRelations($targetType, $targetId);
        if ($hydrated === null) {
            throw new DoesNotExistException('Participation policy not found for target');
        }
        return $hydrated;
    }

    /**
     * True when the selection targets the given user directly, or targets
     * a group the user belongs to.
     */
    private function selectionBelongsToUser(LotterySelection $selection, string $userId): bool
    {
        if ($selection->getSelectedUserId() === $userId) {
            return true;
        }

        $groupId = $selection->getSelectedGroupId();
        if ($groupId === null) {
            return false;
        }

        $user = $this->userManager->get($userId);
        if ($user === null) {
            return false;
        }

        $userGroups = $this->groupManager->getUserGroupIds($user);
        return in_array($groupId, $userGroups, true);
    }

    public function resolveForShare(
        ?string $userId,
        string $targetType,
        int $targetId,
        int $shareLevel,
    ): int {
        return $this->participationResolver->resolve(
            $targetType,
            $targetId,
            $userId ?? '',
            $shareLevel,
        );
    }

    /**
     * Can the user perform $action on the target, taking the share's
     * participationLevel into account.
     *
     * NOTE: $shareLevel is only consulted for targetType === 'inquiry'.
     * For 'inquiry_group' the resolver ignores it (design decision 4b-a:
     * group shares do not grant participation — the group policy is the
     * single source of truth). Callers may still pass a level; it is
     * simply not used for group targets.
     */
    public function canParticipateForShare(
        ?string $userId,
        string $targetType,
        int $targetId,
        int $action,
        int $shareLevel,
    ): bool {
        return $this->participationResolver->can(
            $targetType,
            $targetId,
            $userId ?? '',
            $action,
            $shareLevel,
        );
    }

    /**
     * Single source of truth: delegate to ParticipationResolver.
     *
     * $action is a participation bitmask (PARTICIPATION_VOTE,
     * PARTICIPATION_COMMENT, PARTICIPATION_OPTION, PARTICIPATION_CREATE).
     * Passing PARTICIPATION_VOTE is the pre-Fix-9 default behaviour.
     *
     * A null $userId (anonymous) has no direct relation grants and no
     * share grants; the resolver handles this correctly because:
     *   - POLICY_EVERYONE → resolves to the policy-level bitmask
     *   - any other policy → requires a userId to be in the eligible set
     */
    public function canParticipate(
        ?string $userId,
        string $targetType,
        int $targetId,
        int $action = UserRelation::PARTICIPATION_VOTE,
    ): bool {
        return $this->participationResolver->can($targetType, $targetId, $userId ?? '', $action);
    }

    // ====================================================================
    // LOTTERY OPERATIONS
    // ====================================================================

    /**
     * Expire pending selections older than expiration time
     */
    public function expireOldSelections(): int
    {
        $now = time();
        $expired = $this->lotterySelectionMapper->findExpiring($now);
        $count = 0;
        foreach ($expired as $selection) {
            if ($selection->isPending() && $selection->getExpiresAt() <= $now) {
                $selection->setStatus(LotterySelection::STATUS_EXPIRED);
                $this->lotterySelectionMapper->update($selection);
                $count++;
            }
        }
        return $count;
    }

    public function runLotteryForTarget(
        string $targetType,
        int $targetId,
        ?string $seed = null
    ): LotteryRun {
        $participation = $this->participationMapper->findByTargetWithRelations($targetType, $targetId);
        if ($participation === null) {
            throw new Exception('Participation policy not found for target');
        }

        $run = $this->lotteryService->runLottery($participation, $seed);

        // Notify pending selections
        $selections = $this->lotterySelectionMapper->findByRunId($run->getId());
        $this->mailService->sendLotterySelectionNotifications($participation, $selections);

        return $run;
    }

    public function validateLotteryForTarget(string $targetType, int $targetId): LotteryRun  // Change return type
    {
        $policy = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($policy === null || !$policy->isLottery()) {
            throw new Exception('No lottery policy found for this target');
        }

        // Get the latest run
        $latestRun = $this->lotteryRunMapper->findLatestByParticipationId($policy->getId());

        if ($latestRun === null) {
            throw new Exception('No lottery run found');
        }

        if ($latestRun->getStatus() !== LotteryRun::STATUS_COMPLETED) {
            throw new Exception('Cannot validate a lottery that is not completed');
        }

        // Validate the lottery and return the run object
        return $this->lotteryService->validateLottery($latestRun->getId());
    }

    public function getLotteryStatus(string $targetType, int $targetId): array
    {
        return $this->lotteryService->getLotteryStatus($targetType, $targetId);
    }

    public function getLotteryResults(string $targetType, int $targetId): array
    {
        $policy = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($policy === null || !$policy->isLottery()) {
            return [];
        }

        $runs = $this->lotteryRunMapper->findByParticipationId($policy->getId());

        $results = [];
        foreach ($runs as $run) {
            $selections = $this->lotterySelectionMapper->findByRunId($run->getId());
            $results[] = [
                'run' => $run->jsonSerialize(),
                'selections' => array_map(fn ($s) => $s->jsonSerialize(), $selections),
            ];
        }

        return $results;
    }

    public function resetLottery(string $targetType, int $targetId): array
    {
        $policy = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($policy === null || !$policy->isLottery()) {
            throw new Exception('Lottery policy not found');
        }

        $this->logger->warning('Resetting lottery', [
            'targetType'       => $targetType,
            'targetId'         => $targetId,
            'participationId'  => $policy->getId(),
        ]);

        // Selections first (potential FK to runs), then runs.
        $deletedSelections = $this->lotterySelectionMapper->deleteByParticipationId($policy->getId());
        $deletedRuns       = $this->lotteryRunMapper->deleteByParticipationId($policy->getId());

        return [
            'deleted'           => true,
            'deletedRuns'       => $deletedRuns,
            'deletedSelections' => $deletedSelections,
        ];
    }

    public function acceptSelection(int $selectionId): LotterySelection
    {
        $selection = $this->lotterySelectionMapper->find($selectionId);
        if ($selection === null) {
            throw new DoesNotExistException('Selection not found');
        }

        $userId = $this->userSession->getCurrentUserId();
        if ($selection->getSelectedUserId() !== $userId) {
            throw new ForbiddenException('Cannot accept someone else’s lottery selection');
        }

        if (!$selection->isPending()) {
            throw new Exception('Selection already ' . $selection->getStatus());
        }

        $selection->setStatus(LotterySelection::STATUS_ACCEPTED);
        $selection->setAcceptedAt(time());
        return $this->lotterySelectionMapper->update($selection);
    }

    public function declineSelection(int $selectionId): LotterySelection
    {
        $selection = $this->lotterySelectionMapper->find($selectionId);
        if ($selection === null) {
            throw new DoesNotExistException('Selection not found');
        }

        if (!$selection->isPending()) {
            throw new Exception('Selection already ' . $selection->getStatus());
        }

        $selection->setStatus(LotterySelection::STATUS_DECLINED);
        return $this->lotterySelectionMapper->update($selection);
    }

    /**
     * @return Participation[]
     */
    public function getPoliciesWithRelations(string $targetType, int $targetId): array
    {
        return $this->participationMapper->findAllByTargetWithRelations($targetType, $targetId);
    }

    public function getEligibleUsers(string $targetType, int $targetId): array
    {
        $policy = $this->participationMapper->findByTargetWithRelations($targetType, $targetId);
        if ($policy === null) {
            return array_map(fn ($user) => $user->getUID(), $this->userManager->search(''));
        }

        switch ($policy->getPolicyType()) {
            case Participation::POLICY_EVERYONE:
                return array_map(fn ($user) => $user->getUID(), $this->userManager->search(''));
            case Participation::POLICY_USERS:
                return $this->participationMapper->getUserIdsForParticipation($targetId, $targetType);
            case Participation::POLICY_GROUPS:
                $groupIds = $this->participationMapper->getGroupIdsForParticipation($targetId, $targetType);
                return $this->getUsersFromGroups($groupIds);
            case Participation::POLICY_LOTTERY:
                $latest = $this->lotteryRunMapper->findLatestByParticipationId($policy->getId());
                if ($latest === null || !$latest->isValidated()) {
                    return [];
                }
                $selections = $this->lotterySelectionMapper->findByRunId($latest->getId());
                return array_values(array_map(
                    fn (LotterySelection $s) => $s->getSelectedUserId(),
                    array_filter($selections, fn (LotterySelection $s) => $s->isAccepted()),
                ));
            default:
                return [];
        }
    }

    // ====================================================================
    // HELPERS
    // ====================================================================

    public function cancelLotteryForTarget(
        string $targetType,
        int $targetId,
        string $reason,
    ): LotteryRun {
        $participation = $this->participationMapper->findByTarget($targetType, $targetId);
        if ($participation === null) {
            throw new Exception('Participation policy not found');
        }

        $latestRun = $this->lotteryRunMapper->findLatestByParticipationId($participation->getId());
        if ($latestRun === null) {
            throw new Exception('No lottery run found to cancel');
        }

        return $this->lotteryService->cancelLottery($latestRun->getId(), $reason);
    }

    private function getUsersFromGroups(array $groupIds): array
    {
        $users = [];
        foreach ($groupIds as $groupId) {
            $group = $this->groupManager->get($groupId);
            if ($group !== null) {
                $groupUsers = $group->getUsers();
                foreach ($groupUsers as $user) {
                    $users[] = $user->getUID();
                }
            }
        }
        return array_values(array_unique($users));
    }
}
