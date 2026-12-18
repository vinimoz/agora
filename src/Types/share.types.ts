/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { User } from './user.types'
import {
  PARTICIPATION_NONE,
  PARTICIPATION_VOTE,
  PARTICIPATION_COMMENT,
  PARTICIPATION_BOTH,
  PARTICIPATION_OPTION,
  PARTICIPATION_CREATE,
  PARTICIPATION_ALL,
} from './participation.types'

/**
 * @deprecated Use PARTICIPATION_* constants from './participation.types'.
 * Kept as a compatibility shim for existing `PARTICIPATION.VOTE` references.
 */
export const PARTICIPATION = {
  NONE: PARTICIPATION_NONE,
  VOTE: PARTICIPATION_VOTE,
  COMMENT: PARTICIPATION_COMMENT,
  BOTH: PARTICIPATION_BOTH,
  OPTION: PARTICIPATION_OPTION,
  CREATE: PARTICIPATION_CREATE,
  ALL: PARTICIPATION_ALL,
} as const

export type ShareType =
  | 'email'
  | 'external'
  | 'contact'
  | 'user'
  | 'group'
  | 'admin'
  | 'public'
  | 'circle'
  | 'contactGroup'

export type PublicInquiryEmailConditions = 'mandatory' | 'optional' | 'disabled'

export type SharePurpose = 'inquiry' | 'inquiryGroup'

export type ShareParticipationLevel = number

export type Share = {
  displayName: string
  id: string
  invitationSent: boolean
  locked: boolean
  inquiryId: number | null
  groupId: number | null
  token: string
  type: ShareType
  emailAddress: string
  userId: string
  publicInquiryEmail: PublicInquiryEmailConditions
  user: User
  reminderSent: boolean
  participationLevel: ShareParticipationLevel
  canVote: boolean
  canComment: boolean
  canParticipate: boolean
  label: string
  URL: string
  supported: boolean
  deleted: boolean
}

export type Shares = { shares: Share[] }
