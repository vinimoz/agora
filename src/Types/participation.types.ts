/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { VisibilityType } from './inquiry.types.ts'

export type ParticipationPolicyType = 'none' | 'everyone' | 'users' | 'groups' | 'lottery'

export type ParticipationTargetType = 'inquiry' | 'option' | 'inquiry_group' | 'engine'

export type LotteryMode = 'users' | 'groups'

export type LotteryMethod = 'random' | 'weighted' | 'stratified'

// OCA\Agora\Db\Inquiry::ALLOWED_PARTICIPATION_BY_VISIBILITY
export const ALLOWED_PARTICIPATION: Record<VisibilityType, ParticipationPolicyType[]> = {
  private: ['none'],
  groups: ['groups', 'users', 'lottery', 'none'],
  users: ['none', 'users', 'lottery'],
  participants: ['none', 'everyone', 'users', 'groups', 'lottery'],
  everyone: ['none', 'everyone', 'groups', 'users', 'lottery'],
}
// ── Canonical participation bitmask (single source of truth) ──
export const PARTICIPATION_NONE = 0
export const PARTICIPATION_VOTE = 1
export const PARTICIPATION_COMMENT = 2
export const PARTICIPATION_OPTION = 4
export const PARTICIPATION_CREATE = 8
export const PARTICIPATION_ALL = 15

// Convenience composites
export const PARTICIPATION_BOTH = PARTICIPATION_VOTE | PARTICIPATION_COMMENT // 3

// Group / public-share restricted bits (Vote + Create only)
export const GROUP_PARTICIPATION_BITS = PARTICIPATION_VOTE | PARTICIPATION_CREATE // 9
export const maskGroupLevel = (n: number): number => n & GROUP_PARTICIPATION_BITS

// Public-share restricted bits (same as group restriction)
export const PUBLIC_PARTICIPATION_BITS = GROUP_PARTICIPATION_BITS
export const maskPublicLevel = (n: number): number => n & PUBLIC_PARTICIPATION_BITS

// Bit descriptor list for UI iteration
export const PARTICIPATION_BITS = [
  { bit: PARTICIPATION_VOTE, label: 'Vote' },
  { bit: PARTICIPATION_COMMENT, label: 'Comment' },
  { bit: PARTICIPATION_OPTION, label: 'Add options' },
  { bit: PARTICIPATION_CREATE, label: 'Create' },
] as const

export const GROUP_PARTICIPATION_BITS_LIST = [
  { bit: PARTICIPATION_VOTE, label: 'Vote' },
  { bit: PARTICIPATION_CREATE, label: 'Create' },
] as const

// ── Lottery sub-shapes (mirror LotteryRun / LotterySelection jsonSerialize) ──

export interface LotterySelectionDto {
  id: number
  run_id: number
  participation_id: number
  selected_user_id: string
  rank: number
  status: 'pending' | 'accepted' | 'declined' | 'expired'
  selected_at: number
  accepted_at?: number | null
  expires_at?: number | null
}

export interface LotteryRunDto {
  id: number
  participation_id: number
  seed: string | number | null
  status: 'pending' | 'running' | 'completed' | 'validated' | 'failed' | 'cancelled'
  is_validated: boolean
  pool_size: number
  selection_count: number
  created_at: number
  completed_at?: number | null
  metadata?: Record<string, unknown>
  result_summary?: Record<string, unknown> | null
}

export interface LotteryConfigDto {
  status: LotteryRunDto['status'] | 'not_run'
  is_validated: boolean
  run?: LotteryRunDto
  selections?: LotterySelectionDto[]
  pool_size?: number
  selection_count?: number
}

/**
 * Participation policy as returned by
 * ParticipationAPI.getParticipation() (relations hydrated).
 *
 * NOTE: setParticipation() returns only the persisted row; per-entity
 * on that response. Re-fetch via getParticipation if you need them.
 */
export interface ParticipationPolicy {
  id: number
  targetType: ParticipationTargetType
  targetId: number
  policyType: ParticipationPolicyType
  policyConfig: {
    // Lottery
    mode?: LotteryMode
    count?: number
    seed?: string | number | null
    method?: LotteryMethod

    // Global level (everyone / lottery)
    participation_level?: number

    // Users / groups policy target lists
    user_ids?: string[]
    group_ids?: string[]

    user_levels?: Record<string, number>
    group_levels?: Record<string, number>

    // Lottery run / selection info (read side, hydrated)
    lottery?: LotteryConfigDto

    // Source lists that may be sent during save
    source_groups?: string[]
    source_users?: string[]

    [key: string]: unknown
  }
  createdAt: number
  updatedAt: number
  createdBy: string | null
}
