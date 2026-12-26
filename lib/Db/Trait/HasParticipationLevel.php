<?php

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Agora\Db\Trait;

use OCA\Agora\Db\ParticipationLevel;

trait HasParticipationLevel
{
    // ── Legacy aliases ─────────────────────────────────────────────
    public const PARTICIPATION_NONE         = ParticipationLevel::NONE;
    public const PARTICIPATION_VOTE         = ParticipationLevel::VOTE;
    public const PARTICIPATION_COMMENT      = ParticipationLevel::COMMENT;
    public const PARTICIPATION_VOTE_COMMENT = ParticipationLevel::VOTE_COMMENT;
    public const PARTICIPATION_OPTION       = ParticipationLevel::OPTION;
    public const PARTICIPATION_CREATE       = ParticipationLevel::CREATE;
    public const PARTICIPATION_ALL          = ParticipationLevel::ALL;
    public const PARTICIPATION_MASK         = ParticipationLevel::MASK;
    public const PARTICIPATION_LEVELS       = ParticipationLevel::LEVELS;

    abstract public function getParticipationLevel(): int;
    abstract public function setParticipationLevel(int $level): void;

    /** Override in Share to honour deleted/locked */
    protected function isParticipationBlocked(): bool
    {
        return false;
    }

    public function canVote(): bool
    {
        if ($this->isParticipationBlocked()) {
            return false;
        }
        return ($this->getParticipationLevel() & self::PARTICIPATION_VOTE) === self::PARTICIPATION_VOTE;
    }

    public function canComment(): bool
    {
        if ($this->isParticipationBlocked()) {
            return false;
        }
        return ($this->getParticipationLevel() & self::PARTICIPATION_COMMENT) === self::PARTICIPATION_COMMENT;
    }

    public function canParticipate(): bool
    {
        return $this->canVote() || $this->canComment();
    }

    protected function validateParticipationLevel(int $level): void
    {
        if (!ParticipationLevel::isValid($level)) {
            throw new \InvalidArgumentException("Invalid participation level: $level");
        }
    }
}
