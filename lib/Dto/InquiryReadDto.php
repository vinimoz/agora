<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Agora\Dto;

use JsonSerializable;
use OCA\Agora\Db\Inquiry;
use OCA\Agora\Db\Participation;
use OCA\Agora\Db\ParticipationLevel;
use OCA\Agora\Db\UserRelation;
use OCA\Agora\Service\ParticipationResolver;

class InquiryReadDto implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $title,
        public string $visibility,
        public array $effectivePermissions = [],
        public ?array $participationPolicies = null,
        public bool $isShared = false,
        public array $shares = [],
        public ?array $lottery = null,
    ) {
    }

    public static function fromInquiry(
        Inquiry $inquiry,
        ParticipationResolver $resolver,
        ?string $userId,
        bool $isSystemModerator = false,
        bool $isSystemAdmin = false,
    ): self {
        $isOwner = $inquiry->getIsInquiryOwner();

        $level = ($userId === null || $inquiry->getId() === null)
            ? 0
            : $resolver->resolve(UserRelation::TARGET_INQUIRY, $inquiry->getId(), $userId);

        if ($isOwner) {
            $level = ParticipationLevel::ALL;
        }

        $perms = [
            'level'            => $level,
            'canVote'          => (bool) ($level & ParticipationLevel::VOTE),
            'canComment'       => (bool) ($level & ParticipationLevel::COMMENT),
            'canAccessOptions' => (bool) ($level & ParticipationLevel::OPTION),
            'canCreate'        => (bool) ($level & ParticipationLevel::CREATE),
            'isOwner'          => $isOwner,
            'isModerator'      => $isSystemModerator,
            'isAdmin'          => $isSystemAdmin,
        ];

        // Only expose configuration to people allowed to change it.
        $policies = null;
        if ($inquiry->getIsAllowed(Inquiry::PERMISSION_INQUIRY_EDIT)) {
            $policies = self::serializePolicies($inquiry);
        }

        return new self(
            id: $inquiry->getId(),
            title: $inquiry->getTitle(),
            visibility: $inquiry->getVisibility(),
            effectivePermissions: $perms,
            participationPolicies: $policies,
        );
    }

    private static function serializePolicies(Inquiry $inquiry): array
    {
        $policy = $inquiry->getParticipationPolicy();
        if ($policy === null) {
            return [];
        }

        $type   = $policy->getPolicyType();
        $config = $policy->getPolicyConfig();

        // Levels are resolver internals, not configuration.

        if ($type === Participation::POLICY_NONE) {
            return ['policyType' => $type];
        }

        return [
            'policyType' => $type,
            'config'     => $config,
        ];
    }

    public function jsonSerialize(): array
    {
        return [
            'id'                    => $this->id,
            'title'                 => $this->title,
            'visibility'            => $this->visibility,
            'effectivePermissions'  => $this->effectivePermissions,
            'participationPolicies' => $this->participationPolicies,
            'isShared'              => $this->isShared,
            'shares'                => $this->shares,
            'lottery'               => $this->lottery,
        ];
    }
}
