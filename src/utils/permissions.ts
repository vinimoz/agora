// SPDX-FileCopyrightText: 2023 Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

import { useSessionStore } from '../stores/session.ts'
import { useInquiryGroupStore } from '../stores/inquiryGroup.ts'
import { useAppSettingsStore } from '../stores/appSettings.ts'
import { useParticipationStore } from '../stores/participation.ts'
import { isInquiryFinalStatus } from '../helpers/modules/InquiryHelper'
import type { ParticipationPolicy, ParticipationTargetType } from '../Types/participation.types.ts'
import type { Inquiry, InquiryGroup, Option, VisibilityType } from '../Types/index.ts'
import {
  PARTICIPATION_NONE,
  PARTICIPATION_VOTE,
  PARTICIPATION_COMMENT,
  PARTICIPATION_OPTION,
  PARTICIPATION_CREATE,
} from '../Types/participation.types.ts'
import { maskGroupLevel, maskPublicLevel } from '../Types/participation.types.ts'

/* ============================================================
 * VISIBILITY / STATUS
 * ============================================================
 *
 *   - configuration.visibility       ('private' | 'groups' | 'users' | 'participants' | 'everyone' | 'moderate')
 *   - configuration.visibilityGroups (string[]  — Nextcloud groups)
 *   - configuration.visibilityUsers  (string[]  — user IDs)
 * ============================================================ */

export enum PublicationStatusLevel {
  Draft = 'draft',
  Pending = 'pending',
  Published = 'published',
  Archived = 'archived',
  Deleted = 'deleted',
}

export enum InquiryFamily {
  Legislatif = 'legislative',
  Administratif = 'administrative',
  Collective = 'collective',
  Official = 'official',
}

export enum UserType {
  Guest = 'guest',
  User = 'user',
  Moderator = 'moderator',
  Official = 'official',
  Admin = 'admin',
  Owner = 'owner',
}

export enum ContentType {
  Inquiry = 'inquiry',
  Comment = 'comment',
  Support = 'support',
  Attachment = 'attachment',
  Share = 'share',
  InquiryGroup = 'inquiry_group',
  Option = 'option',
}

/* ============================================================
 * RIGHTS ()
 * ============================================================ */

export interface InquiryTypeRights {
  canEdit: boolean
  canDelete: boolean
  canCreate: boolean

  supportInquiry?: boolean
  supportFeature?: string | null
  commentInquiry?: boolean | null

  [key: string]: unknown
}

export interface ModeratorRights {
  changeInquiryStatus?: boolean
  deleteInquiry?: boolean
  archiveInquiry?: boolean
  transferInquiry?: boolean
  modifyInquiry?: boolean
  addShares?: boolean
  addSharesExternal?: boolean
  deanonymize?: boolean
  seeUsernames?: boolean
}

export interface OfficialRights {
  changeInquiryStatus?: boolean
  deleteInquiry?: boolean
  archiveInquiry?: boolean
  transferInquiry?: boolean
  modifyInquiry?: boolean
}

export const DefaultModeratorRights: ModeratorRights = {
  changeInquiryStatus: true,
  deleteInquiry: true,
  archiveInquiry: true,
  transferInquiry: true,
  modifyInquiry: true,
  addShares: true,
  addSharesExternal: false,
  deanonymize: false,
}

export const DefaultOfficialRights: OfficialRights = {
  changeInquiryStatus: false,
  deleteInquiry: false,
  archiveInquiry: false,
  transferInquiry: false,
  modifyInquiry: false,
}

export function getCurrentModeratorRights(): ModeratorRights | null {
  const sessionStore = useSessionStore()
  const appSettings = useAppSettingsStore()
  return sessionStore.currentUser?.id && sessionStore.currentUser.isModerator
    ? appSettings.moderatorRights
    : null
}

export function getCurrentOfficialRights(): OfficialRights | null {
  const sessionStore = useSessionStore()
  const appSettings = useAppSettingsStore()
  return sessionStore.currentUser?.id && sessionStore.currentUser.isOfficial
    ? appSettings.officialRights
    : null
}

/* ============================================================
 * PERMISSION CONTEXT
 * ============================================================ */

export interface PermissionContext {
  userType: UserType
  contentType: ContentType
  isOwner: boolean

  visibilityLevel: VisibilityType
  visibilityGroups: string[]
  visibilityUsers: string[]

  isLocked: boolean
  isExpired: boolean
  isDeleted: boolean
  isArchived: boolean
  isShared: boolean
  participationLevel: number

  moderationStatus?: string
  isFinalStatus?: boolean

  // Type / famille
  inquiryType?: string
  optionType?: string
  inquiryFamily?: InquiryFamily

  serverAllowsComment?: boolean
  serverCommentReason?: string | null
}

/* ============================================================
 * LOTTERY HELPERS
 * ============================================================ */

/**
 * Single entry from `ParticipationPolicy.policyConfig.lottery.selections`.
 */
type LotterySelectionStatus = 'pending' | 'accepted' | 'declined' | 'expired'

interface LotterySelection {
  selected_user_id: string
  status: LotterySelectionStatus
  expires_at?: number
}

interface LotteryPolicyConfig {
  selections?: LotterySelection[]
}

function getLotterySelections(policy?: ParticipationPolicy | null): LotterySelection[] {
  const lottery = policy?.policyConfig?.lottery as LotteryPolicyConfig | undefined
  return lottery?.selections ?? []
}

/* ============================================================
 * CONTEXT FACTORIES
 * ============================================================ */

function getCurrentUserType(): UserType {
  const sessionStore = useSessionStore()
  const currentUser = sessionStore.currentUser

  if (!currentUser?.id) return UserType.Guest
  if (currentUser.isAdmin) return UserType.Admin
  if (currentUser.isOwner) return UserType.Owner
  if (currentUser.isModerator) return UserType.Moderator
  if (currentUser.isOfficial) return UserType.Official

  return UserType.User
}

function isContentOwner(contentOwnerId: string): boolean {
  const sessionStore = useSessionStore()
  return sessionStore.currentUser?.id === contentOwnerId
}

