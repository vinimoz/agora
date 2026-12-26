<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Db;

/**
 * Participation bitmask vocabulary.
 *
 * The constants describe *what a participation level may do*. They are
 * independent of where the level is stored — the level itself lives on
 * UserRelation, GroupRelation, or Share, never on Inquiry.
 *
 * Any combination of the four action bits is valid: VOTE(1), COMMENT(2),
 * OPTION(4), CREATE(8). Values 0..15 are accepted; 0 means "none".
 */
final class ParticipationLevel
{
    public const NONE         = 0;
    public const VOTE         = 1;
    public const COMMENT      = 2;
    public const VOTE_COMMENT = 3;
    public const OPTION       = 4;
    public const CREATE       = 8;

    public const ALL = 15;

    public const GROUP_MASK = self::VOTE | self::CREATE;

    public const MASK =
        self::VOTE
        | self::COMMENT
        | self::OPTION
        | self::CREATE;

    /** Every non-empty combination (1..15). Useful for docs/tests. */
    public const RANGE = [
        1, 2, 3, 4, 5, 6, 7, 8,
        9, 10, 11, 12, 13, 14, 15,
    ];

    /** Named presets (documentation only — not an allow-list). */
    public const LEVELS = [
        self::NONE,
        self::VOTE,
        self::COMMENT,
        self::VOTE_COMMENT,
        self::OPTION,
        self::CREATE,
        self::ALL,
    ];

    /** True for any bitmask 0..15 (no bits outside MASK). */
    public static function isValid(int $level): bool
    {
        return $level >= 0 && ($level & ~self::MASK) === 0;
    }

    /** Human-readable labels for any bitmask (empty for NONE). */
    public static function describe(int $level): array
    {
        $labels = [];
        if ($level & self::VOTE) {
            $labels[] = 'vote';
        }
        if ($level & self::COMMENT) {
            $labels[] = 'comment';
        }
        if ($level & self::OPTION) {
            $labels[] = 'add_option';
        }
        if ($level & self::CREATE) {
            $labels[] = 'create';
        }
        return $labels;
    }
    public static function maskForGroup(int $level): int
    {
        return $level & self::GROUP_MASK;
    }
}
