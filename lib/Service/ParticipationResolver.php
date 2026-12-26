<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Agora\Service;

use OCA\Agora\Db\GroupRelation;
use OCA\Agora\Db\GroupRelationMapper;
use OCA\Agora\Db\InquiryGroupMapper;
use OCA\Agora\Db\InquiryMapper;
use OCA\Agora\Db\LotterySelection;
use OCA\Agora\Db\LotterySelectionMapper;
use OCA\Agora\Db\Participation;
use OCA\Agora\Db\ParticipationLevel;
use OCA\Agora\Db\ParticipationMapper;
use OCA\Agora\Db\ShareMapper;
use OCA\Agora\Db\UserRelation;
use OCA\Agora\Db\UserRelationMapper;
use OCP\IGroupManager;
use OCP\IUserManager;

class ParticipationResolver
{
    public function __construct(
        private UserRelationMapper  $userRelations,
        private GroupRelationMapper $groupRelations,
        private ShareMapper         $shares,
        private ParticipationMapper $participationMapper,
        private LotterySelectionMapper $lotterySelectionMapper,
        private IGroupManager       $groupManager,
        private IUserManager        $userManager,
        private InquiryMapper       $inquiryMapper,
        private InquiryGroupMapper  $inquiryGroupMapper,
    ) {
    }

    private function isTargetOwner(string $targetType, int $targetId, string $userId): bool
    {
        if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
            try {
                $group = $this->inquiryGroupMapper->find($targetId);
                return $group->getOwner() === $userId;
            } catch (\Throwable $e) {
                return false;
            }
        }