export function createInquiryContext(
  inquiry: Inquiry,
  targetOverride?: {
    type: ParticipationTargetType
    id: number
  }
): PermissionContext | null {
  if (targetOverride?.type === 'inquiry_group') {
    const groupStore = useInquiryGroupStore()
    const group = groupStore.inquiryGroup // ← typed as InquiryGroup

    if (group.id === targetOverride.id) {
      return createInquiryGroupContext(group)
    }
  }

  if (!inquiry) return null

  if (!inquiry.owner || !inquiry.configuration || !inquiry.status) {
    console.warn('createInquiryContext: invalid inquiry', inquiry)
    return null
  }

  const appSettings = useAppSettingsStore()

  return {
    userType: getCurrentUserType(),
    contentType: ContentType.Inquiry,
    isOwner: isContentOwner(inquiry.owner.id),

    visibilityLevel: inquiry.configuration.visibility as VisibilityType,
    visibilityGroups: inquiry.configuration.visibilityGroups ?? [],
    visibilityUsers: inquiry.configuration.visibilityUsers ?? [],

    isLocked: inquiry.currentUserStatus?.isLocked ?? false,
    isExpired: inquiry.status.isExpired ?? false,
    isDeleted: (inquiry.status.deletionDate ?? 0) > 0,
    isArchived: inquiry.status.isArchived ?? false,
    isShared: inquiry.currentUserStatus?.isShared ?? false,
    participationLevel: inquiry.currentUserStatus?.participationLevel ?? 0,

    moderationStatus: inquiry.status.moderationStatus,
    isFinalStatus: isInquiryFinalStatus(inquiry, appSettings),

    inquiryType: inquiry.type,
    inquiryFamily: inquiry.family as InquiryFamily,

    // Server-resolved
    //
    serverAllowsComment: inquiry.permissions?.comment ?? false,
    serverCommentReason: inquiry.permissions?.commentReason ?? null,
  }
}

export function createOptionContext(
  option: Option,
  parentInquiry: Inquiry
): PermissionContext | null {
  const parentCtx = createInquiryContext(parentInquiry)
  if (!parentCtx) return null

  return {
    ...parentCtx,
    userType: getCurrentUserType(),
    contentType: ContentType.Option,
    isOwner: isContentOwner(option.owner.id),
    isLocked: false,
    isExpired: false,
    optionType: option.type,
    // supportFeature: option.configuration.supportFeature,
    // allowComment: option.configuration.allowComment,
    serverAllowsComment: option.permissions?.comment ?? false,
    serverCommentReason: option.permissions?.commentReason ?? null,
  }
}

export function createInquiryGroupContext(
  group: InquiryGroup | null | undefined
): PermissionContext | null {
  if (!group || !group.owner || !group.configuration || !group.status) return null
  return {
    userType: getCurrentUserType(),
    contentType: ContentType.InquiryGroup,
    isOwner: isContentOwner(group.owner.id),
    isShared: group.currentUserStatus?.isShared ?? false,
    participationLevel: group.currentUserStatus?.participationLevel ?? 0,

    visibilityLevel: group.configuration.visibility,
    visibilityGroups: group.configuration.visibilityGroups ?? [],
    visibilityUsers: group.configuration.visibilityUsers ?? [],

    isLocked: false,
    isExpired: group.expire ? group.expire * 1000 < Date.now() : false,
    isDeleted: (group.deleted ?? 0) > 0,
    isArchived: group.status.groupStatus === 'archived',
  }
}

/* ============================================================
 * VISIBILITY / ACCESS
 * ============================================================ */

function isParticipantOfInquiry(): boolean {
  const shareRights = getShareParticipationRights()
  if (shareRights !== null && shareRights.canParticipate) return true
  const policy = useParticipationStore().participation
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser

  if (!policy) return false
  if (!user?.id) return false

  switch (policy.policyType) {
    case 'everyone':
      return true
    case 'users': {
      const inList = (policy.policyConfig?.user_ids ?? []).includes(user.id)
      if (!inList) return false
      return resolveParticipationLevel(policy, user) !== PARTICIPATION_NONE
    }
    case 'groups': {
      const matched = (policy.policyConfig?.group_ids ?? []).some((g) =>
        (user.groups ?? []).includes(g)
      )
      if (!matched) return false
      return resolveParticipationLevel(policy, user) !== PARTICIPATION_NONE
    }
    case 'lottery': {
      const selections = getLotterySelections(policy)
      const sel = selections.find((s) => s.selected_user_id === user.id)
      if (!sel) return false
      if (sel.status === 'declined' || sel.status === 'expired') return false
      if (sel.expires_at && sel.expires_at < Date.now() / 1000) return false
      return sel.status === 'pending' || sel.status === 'accepted'
    }
    default:
      return false
  }
}

/**
 * visibilityLevel / visibilityGroups / visibilityUsers.
 */
function hasGroupAccess(ctx: PermissionContext): boolean {
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser

  // Admin and owner always have access — never let a malformed
  // visibility config lock them out of their own inquiry.
  if (ctx.userType === UserType.Admin || ctx.isOwner) return true

  switch (ctx.visibilityLevel) {
    case 'everyone':
      return true
    case 'private':
      return ctx.isOwner || ctx.isShared
    case 'groups': {
      if (!user?.id) return false
      const userGroups = user.groups ?? []
      return ctx.visibilityGroups.some((g) => userGroups.includes(g))
    }
    case 'users': {
      if (!user?.id) return false
      return ctx.visibilityUsers.includes(user.id)
    }
    case 'participants':
      return isParticipantOfInquiry()
    default:
      return false
  }
}

/* ============================================================
 * CONTENT BLOCKERS
 * ============================================================ */

function isContentBlocked(ctx: PermissionContext): boolean {
  return ctx.isArchived || ctx.isDeleted || ctx.isLocked || ctx.isExpired
}

function hasAcceptedModeration(ctx: PermissionContext): boolean {
  if (!ctx.moderationStatus) return true
  return ctx.moderationStatus === 'accepted'
}

/* ============================================================
 * VIEW
 * ============================================================ */

export function canView(ctx: PermissionContext): boolean {
  const appSettings = useAppSettingsStore()

  if (!ctx) return false

  if (ctx.userType === UserType.Admin) {
    return true
  }

  if (ctx.userType === UserType.Moderator) {
    return true
  }

  if (ctx.isDeleted) {
    return [UserType.Moderator, UserType.Admin, UserType.Owner].includes(ctx.userType)
  }

  if (ctx.isArchived) {
    return ctx.userType !== UserType.Guest
  }

  if (!hasGroupAccess(ctx)) return false

  if (ctx.userType === UserType.Guest) {
    return ctx.visibilityLevel === 'everyone' && appSettings.allowPublicAccess
  }

  return true
}

export function canViewToggle(ctx: PermissionContext): boolean {
  return [UserType.Admin, UserType.Owner, UserType.Moderator, UserType.User].includes(ctx.userType)
}

/* ============================================================
 * SUPPORT / COMMENT
 * ============================================================ */
export function canSupport(ctx: PermissionContext): boolean {
  const appSettings = useAppSettingsStore()

  if (isContentBlocked(ctx)) return false

  if (ctx.contentType === ContentType.Inquiry) {
    if (ctx.isFinalStatus) return false
    if (!hasAcceptedModeration(ctx)) return false
  }

  // Share context overrides the default access path
  const shareRights = getShareParticipationRights()
  if (shareRights !== null) {
    return shareRights.canVote
  }

  if (!hasGroupAccess(ctx)) return false

  if (ctx.userType === UserType.Guest) {
    return ctx.visibilityLevel === 'everyone' && appSettings.allowGuestSupport
  }

  return true
}

export function canComment(ctx: PermissionContext): boolean {
  // Backend is authoritative for the composed gate
  // (template ∧ column ∧ visibility ∧ participation).
  if (ctx.serverAllowsComment !== undefined) {
    return ctx.serverAllowsComment
  }

  // ── Fallback for legacy payloads without permissions.comment ──
  const appSettings = useAppSettingsStore()

  if (isContentBlocked(ctx)) return false

  if (ctx.contentType === ContentType.Inquiry) {
    if (ctx.isFinalStatus) return false
    if (!hasAcceptedModeration(ctx)) return false
  }

  if (ctx.contentType === ContentType.Inquiry || ctx.contentType === ContentType.Option) {
    if (!templateAllowsComment(ctx)) return false
  }

  const shareRights = getShareParticipationRights()
  if (shareRights !== null) return shareRights.canComment

  if (!hasGroupAccess(ctx)) return false

  if (ctx.userType === UserType.Guest) {
    return ctx.visibilityLevel === 'everyone' && appSettings.allowGuestComments
  }
  return true
}

/* ============================================================
 * EDIT / DELETE / ARCHIVE / RESTORE / TRANSFER / MODERATE
 * ============================================================ */

export function canEdit(ctx: PermissionContext): boolean {
  if (!ctx) return false

  if (ctx.isLocked || ctx.isArchived || ctx.isDeleted) return false
  if (ctx.contentType === ContentType.InquiryGroup) {
    if (ctx.isOwner || ctx.userType === UserType.Admin) return true
    return useSessionStore().currentUser.isGroupEditor === true
  }

  // --- Contenus classiques ---
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false

  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.modifyInquiry ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.modifyInquiry ?? false
  }
  return false
}

export function canDelete(ctx: PermissionContext): boolean {
  // --- InquiryGroup ---
  if (ctx.contentType === ContentType.InquiryGroup) {
    if (ctx.isDeleted) return false
    return ctx.isOwner || ctx.userType === UserType.Admin
  }

  // --- Contenus classiques ---
  if (ctx.isDeleted) return false
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false

  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.deleteInquiry ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.deleteInquiry ?? false
  }
  return false
}

export function canArchive(ctx: PermissionContext): boolean {
  // --- InquiryGroup ---
  if (ctx.contentType === ContentType.InquiryGroup) {
    if (ctx.isArchived || ctx.isDeleted) return false
    if (ctx.isOwner || ctx.userType === UserType.Admin) return true
    return useSessionStore().currentUser.isGroupEditor === true
  }

  // --- Contenus classiques ---
  if (ctx.isArchived || ctx.isDeleted) return false
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false

  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.archiveInquiry ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.archiveInquiry ?? false
  }
  return false
}

export function canRestore(ctx: PermissionContext): boolean {
  if (!(ctx.isArchived || ctx.isDeleted)) return false

  // --- InquiryGroup ---
  if (ctx.contentType === ContentType.InquiryGroup) {
    if (ctx.isOwner || ctx.userType === UserType.Admin) return true
    return useSessionStore().currentUser.isGroupEditor === true
  }

  // --- Contenus classiques ---
  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.archiveInquiry ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.archiveInquiry ?? false
  }
  return false
}

export function canTransfer(ctx: PermissionContext): boolean {
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false

  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.transferInquiry ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.transferInquiry ?? false
  }
  return false
}

export function canModerate(ctx: PermissionContext): boolean {
  if (ctx.userType === UserType.Admin) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.changeInquiryStatus ?? false
  }
  if (ctx.userType === UserType.Official) {
    return getCurrentOfficialRights()?.changeInquiryStatus ?? false
  }
  return false
}

export function canLock(ctx: PermissionContext): boolean {
  return [UserType.Moderator, UserType.Admin].includes(ctx.userType)
}

/* ============================================================
 * SHARE
 * ============================================================ */

export function canShare(ctx: PermissionContext): boolean {
  console.log(' CAN SHARE ', ctx)
  if (ctx.isArchived || ctx.isDeleted) return false

  console.log(' CAN SHARE ', 1)
  if (ctx.moderationStatus === 'pending' && ctx.userType !== UserType.Moderator) return false

  console.log(' CAN SHARE ', 2)
  if (ctx.userType === UserType.Admin || ctx.isOwner) {
    return true
  }
  console.log(' CAN SHARE ', 3)
  if (ctx.userType === UserType.Guest) return false

  console.log(' CAN SHARE ', 4)
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.addShares ?? true
  }
  console.log(' CAN SHARE ', 5)

  return false
}

export function canShareExternal(ctx: PermissionContext): boolean {
  if (!canShare(ctx)) return false
  if (ctx.userType === UserType.Admin) return true
  if (ctx.userType === UserType.Moderator) {
    return getCurrentModeratorRights()?.addSharesExternal ?? false
  }
  return false
}

/* ============================================================
 * RESOURCE / CREATE
 * ============================================================ */

export function canUseResource(ctx: PermissionContext): boolean {
  if (ctx.isArchived || ctx.isDeleted || ctx.isLocked) return false
  if (!hasAcceptedModeration(ctx)) return false
  if (!hasGroupAccess(ctx)) return false
  if (ctx.userType === UserType.Guest) return false
  return true
}