        if ($targetType === UserRelation::TARGET_INQUIRY) {
            try {
                $inquiry = $this->inquiryMapper->get($targetId, true, false);
                return $inquiry->getOwner() === $userId;
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Effective bitmask for a user on a target. OR-combined so the most
     * permissive source wins (a user invited twice gets the union).
     *
     *
     * Lottery is *excluded* from (1) and (2): the pool relation rows are
     * candidate lists, not eligibility. Only LotterySelection grants.
     */
    public function resolve(
        string $targetType,
        int $targetId,
        string $userId,
        ?int $shareLevel = null,
    ): int {
        // Owner always has full participation on their own target.
        if ($userId !== '' && $this->isTargetOwner($targetType, $targetId, $userId)) {
            return $targetType === Participation::TARGET_INQUIRY_GROUP
                ? ParticipationLevel::GROUP_MASK
                : \OCA\Agora\Db\ParticipationLevel::ALL;
        }

        $policy = $this->participationMapper->findByTarget($targetType, $targetId);

        $policyType = $policy?->getPolicyType();

        if ($policyType === Participation::POLICY_NONE) {
            return 0;
        }

        $level = 0;

        if ($policy !== null) {
            $level |= $this->resolvePolicyLevel($policy, $userId, $targetType);
        }

        $usesRelations = in_array($policyType, [
            Participation::POLICY_GROUPS,
            Participation::POLICY_USERS,
        ], true);

        if ($policy === null) {
            $usesRelations = true;
        }

        if ($usesRelations) {
            $userRel = $this->userRelations->findByTargetAndUser(
                $targetType,
                $targetId,
                $userId,
                UserRelation::RELATION_PARTICIPATION,
            );
            if ($userRel !== null) {
                $level |= $userRel->getParticipationLevel();
            }

            if ($userId !== '') {
                $user = $this->userManager->get($userId);
                if ($user !== null) {
                    $groupIds = $this->groupManager->getUserGroupIds($user);
                    if (!empty($groupIds)) {
                        foreach ($this->groupRelations->findByTargetAndGroups(
                            $targetType,
                            $targetId,
                            GroupRelation::RELATION_PARTICIPATION,
                            $groupIds,
                        ) as $groupRel) {
                            $level |= $groupRel->getParticipationLevel();
                        }
                    }
                }
            }
        }

        // Direct share grant — inquiry target only.
        //
        // Design decision (4b-a): group shares do NOT grant participation.
        // The group Participation policy is the single source of truth for
        // who can vote / create in a group. Share.participationLevel on a
        // group share is therefore dead data and is intentionally ignored
        // here. If that ever changes, add a group branch that calls
        // ShareMapper::findByInquiryGroupAndUser() and ORs the level.
        if ($targetType === UserRelation::TARGET_INQUIRY) {
            if ($shareLevel !== null) {
                $level |= $shareLevel;
            } elseif ($userId !== '') {
                $share = $this->shares->findByInquiryAndUserSimple($targetId, $userId);
                if ($share !== null) {
                    $level |= $share->getParticipationLevel();
                }
            }
        }

        // Group target: mask to VOTE | CREATE so hidden inquiry bits
        // (comment, option) never leak out of the resolver, even if a
        // legacy policy or relation row stored 15.
        if ($targetType === Participation::TARGET_INQUIRY_GROUP) {
            return ParticipationLevel::maskForGroup($level);
        }

        return $level;
    }
    /**
     * Level contributed by the Participation policy alone.
     *
     *   everyone → policy_config.participation_level (default 15)
     *   lottery  → policy_config.participation_level iff the user is an
     *              *accepted* winner, else 0
     *   groups / users / none → 0 (relation rows carry the level)
     */
    private function resolvePolicyLevel(Participation $policy, string $userId, string $targetType): int
    {
        $config = $policy->getPolicyConfig() ?? [];

        switch ($policy->getPolicyType()) {
            case Participation::POLICY_EVERYONE:
                $default = $targetType === Participation::TARGET_INQUIRY_GROUP
                    ? ParticipationLevel::GROUP_MASK
                    : ParticipationLevel::ALL;
                return (int) ($config['participation_level'] ?? $default);

            case Participation::POLICY_LOTTERY:
                if ($userId === '') {
                    return 0;
                }
                $default = $targetType === Participation::TARGET_INQUIRY_GROUP
                    ? ParticipationLevel::GROUP_MASK
                    : ParticipationLevel::ALL;
                $level = (int) ($config['participation_level'] ?? $default);

                $selection = $this->lotterySelectionMapper->findByUserAndParticipation(
                    $userId,
                    $policy->getId(),
                );
                if ($selection === null) {
                    return 0;
                }
                if ($selection->isExpired()) {
                    return 0;
                }
                if ($selection->isPending() && $selection->getExpiresAt() < time()) {
                    return 0;
                }
                return $selection->isAccepted() ? $level : 0;

            case Participation::POLICY_USERS:
            case Participation::POLICY_GROUPS:
            case Participation::POLICY_NONE:
            default:
                return 0;
        }
    }

    /**
     * Aggregate permission bitmask for a user on a target.
     * Same signature as resolve(), but *does not* imply eligibility.
     */
    public function can(
        string $targetType,
        int $targetId,
        string $userId,
        int $flag,
        ?int $shareLevel = null,
    ): bool {
        return ($this->resolve($targetType, $targetId, $userId, $shareLevel) & $flag) === $flag;
    }

    public function canVote(string $targetType, int $targetId, string $userId): bool
    {
        return $this->can($targetType, $targetId, $userId, UserRelation::PARTICIPATION_VOTE);
    }

    public function canComment(string $targetType, int $targetId, string $userId): bool
    {
        return $this->can($targetType, $targetId, $userId, UserRelation::PARTICIPATION_COMMENT);
    }

    public function canAccessOptions(string $targetType, int $targetId, string $userId): bool
    {
        return $this->can($targetType, $targetId, $userId, UserRelation::PARTICIPATION_OPTION);
    }

    public function canCreate(string $targetType, int $targetId, string $userId): bool
    {
        return $this->can($targetType, $targetId, $userId, UserRelation::PARTICIPATION_CREATE);
    }

}