export function canCreate(ctx: PermissionContext): boolean {
  const appSettings = useAppSettingsStore()
  if (isContentBlocked(ctx)) return false
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false
  if (ctx.userType === UserType.Guest) {
    return appSettings.allowGuestCreation && ctx.visibilityLevel === 'everyone'
  }
  return hasGroupAccess(ctx)
}

/* ============================================================
 * MODERATION-AWARE ACTIONS
 * ============================================================ */

export function canEditResult(moderationStatus: string): boolean {
  return moderationStatus !== 'rejected' && moderationStatus !== 'pending'
}

export function canPerformActions(moderationStatus: string): {
  canUseResource: boolean
  canTransfer: boolean
  canDelete: boolean
  canArchive: boolean
} {
  const canPerform = moderationStatus !== 'rejected' && moderationStatus !== 'pending'
  return {
    canUseResource: canPerform,
    canTransfer: canPerform,
    canDelete: canPerform,
    canArchive: canPerform,
  }
}

export function accessFamilyMenu(selectedFamilyType: InquiryFamily): boolean {
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser
  if (!user?.id) return false

  switch (selectedFamilyType) {
    case InquiryFamily.Official:
      return user.isOfficial || user.isAdmin
    default:
      return true
  }
}

/* ============================================================
 * FAMILY / RESPONSE / TRANSFORMATION CREATION
 * ============================================================ */

export function canCreateOfficialResponse(ctx: PermissionContext): boolean {
  const sessionStore = useSessionStore()
  if (!sessionStore.currentUser.isOfficial) return false
  if (ctx.moderationStatus !== 'accepted') return false
  if (isContentBlocked(ctx)) return false
  return true
}

export function canCreateTransformation(ctx: PermissionContext): boolean {
  const sessionStore = useSessionStore()

  if (!canEdit(ctx) || ctx.moderationStatus !== 'accepted') return false
  if (sessionStore.currentUser.isOfficial) return true

  if (ctx.inquiryFamily) {
    switch (ctx.inquiryFamily) {
      case InquiryFamily.Collective:
        return sessionStore.currentUser.isGroupEditor
      default:
        return false
    }
  }
  return false
}

export function canCreateByFamily(ctx: PermissionContext): boolean {
  const sessionStore = useSessionStore()

  if (!canEdit(ctx) || ctx.moderationStatus !== 'accepted') return false

  if (ctx.inquiryFamily) {
    switch (ctx.inquiryFamily) {
      case InquiryFamily.Collective:
        return sessionStore.currentUser.isGroupEditor
      default:
        return false
    }
  }
  return false
}

/* ============================================================
 * INQUIRY GROUPS (gestion)
 * ============================================================ */

export function canViewInquiryGroup(ctx: PermissionContext): boolean {
  if (ctx.userType === UserType.Admin || ctx.userType === UserType.Moderator) return true
  if (hasGroupAccess(ctx)) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canCreateInquiryGroup(ctx: PermissionContext): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.userType === UserType.Guest) return false
  if (ctx.userType === UserType.Admin) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canCreateInquiryGroupInGeneral(): boolean {
  if (isContentBlocked(ctx)) return false
  const sessionStore = useSessionStore()
  return (
    sessionStore.currentUser.isGroupEditor === true || sessionStore.currentUser.isAdmin === true
  )
}

export function canModifyInquiryGroup(ctx: PermissionContext): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.isOwner || ctx.userType === UserType.Admin) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canDeleteInquiryGroup(ctx: PermissionContext): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.isOwner || ctx.userType === UserType.Admin) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canArchiveInquiryGroup(ctx: PermissionContext): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.isOwner || ctx.userType === UserType.Admin) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canAddInquiryToGroup(ctx: PermissionContext): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.userType === UserType.Admin) return true
  if (ctx.isOwner) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canRemoveInquiryFromGroup(ctx: PermissionContext): boolean {
  if (ctx.userType === UserType.Admin) return true
  if (ctx.isOwner) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canManageGroupMembers(ctx: PermissionContext): boolean {
  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  return useSessionStore().currentUser.isGroupEditor === true
}

export function canManageGroupPermissions(ctx: PermissionContext): boolean {
  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  return false
}

/* ============================================================
 * ============================================================ */
/**
 * Check if user can edit an option
 * @param context
 */
export function canEditOption(context: PermissionContext): boolean {
  // Only for options

  if (context.contentType !== ContentType.Option) {
    return false
  }

  // Content blocking check
  if (context.isLocked) {
    return false
  }

  // Only admin or owner can edit options
  if (context.userType === UserType.Admin || context.isOwner) {
    return true
  }

  return false
}

export function canDeleteOption(ctx: PermissionContext): boolean {
  if (ctx.contentType !== ContentType.Option) return false
  return canDelete(ctx)
}

export function canChangeStatus(ctx: PermissionContext): boolean {
  return ctx.userType === UserType.Admin || ctx.userType === UserType.Moderator || ctx.isOwner
}

export function canChangeOptionStatus(ctx: PermissionContext): boolean {
  if (ctx.contentType !== ContentType.Option) return false
  return canChangeStatus(ctx)
}

export function canCommentOption(ctx: PermissionContext): boolean {
  if (ctx.contentType !== ContentType.Option) return false
  return canComment(ctx)
}

export function canSupportOption(ctx: PermissionContext): boolean {
  if (ctx.contentType !== ContentType.Option) return false
  return canSupport(ctx)
}

export function canPerformOptionAction(ctx: PermissionContext, action: string): boolean {
  switch (action) {
    case 'edit':
      return canEditOption(ctx)
    case 'delete':
      return canDeleteOption(ctx)
    case 'changeStatus':
      return canChangeOptionStatus(ctx)
    case 'comment':
      return canCommentOption(ctx)
    case 'support':
      return canSupportOption(ctx)
    default:
      return false
  }
}

/* ============================================================
 * PARTICIPATION
 * ============================================================ */

/**
 *  CREATE is granted if ANY applicable source grants it —
 * participation policy (everyone/users/groups/lottery) OR the share mask.
 * Used by response/transformation creation; options use PARTICIPATION_OPTION.
 */
function hasCreateParticipation(ctx?: PermissionContext): boolean {
  if (ctx?.participationLevel !== undefined) {
    return (ctx.participationLevel & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
  }

  const shareRights = getShareParticipationRights()
  if (shareRights?.canCreate) return true

  const policy = useParticipationStore().participation
  if (!policy) return false
  const user = useSessionStore().currentUser
  if (!user?.id) return false
  return (resolveParticipationLevel(policy, user) & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
}

/**
 * Returns the effective participation bitmask for `user` under `policy`.
 *
 * - `everyone` / `lottery` → the policy's global `participation_level`
 *                           every gid the user belongs to; falls back to
 *                           the global level per group when unset
 * - `none` / unknown      → `PARTICIPATION_NONE`
 */
export function resolveParticipationLevel(
  policy: ParticipationPolicy | null | undefined,
  user: { id?: string; groups?: string[] } | null | undefined
): number {
  if (!policy || !user?.id) return PARTICIPATION_NONE
  const cfg = policy.policyConfig ?? {}

  switch (policy.policyType) {
    case 'everyone':
    case 'lottery':
      return Number(cfg.participation_level ?? 0)

    case 'users': {
      const uid = user.id
      const list = cfg.user_ids ?? []
      if (!list.includes(uid)) return PARTICIPATION_NONE
      const map = (cfg.user_levels ?? {}) as Record<string, number>
      const lvl = map[uid]
      return lvl !== undefined ? Number(lvl) : Number(cfg.participation_level ?? 0)
    }

    case 'groups': {
      const list = cfg.group_ids ?? []
      const userGroups = user.groups ?? []
      const matched = list.filter((g) => userGroups.includes(g))
      if (matched.length === 0) return PARTICIPATION_NONE
      const map = (cfg.group_levels ?? {}) as Record<string, number>
      return matched.reduce((acc, gid) => {
        const lvl = map[gid] !== undefined ? Number(map[gid]) : Number(cfg.participation_level ?? 0)
        return acc | lvl
      }, PARTICIPATION_NONE)
    }

    default:
      return PARTICIPATION_NONE
  }
}

/**
 * Whether the current user may participate at all under `policy`.
 *
 * A user is "in scope" when their uid/gid is listed (or the policy is
 * `everyone` / they're an accepted lottery winner), AND the effective
 * participation bitmask is non-zero. A policy that lists a user but grants
 * them `PARTICIPATION_NONE` (all checkboxes cleared) therefore denies participation —
 * which is the intent of the per-entity level editor.
 */
export function canParticipate(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (ctx.moderationStatus && ctx.moderationStatus !== 'accepted') return false
  if (!canView(ctx)) return false
  if (ctx.isLocked || ctx.isArchived || ctx.isDeleted) return false

  // Server-computed combined level: policy ∪ user-relation ∪ group-relation
  // ∪ share ∪ token. This is the single source of truth — mirrors
  // Inquiry::canParticipate($bit) which reads the same value.
  if (ctx.participationLevel !== undefined) {
    return ctx.participationLevel !== 0
  }

  // ── Legacy fallback for contexts without a server level (groups, old payloads) ──
  const shareRights = getShareParticipationRights()
  if (shareRights !== null && !shareRights.canParticipate) return false
  if (!policy) return canView(ctx)
  const user = useSessionStore().currentUser
  if (!user?.id) {
    if (shareRights !== null) return shareRights.canParticipate
    if (policy.policyType === 'everyone') {
      return resolveParticipationLevel(policy, { id: '__guest__' }) !== PARTICIPATION_NONE
    }
    return false
  }
  const inScope = (() => {
    switch (policy.policyType) {
      case 'none':
        return false
      case 'everyone':
        return true
      case 'users':
        return (policy.policyConfig?.user_ids ?? []).includes(user.id)
      case 'groups':
        return (policy.policyConfig?.group_ids ?? []).some((g) => (user.groups ?? []).includes(g))
      case 'lottery': {
        const sel = getLotterySelections(policy).find((s) => s.selected_user_id === user.id)
        if (!sel) return false
        if (sel.status === 'declined' || sel.status === 'expired') return false
        if (sel.expires_at && sel.expires_at < Date.now() / 1000) return false
        return true
      }
      default:
        return false
    }
  })()
  if (!inScope) return false
  return resolveParticipationLevel(policy, user) !== PARTICIPATION_NONE
}

/* ============================================================
 * INQUIRY GROUP — PARTICIPATION-BASED CREATION
 * ============================================================ */

/**
 * Check whether the current user has the PARTICIPATION_CREATE bit
 * on the given inquiry group (via its participation policy).
 *
 * Falls back to the legacy group-editor / admin check when no
 * participation policy is attached to the group.
 */
export function canCreateInquiryInGroup(
  group: InquiryGroup | null | undefined,
  policy?: ParticipationPolicy | null
): boolean {
  if (!group) return false
  const ctx = createInquiryGroupContext(group)
  if (!ctx) return false
  if (ctx.isArchived || ctx.isDeleted) return false
  if (ctx.userType === UserType.Admin || ctx.isOwner) return true
  if (useSessionStore().currentUser?.isGroupEditor) return true
  return canCreateInGroup(ctx, policy)
}

/**
 * Convenience wrapper: resolves the group's participation policy
 * from the participation store and delegates to `canCreateInquiryInGroup`.
 *
 * Use this in components when you don't already have the policy object.
 */

export function canCurrentUserCreateInGroup(group: InquiryGroup | null | undefined): boolean {
  if (!group) return false
  const store = useParticipationStore()
  const isCurrentTarget = store.target?.type === 'inquiry_group' && store.target.id === group.id
  return canCreateInquiryInGroup(group, isCurrentTarget ? store.participation : null)
}

/**
 * Participation rights granted by the current share context.
 *
 * Returns `null` when the user is **not** accessing content via a share
 * (regular authenticated access, owner, admin, moderator, …).
 *
 * Returns `{ canVote, canComment, canParticipate }` otherwise. Those flags
 * are derived from `share.participationLevel` when the backend does not
 * provide the boolean shortcuts directly.
 */

function getShareParticipationRights(): {
  canVote: boolean
  canComment: boolean
  canAccessOptions: boolean
  canCreate: boolean
  canParticipate: boolean
} | null {
  const sessionStore = useSessionStore()
  const share = sessionStore.share

  // Token-session path (unchanged)
  if (share?.deleted) {
    return {
      canVote: false,
      canComment: false,
      canAccessOptions: false,
      canCreate: false,
      canParticipate: false,
    }
  }
  if (!share || !share.type) return null

  const PUBLIC_SHARE_TYPES = ['public', 'email', 'contact', 'external']
  const isGuestShareContext = Boolean(sessionStore.token) || PUBLIC_SHARE_TYPES.includes(share.type)
  if (!isGuestShareContext) return null

  const level = Number(share.participationLevel ?? 0)

  const isPublic = share.type === 'public'
  const isGroupRecipient = share.type === 'group'
  const isInquiryGroupShare = !!share.groupId // object is an inquiry group

  let effectiveLevel = level
  if (isPublic) {
    effectiveLevel = maskPublicLevel(level)
  } else if (isGroupRecipient || isInquiryGroupShare) {
    effectiveLevel = maskGroupLevel(level)
  }
  return {
    canVote: share.canVote ?? (effectiveLevel & PARTICIPATION_VOTE) === PARTICIPATION_VOTE,
    canComment:
      share.canComment ?? (effectiveLevel & PARTICIPATION_COMMENT) === PARTICIPATION_COMMENT,
    canAccessOptions: (effectiveLevel & PARTICIPATION_OPTION) === PARTICIPATION_OPTION,
    canCreate: (effectiveLevel & PARTICIPATION_CREATE) === PARTICIPATION_CREATE,
    canParticipate: share.canParticipate ?? effectiveLevel !== PARTICIPATION_NONE,
  }
}

// ── Group-scoped participation helpers ──────────────────────────
// Group policies only carry VOTE and CREATE bits
// (see GROUP_PARTICIPATION_BITS in participation.types.ts).
// COMMENT and OPTION are inquiry-scope concepts and are not valid
// on a group policy — no helpers are provided for them here.

export function canVoteInGroup(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (ctx.contentType !== ContentType.InquiryGroup) return false
  return canVoteInInquiry(ctx, policy)
}

export function canCreateInGroup(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (ctx.contentType !== ContentType.InquiryGroup) return false
  if (!canView(ctx)) return false
  if (ctx.isLocked || ctx.isArchived || ctx.isDeleted) return false
  if (ctx.moderationStatus && ctx.moderationStatus !== 'accepted') return false
  const user = useSessionStore().currentUser
  if (!user?.id) return false
  console.log(' CAN CREATE IN GROUP STEP 2')
  if (ctx.participationLevel !== undefined) {
    return (maskGroupLevel(ctx.participationLevel) & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
  }
  const shareRights = getShareParticipationRights()
  if (shareRights?.canCreate) return true

  console.log(' CAN CREATE IN GROUP STEP 3 POLICY ', policy)
  if (!policy) return false
  console.log(
    ' RESOLVE PARTICIPATION LEVEL',
    (resolveParticipationLevel(policy, user) & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
  )
  return (resolveParticipationLevel(policy, user) & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
}

export function canVoteInInquiry(ctx, policy) {
  if (!canParticipateInInquiry(ctx, policy)) return false
  if (ctx.participationLevel !== undefined) {
    return (ctx.participationLevel & PARTICIPATION_VOTE) === PARTICIPATION_VOTE
  }
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser
  if (!user?.id) {
    const shareRights = getShareParticipationRights()
    return shareRights?.canVote ?? false
  }
  return (ctx.participationLevel & PARTICIPATION_VOTE) === PARTICIPATION_VOTE
}

export function canCommentInInquiry(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (isContentBlocked(ctx)) return false
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false
  // If the context carries the server-resolved answer, trust it.
  // The server already composed template ∧ column ∧ visibility ∧
  // participation; re-evaluating here risks drifting from the backend.
  if (ctx.serverAllowsComment !== undefined) {
    return ctx.serverAllowsComment
  }

  // Legacy fallback (unchanged shape)
  if (!templateAllowsComment(ctx)) return false
  if (!canParticipateInInquiry(ctx, policy)) return false

  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser

  if (!user?.id) {
    const shareRights = getShareParticipationRights()
    return shareRights?.canComment ?? false
  }
  return (resolveParticipationLevel(policy, user) & PARTICIPATION_COMMENT) === PARTICIPATION_COMMENT
}

export function canAccessOptionsInInquiry(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (!canParticipateInInquiry(ctx, policy)) return false
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser
  if (!user?.id) {
    const shareRights = getShareParticipationRights()
    return shareRights?.canAccessOptions ?? false
  }
  console.log(' CAN ACCESS OPTION ', ctx.participationLevel)
  return (ctx.participationLevel & PARTICIPATION_OPTION) === PARTICIPATION_OPTION
}

export function canCreateInInquiry(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (!canParticipateInInquiry(ctx, policy)) return false
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser
  if (!user?.id) {
    const shareRights = getShareParticipationRights()
    return shareRights?.canCreate ?? false
  }
  return (ctx.participationLevel & PARTICIPATION_CREATE) === PARTICIPATION_CREATE
}

export function canParticipateInInquiry(
  ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): boolean {
  if (!canView(ctx)) return false
  if (isContentBlocked(ctx)) return false
  if (ctx.isLocked || ctx.isArchived || ctx.isDeleted) return false
  if (ctx.moderationStatus === 'rejected' || ctx.moderationStatus === 'pending') return false
  console.log(' CAN PARTICIPATE IN INQUIRY CTX ', ctx)
  console.log(' CAN PARTICIPATE IN INQUIRY POLICY ', policy)
  return canParticipate(ctx, policy)
}

export function getParticipationStatus(
  _ctx: PermissionContext,
  policy?: ParticipationPolicy | null
): {
  canParticipate: boolean
  reason?: string
  status?: 'allowed' | 'denied' | 'pending' | 'selected'
} {
  if (!_ctx) {
    return { canParticipate: false, reason: 'No context', status: 'denied' }
  }
  if (!canView(_ctx)) {
    return { canParticipate: false, reason: 'Not visible', status: 'denied' }
  }
  const sessionStore = useSessionStore()
  const user = sessionStore.currentUser

  // Share gating first — gives the user a specific, actionable message
  const shareRights = getShareParticipationRights()
  if (shareRights !== null && !shareRights.canParticipate) {
    return {
      canParticipate: false,
      reason: 'Your share does not allow participation',
      status: 'denied',
    }
  }

  // Guest via share: the share's participationLevel governs
  if (!user?.id && shareRights !== null) {
    return shareRights.canParticipate
      ? { canParticipate: true, status: 'allowed' }
      : {
          canParticipate: false,
          reason: 'Your share does not allow participation',
          status: 'denied',
        }
  }

  // No policy → nothing restricts participation
  if (!policy) return { canParticipate: true, status: 'allowed' }

  // Guest without a share
  if (!user?.id) {
    if (policy.policyType === 'everyone') {
      const lvl = Number(policy.policyConfig?.participation_level ?? 15)
      return lvl !== PARTICIPATION_NONE
        ? { canParticipate: true, status: 'allowed' }
        : {
            canParticipate: false,
            reason: 'No participation rights assigned',
            status: 'denied',
          }
    }
    return {
      canParticipate: false,
      reason: 'Guests are not allowed to participate',
      status: 'denied',
    }
  }

  switch (policy.policyType) {
    case 'everyone': {
      const lvl = resolveParticipationLevel(policy, user)
      return lvl !== PARTICIPATION_NONE
        ? { canParticipate: true, status: 'allowed' }
        : {
            canParticipate: false,
            reason: 'No participation rights assigned',
            status: 'denied',
          }
    }

    case 'users': {
      const inList = (policy.policyConfig?.user_ids ?? []).includes(user.id)
      if (!inList) {
        return {
          canParticipate: false,
          reason: 'You are not in the allowed users list',
          status: 'denied',
        }
      }
      const lvl = resolveParticipationLevel(policy, user)
      return lvl !== PARTICIPATION_NONE
        ? { canParticipate: true, status: 'allowed' }
        : {
            canParticipate: false,
            reason: 'No participation rights assigned',
            status: 'denied',
          }
    }

    case 'groups': {
      const matched = (policy.policyConfig?.group_ids ?? []).some((g) =>
        (user.groups ?? []).includes(g)
      )
      if (!matched) {
        return {
          canParticipate: false,
          reason: 'You are not in any allowed group',
          status: 'denied',
        }
      }
      const lvl = resolveParticipationLevel(policy, user)
      return lvl !== PARTICIPATION_NONE
        ? { canParticipate: true, status: 'allowed' }
        : {
            canParticipate: false,
            reason: 'No participation rights assigned',
            status: 'denied',
          }
    }

    case 'lottery': {
      const selections = getLotterySelections(policy)
      const sel = selections.find((s) => s.selected_user_id === user.id)
      if (!sel) {
        return {
          canParticipate: false,
          reason: 'You were not selected in the lottery',
          status: 'denied',
        }
      }
      if (sel.expires_at && sel.expires_at < Date.now() / 1000) {
        return {
          canParticipate: false,
          reason: 'Your lottery selection has expired',
          status: 'denied',
        }
      }
      switch (sel.status) {
        case 'pending':
          return {
            canParticipate: true,
            reason: 'You have been selected but need to accept',
            status: 'pending',
          }
        case 'accepted': {
          const lvl = resolveParticipationLevel(policy, user)
          return lvl !== PARTICIPATION_NONE
            ? { canParticipate: true, status: 'allowed' }
            : {
                canParticipate: false,
                reason: 'No participation rights assigned',
                status: 'denied',
              }
        }
        case 'declined':
          return {
            canParticipate: false,
            reason: 'You declined the lottery selection',
            status: 'denied',
          }
        case 'expired':
          return {
            canParticipate: false,
            reason: 'Your lottery selection has expired',
            status: 'denied',
          }
        default:
          return {
            canParticipate: false,
            reason: 'Unknown lottery selection status',
            status: 'denied',
          }
      }
    }

    default:
      return {
        canParticipate: false,
        reason: 'Unknown participation policy type',
        status: 'denied',
      }
  }
}

/* ============================================================
 * RESPONSE / TRANSFORMATION FILTERING
 * ============================================================ */
function templateAllowsComment(ctx: PermissionContext): boolean {
  const appSettings = useAppSettingsStore()

  if (ctx.contentType === ContentType.Inquiry) {
    const key = ctx.inquiryType
    if (!key) return false
    const rights = appSettings.inquiryTypeRights?.[key]
    if (rights) return rights.commentInquiry !== false && rights.commentInquiry !== null
    const tabs = appSettings.inquiryTypeTab || []
    const cfg = tabs.find((t) => t.inquiry_type === key)

    return !!cfg && cfg.allow_comment !== null && cfg.allow_comment !== 0
  }

  if (ctx.contentType === ContentType.Option) {
    const key = ctx.optionType
    if (!key) return false
    const tabs = appSettings.inquiryOptionTypeTab || []
    const cfg = tabs.find((t) => t.option_type === key)
    return !!cfg && cfg.allow_comment !== null && cfg.allow_comment !== 0
  }

  // Groups are not template-gated for comments (not applicable)
  return false
}

export interface InquiryType {
  inquiry_type: string
  allowed_response?: string | string[]
  allowed_transformation?: string | string[]
}

function hasRequiredGroupForResponseType(responseType: string): boolean {
  const sessionStore = useSessionStore()
  if (!sessionStore.currentUser?.id) return false

  const requirements: Record<string, boolean> = {
    official: sessionStore.currentUser.isOfficial,
    collective: sessionStore.currentUser.isGroupEditor,
  }
  const req = requirements[responseType]
  return req === undefined ? true : req
}

function hasRequiredGroupForTransformationType(transformType: string): boolean {
  const sessionStore = useSessionStore()
  if (!sessionStore.currentUser?.id) return false

  const requirements: Record<string, boolean> = {
    official: sessionStore.currentUser.isOfficial,
    collective: sessionStore.currentUser.isGroupEditor,
  }
  const req = requirements[transformType]
  return req === undefined ? true : req
}

function parseAllowed(raw: string | string[] | undefined): string[] {
  if (!raw) return []
  if (typeof raw === 'string') {
    try {
      return JSON.parse(raw)
    } catch {
      return []
    }
  }
  return raw
}

export function canCreateResponseType(responseType: string, ctx: PermissionContext): boolean {
  if (ctx.moderationStatus !== 'accepted') return false
  if (isContentBlocked(ctx)) return false

  const sessionStore = useSessionStore()
  if (sessionStore.currentUser?.isOfficial) return true

  if (!hasRequiredGroupForResponseType(responseType)) return false
  return hasCreateParticipation(ctx)
}

export function canCreateTransformationType(
  transformType: string,
  ctx: PermissionContext
): boolean {
  if (ctx.moderationStatus !== 'accepted') return false
  if (isContentBlocked(ctx)) return false

  const sessionStore = useSessionStore()
  if (sessionStore.currentUser?.isOfficial) return true

  if (!hasRequiredGroupForTransformationType(transformType)) return false
  return hasCreateParticipation(ctx)
}

export function getAvailableResponseTypesWithPermissions(
  inquiryType: string,
  inquiryTypes: InquiryType[],
  ctx: PermissionContext
): InquiryType[] {
  const current = inquiryTypes.find((t) => t.inquiry_type === inquiryType)
  if (!current) return []
  const allowed = parseAllowed(current.allowed_response)
  return inquiryTypes.filter(
    (t) => allowed.includes(t.inquiry_type) && canCreateResponseType(t.inquiry_type, ctx)
  )
}

export function getAvailableTransformTypesWithPermissions(
  inquiryType: string,
  inquiryTypes: InquiryType[],
  ctx: PermissionContext
): InquiryType[] {
  const current = inquiryTypes.find((t) => t.inquiry_type === inquiryType)
  if (!current) return []
  const allowed = parseAllowed(current.allowed_transformation)
  return inquiryTypes.filter(
    (t) => allowed.includes(t.inquiry_type) && canCreateTransformationType(t.inquiry_type, ctx)
  )
}

export function shouldShowResponseActions(
  inquiryType: string,
  inquiryTypes: InquiryType[],
  ctx: PermissionContext
): boolean {
  return getAvailableResponseTypesWithPermissions(inquiryType, inquiryTypes, ctx).length > 0
}

export function shouldShowTransformationActions(
  inquiryType: string,
  inquiryTypes: InquiryType[],
  ctx: PermissionContext
): boolean {
  return getAvailableTransformTypesWithPermissions(inquiryType, inquiryTypes, ctx).length > 0
}

/* ============================================================
 * EDIT PERMISSIONS
 * ============================================================ */

export function getEditPermissions(ctx: PermissionContext): {
  canSupport: boolean
  canComment: boolean
} {
  const sessionStore = useSessionStore()
  const appSettings = sessionStore.appSettings

  const typeKey = ctx.contentType === ContentType.Inquiry ? ctx.inquiryType : ctx.optionType
  if (!typeKey) return { canSupport: false, canComment: false }

  const typeRights = appSettings.inquiryTypeRights?.[typeKey]
  if (ctx.contentType === ContentType.Inquiry && typeRights) {
    return {
      canSupport: typeRights.supportInquiry === true && typeRights.supportFeature !== 'none',

      canComment: typeRights.commentInquiry !== false && typeRights.commentInquiry !== null,
    }
  }

  if (ctx.contentType === ContentType.Inquiry) {
    const tabs = appSettings.inquiryTypeTab || []
    const cfg = tabs.find(
      (t) =>
        t.inquiry_type === typeKey ||
        (t as InquiryType & { inquiryType?: string }).inquiryType === typeKey
    )
    if (cfg) {
      return {
        canSupport:
          cfg.support_feature !== '' &&
          cfg.support_feature !== 'none' &&
          cfg.support_feature !== null,
        canComment: cfg.allow_comment !== null && cfg.allow_comment !== 0,
      }
    }
  } else if (ctx.contentType === ContentType.Option) {
    const tabs = appSettings.inquiryOptionTypeTab || []
    const cfg = tabs.find((t) => t.option_type === typeKey)
    if (cfg) {
      return {
        canSupport:
          cfg.support_feature !== '' &&
          cfg.support_feature !== 'none' &&
          cfg.support_feature !== null,
        canComment: cfg.allow_comment !== null && cfg.allow_comment !== 0,
      }
    }
  }
  return { canSupport: false, canComment: false }
}

export function canInquiryTypePerformAction(inquiryType: string, action: string): boolean {
  const sessionStore = useSessionStore()
  const typeRights = sessionStore.appSettings.inquiryTypeRights?.[inquiryType]
  return typeRights?.[action] === true
}

export function getCurrentUserGroups(): string[] {
  return useSessionStore().currentUser?.groups ?? []
}

/* ============================================================
 * EXPORT DEFAULT
 * ============================================================ */

export default {
  // Enums
  UserType,
  ContentType,
  InquiryFamily,
  PublicationStatusLevel,

  // Defaults
  DefaultModeratorRights,
  DefaultOfficialRights,

  // Context factories
  createInquiryContext,
  createOptionContext,
  createInquiryGroupContext,

  // Core permissions
  canView,
  canViewToggle,
  canEdit,
  canDelete,
  canArchive,
  canRestore,
  canTransfer,
  canModerate,
  canLock,
  canCreate,
  canShare,
  canShareExternal,
  canUseResource,
  canVoteInInquiry,
  canVoteInGroup,
  canCreateInGroup,
  canCommentInInquiry,
  canAccessOptionsInInquiry,
  canCreateInInquiry,
  resolveParticipationLevel,

  // Support / comment
  canSupport,
  canComment,

  // Groups
  canViewInquiryGroup,
  canCreateInquiryGroup,
  canCreateInquiryGroupInGeneral,
  canModifyInquiryGroup,
  canDeleteInquiryGroup,
  canArchiveInquiryGroup,
  canAddInquiryToGroup,
  canRemoveInquiryFromGroup,
  canManageGroupMembers,
  canManageGroupPermissions,

  // Options
  canEditOption,
  canDeleteOption,
  canChangeStatus,
  canChangeOptionStatus,
  canCommentOption,
  canSupportOption,
  canPerformOptionAction,

  // Participation
  canParticipate,
  canParticipateInInquiry,
  getParticipationStatus,
  canCreateInquiryInGroup,
  canCurrentUserCreateInGroup,

  // Moderation
  canEditResult,
  canPerformActions,
  accessFamilyMenu,

  // Family / response
  canCreateOfficialResponse,
  canCreateTransformation,
  canCreateByFamily,
  canCreateResponseType,
  canCreateTransformationType,
  shouldShowResponseActions,
  shouldShowTransformationActions,
  getAvailableResponseTypesWithPermissions,
  getAvailableTransformTypesWithPermissions,

  // Helpers
  getEditPermissions,
  getCurrentUserGroups,
  getCurrentModeratorRights,
  getCurrentOfficialRights,
  getShareParticipationRights,
  canInquiryTypePerformAction,
}
