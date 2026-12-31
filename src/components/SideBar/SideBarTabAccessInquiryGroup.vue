<!--
	- SPDX-FileCopyrightText: 2025 Nextcloud contributors
	- SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { t, n } from '@nextcloud/l10n'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { useSharesStore } from '../../stores/shares.ts'
import { useInquiryGroupStore } from '../../stores/inquiryGroup.ts'
import UserSearch from '../User/UserSearch.vue'
import { SEARCH_TYPE_GROUPS, SEARCH_TYPE_USERS } from '../../Types/index.ts'
import type { VisibilityType } from '../../Types/inquiry.types.ts'
import ShareListInquiryGroup from '../Shares/SharesListInquiryGroup.vue'
import SharesListLocked from '../Shares/SharesListLocked.vue'
import { useParticipationStore } from '../../stores/participation.ts'
import { ALLOWED_PARTICIPATION } from '../../Types/participation.types.ts'

// ============================================================
import {
  PARTICIPATION_VOTE,
  PARTICIPATION_CREATE,
  PARTICIPATION_ALL,
  PARTICIPATION_NONE,
  GROUP_PARTICIPATION_BITS,
  maskGroupLevel,
  PARTICIPATION_BITS,
  GROUP_PARTICIPATION_BITS_LIST,
} from '../../Types/participation.types.ts'

import type {
  ParticipationPolicyType,
  ParticipationTargetType,
  LotteryMode,
  LotteryMethod,
} from '../../Types/participation.types.ts'

// was:
// const participationLevelOptions = [
//   { value: PARTICIPATION_VOTE, label: 'Vote' },
//   { value: PARTICIPATION_CREATE, label: 'Create' },
// ] as const

const participationLevelOptions = GROUP_PARTICIPATION_BITS_LIST.map((b) => ({
  value: b.bit,
  label: b.label,
}))

// ============================================================
// TYPES
// ============================================================
type SearchItem = {
  id?: string
  uid?: string
  userId?: string
  groupId?: string
  value?: string
}

/** Local UI shape (kept separate from backend policyConfig shape). */
interface ParticipationConfig {
  selection_size: number
  source_groups: string[]
  method: LotteryMethod
  mode: LotteryMode
  user_ids: string[]
  group_ids: string[]
  participation_level: number
  user_levels: Record<string, number>
  group_levels: Record<string, number>
}

// ============================================================
// STORE SETUP
// ============================================================
const inquiryGroupStore = useInquiryGroupStore()
const sharesStore = useSharesStore()
const participationStore = useParticipationStore()

// ============================================================
// COMPUTED - Direct store access
// ============================================================
const canEdit = computed(() => inquiryGroupStore.permissions.edit)
const isSaving = computed(() => inquiryGroupStore.updating)

const participationTargetType = computed((): ParticipationTargetType => 'inquiry_group')
const participationTargetId = computed(() => inquiryGroupStore.id)

const loading = computed(() => participationStore.loading)

// ============================================================
// LOCAL STATE
// ============================================================
const lotteryStatus = ref<{
  status: 'not_run' | 'running' | 'completed' | 'validated' | 'failed' | 'cancelled'
  run?: any
  is_validated: boolean
  pool_size?: number
  selections?: any[]
} | null>(null)

const isLotteryRunning = ref(false)
const showLotteryResults = ref(false)
const showPoolInfo = ref(false)
const poolInfo = ref<Array<{ id: string; displayName: string }>>([])
const showLotteryConfig = ref(false)

const showLotteryConfirm = ref(false)
const pendingLotteryRun = ref<(() => Promise<void>) | null>(null)
const confirmMessage = ref('')
const localSelectionSize = ref(10)

const localParticipationType = ref<ParticipationPolicyType>('none')
const localParticipationConfig = ref<ParticipationConfig>({
  selection_size: 10,
  source_groups: [],
  method: 'random',
  mode: 'groups',
  user_ids: [],
  group_ids: [],
  participation_level: maskGroupLevel(PARTICIPATION_NONE),
  user_levels: {},
  group_levels: {},
})

// ── Global participation level (bitmask) ────────────────────
const participationLevel = computed(() =>
  maskGroupLevel(localParticipationConfig.value.participation_level)
)

const hasParticipationLevel = (bit: number): boolean =>
  GROUP_PARTICIPATION_BITS_LIST.some((b) => b.bit === bit) &&
  (participationLevel.value & bit) === bit

const toggleParticipationLevel = (bit: number) => {
  if (!canEdit.value) return
  if (!GROUP_PARTICIPATION_BITS_LIST.some((b) => b.bit === bit)) return
  const current = participationLevel.value
  const next = maskGroupLevel((current & bit) === bit ? current & ~bit : current | bit)
  handleParticipationConfigChange('participation_level', next)
}

const setAllParticipationLevels = (enabled: boolean) => {
  if (!canEdit.value) return
  handleParticipationConfigChange(
    'participation_level',
    enabled ? maskGroupLevel(PARTICIPATION_ALL) : PARTICIPATION_NONE
  )
}

// ── Per-entity participation level helpers (users / groups) ──
const getUserLevel = (uid: string): number =>
  maskGroupLevel(
    localParticipationConfig.value.user_levels[uid] ??
      localParticipationConfig.value.participation_level
  )

const getGroupLevel = (gid: string): number =>
  maskGroupLevel(
    localParticipationConfig.value.group_levels[gid] ??
      localParticipationConfig.value.participation_level
  )

const hasEntityLevel = (level: number, bit: number): boolean => (level & bit) === bit

const toggleUserLevel = (uid: string, bit: number) => {
  if (!canEdit.value) return
  if (!GROUP_PARTICIPATION_BITS_LIST.some((b) => b.bit === bit)) return
  const current = getUserLevel(uid)
  const next = maskGroupLevel(hasEntityLevel(current, bit) ? current & ~bit : current | bit)
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    user_levels: { ...localParticipationConfig.value.user_levels, [uid]: next },
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const toggleGroupLevel = (gid: string, bit: number) => {
  if (!canEdit.value) return
  if (!GROUP_PARTICIPATION_BITS_LIST.some((b) => b.bit === bit)) return
  const current = getGroupLevel(gid)
  const next = maskGroupLevel(hasEntityLevel(current, bit) ? current & ~bit : current | bit)
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    group_levels: { ...localParticipationConfig.value.group_levels, [gid]: next },
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const bulkSetUserLevels = (level: number) => {
  if (!canEdit.value) return
  const masked = maskGroupLevel(level)
  const next: Record<string, number> = {}
  for (const uid of localParticipationConfig.value.user_ids) next[uid] = masked
  localParticipationConfig.value = { ...localParticipationConfig.value, user_levels: next }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const bulkSetGroupLevels = (level: number) => {
  if (!canEdit.value) return
  const masked = maskGroupLevel(level)
  const next: Record<string, number> = {}
  for (const gid of localParticipationConfig.value.group_ids) next[gid] = masked
  localParticipationConfig.value = { ...localParticipationConfig.value, group_levels: next }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

// ============================================================
// VISIBILITY OPTIONS
// ============================================================
const visibilityOptions = ['everyone', 'groups', 'users', 'private']

const visibilityOptionLabels: Record<string, string> = {
  everyone: t('agora', 'Everyone'),
  users: t('agora', 'Specific Users'),
  groups: t('agora', 'Specific Groups'),
  private: t('agora', 'Private'),
}

// Publication status options
const groupStatusOptions = ['draft', 'active', 'archived', 'closed']

const groupStatusLabels: Record<string, string> = {
  draft: t('agora', 'Draft'),
  active: t('agora', 'Active'),
  archived: t('agora', 'Archived'),
  closed: t('agora', 'Closed'),
}

const selectedGroupStatus = computed({
  get: () => inquiryGroupStore.status.groupStatus || 'draft',
  set: async (val: string) => {
    if (!canEdit.value) return
    try {
      await inquiryGroupStore.update({ groupStatus: val as any })
      showSuccess(t('agora', 'Group status updated'))
    } catch (error) {
      showError(t('agora', 'Failed to update status', error))
    }
  },
})

// ============================================================
// VISIBILITY
// ============================================================
const selectedVisibility = computed({
  get: () => inquiryGroupStore.configuration?.visibility || 'private',
  set: async (val: VisibilityType) => {
    if (!canEdit.value) return
    try {
      await inquiryGroupStore.updateConfiguration({ visibility: val })
      showSuccess(t('agora', 'Visibility updated'))
    } catch (e) {
      showError(t('agora', 'Failed to update visibility'))
    }
  },
})

const extractIds = (items: Array<string | SearchItem>): string[] =>
  !items || !Array.isArray(items)
    ? []
    : (items
        .map((it) =>
          typeof it === 'string'
            ? it
            : it.id || it.userId || it.groupId || it.uid || it.value || null
        )
        .filter(Boolean) as string[])

const visibilityGroups = computed({
  get: () => {
    const groups = inquiryGroupStore.configuration?.visibilityGroups || []
    return groups.map((id: string) => ({
      id,
      displayName: id,
      groupId: id,
      type: 'group',
    }))
  },
  set: async (selected: Array<any>) => {
    if (!canEdit.value) return
    const ids = extractIds(selected)
    inquiryGroupStore.configuration.visibilityGroups = ids
    await inquiryGroupStore.updateConfiguration({ visibilityGroups: ids })
  },
})

const visibilityUsers = computed({
  get: () => {
    const users = inquiryGroupStore.configuration?.visibilityUsers || []
    return users.map((id: string) => ({
      id,
      displayName: id,
      userId: id,
      type: 'user',
    }))
  },
  set: async (selected: Array<any>) => {
    if (!canEdit.value) return
    const ids = extractIds(selected)
    inquiryGroupStore.configuration.visibilityUsers = ids
    await inquiryGroupStore.updateConfiguration({ visibilityUsers: ids })
  },
})

// ============================================================
// PARTICIPATION
// ============================================================
const participationType = computed({
  get: () => localParticipationType.value,
  set: (value: ParticipationPolicyType) => {
    if (!canEdit.value) return
    localParticipationType.value = value
    if (value !== 'lottery') {
      saveParticipationPolicy(value, localParticipationConfig.value)
    }
  },
})

const participationConfig = computed({
  get: () => localParticipationConfig.value,
  set: (config: ParticipationConfig) => {
    if (!canEdit.value) return
    localParticipationConfig.value = config
    if (localParticipationType.value !== 'lottery') {
      saveParticipationPolicy(localParticipationType.value, config)
    }
  },
})

// Map local UI shape ↔ backend policyConfig shape
const toBackendConfig = (c: ParticipationConfig): Record<string, unknown> => {
  const base: Record<string, unknown> = {
    mode: c.mode,
    count: c.selection_size,
    method: c.method,
    source_groups: c.source_groups,
    user_ids: c.user_ids,
    group_ids: c.group_ids,
    participation_level: maskGroupLevel(c.participation_level),
  }
  if (Object.keys(c.user_levels).length > 0) {
    base.user_levels = Object.fromEntries(
      Object.entries(c.user_levels).map(([k, v]) => [k, maskGroupLevel(v)])
    )
  }
  if (Object.keys(c.group_levels).length > 0) {
    base.group_levels = Object.fromEntries(
      Object.entries(c.group_levels).map(([k, v]) => [k, maskGroupLevel(v)])
    )
  }
  return base
}

const fromBackendConfig = (raw: Record<string, unknown> | undefined): ParticipationConfig => {
  const r = raw ?? {}
  const rawLevel = Number(r.participation_level ?? r.participationLevel ?? PARTICIPATION_NONE)
  const level = Number.isNaN(rawLevel)
    ? maskGroupLevel(PARTICIPATION_NONE)
    : maskGroupLevel(Math.max(0, Math.min(PARTICIPATION_NONE, rawLevel)))

  const toLevelMap = (v: unknown): Record<string, number> => {
    if (!v || typeof v !== 'object') return {}
    const out: Record<string, number> = {}
    for (const [k, val] of Object.entries(v as Record<string, unknown>)) {
      const n = Number(val)
      if (!Number.isNaN(n)) {
        out[k] = maskGroupLevel(Math.max(0, Math.min(PARTICIPATION_ALL, n)))
      }
    }
    return out
  }

  return {
    selection_size: Number(r.count ?? r.selection_size ?? 10),
    source_groups: (r.source_groups as string[]) ?? [],
    method: ((r.method as string) ?? 'random') as LotteryMethod,
    mode: ((r.mode as string) ?? 'groups') as LotteryMode,
    user_ids: (r.user_ids as string[]) ?? [],
    group_ids: (r.group_ids as string[]) ?? [],
    participation_level: level,
    user_levels: toLevelMap(r.user_levels),
    group_levels: toLevelMap(r.group_levels),
  }
}

// ============================================================
// SAVE
// ============================================================
async function saveParticipationPolicy(type: ParticipationPolicyType, config: ParticipationConfig) {
  if (!participationTargetId.value || !canEdit.value) return

  try {
    await participationStore.setParticipation(
      participationTargetType.value,
      participationTargetId.value,
      type,
      toBackendConfig(config)
    )
  } catch (error) {
    if ((error as { code?: string })?.code === 'ERR_CANCELED') return
    console.error('Failed to save participation policy', { error, type, config })
    showError(t('agora', 'Failed to update participation'))
  }
}

function handleParticipationConfigChange(field: keyof ParticipationConfig, value: any) {
  if (!canEdit.value) return
  if (Array.isArray(value)) value = extractIds(value)
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    [field]: value,
  }
  if (localParticipationType.value !== 'lottery') {
    saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
  }
}

// ============================================================
// PARTICIPATION OPTIONS
// ============================================================
const participationOptions: ParticipationPolicyType[] = [
  'none',
  'everyone',
  'users',
  'groups',
  'lottery',
]

const participationOptionLabels: Record<ParticipationPolicyType, string> = {
  none: t('agora', 'No participation'),
  everyone: t('agora', 'Everyone'),
  users: t('agora', 'Specific Users'),
  groups: t('agora', 'Specific Groups'),
  lottery: t('agora', '🎲 Lottery'),
}

// ============================================================
// RESET
// ============================================================
async function resetParticipation() {
  if (!canEdit.value || !participationTargetId.value) return
  try {
    await participationStore.deleteParticipation(
      participationTargetType.value,
      participationTargetId.value
    )
    localParticipationType.value = 'none'
    localParticipationConfig.value = {
      selection_size: 10,
      source_groups: [],
      method: 'random',
      mode: 'groups',
      user_ids: [],
      group_ids: [],
      participation_level: maskGroupLevel(PARTICIPATION_ALL),
      user_levels: {},
      group_levels: {},
    }
    showSuccess(t('agora', 'Participation disabled'))
  } catch (error) {
    showError(
      t('agora', 'Failed to reset participation: {error}', {
        error: (error as Error).message,
      })
    )
  }
}

// LOTERRY
const loadLotteryStatus = async () => {
  if (!targetId.value || isLoadingLotteryStatus.value) return
  isLoadingLotteryStatus.value = true
  try {
    const status = await participationStore.getLotteryStatus(targetType.value, targetId.value)
    lotteryStatus.value = {
      status: status?.status || 'not_run',
      is_validated: status?.is_validated || false,
      run: status?.run || null,
      pool_size: status?.pool_size || 0,
      selections: status?.selections || [],
    }
    if (status?.status === 'not_run' || status?.status === 'running') {
      poolInfo.value = await participationStore.getEligiblePool(targetType.value, targetId.value)
    }
  } catch (error: any) {
    if (error?.code === 'ERR_CANCELED' || error?.message?.includes('canceled')) {
      return
    }
    console.error('Failed to load lottery status:', error)
    lotteryStatus.value = { status: 'not_run', is_validated: false }
  } finally {
    isLoadingLotteryStatus.value = false
  }
}

const confirmLottery = async () => {
  showLotteryConfirm.value = false
  if (pendingLotteryRun.value) {
    await pendingLotteryRun.value()
    pendingLotteryRun.value = null
  }
}

const executeLottery = async () => {
  try {
    const result = await participationStore.runLottery(targetType.value, targetId.value)
    await loadLotteryStatus()
    showSuccess(
      n(
        'agora',
        'Lottery completed successfully! {count} user selected.',
        'Lottery completed successfully! {count} users selected.',
        result.selection_count,
        {
          count: result.selection_count,
        }
      )
    )
  } catch (error: any) {
    showError(t('agora', 'Failed to run lottery: {error}', { error: error.message }))
    throw error
  }
}

const handleRunLottery = async () => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be re-run'))
    return
  }
  if (isLotteryRunning.value || !targetId.value) return
  try {
    isLotteryRunning.value = true
    await saveParticipationPolicy('lottery', localParticipationConfig.value)
    poolInfo.value = await participationStore.getEligiblePool(targetType.value, targetId.value)
    if (poolInfo.value.length === 0) {
      showError(t('agora', 'No eligible users found for lottery'))
      return
    }
    const requested = localParticipationConfig.value.selection_size || 1
    if (poolInfo.value.length < requested) {
      confirmMessage.value = t(
        'agora',
        'Only {available} users are available, but you requested {requested}. Continue?',
        { available: poolInfo.value.length, requested }
      )
      pendingLotteryRun.value = executeLottery
      showLotteryConfirm.value = true
      return
    }
    await executeLottery()
  } catch (error: any) {
    showError(t('agora', 'Failed to run lottery: {error}', { error: error.message }))
  } finally {
    isLotteryRunning.value = false
  }
}

const handleValidateLottery = async () => {
  if (!targetId.value) return
  try {
    await participationStore.validateLottery(targetType.value, targetId.value)
    await loadLotteryStatus()
    showSuccess(t('agora', 'Lottery validated successfully!'))
  } catch (error: any) {
    showError(
      t('agora', 'Failed to validate lottery: {error}', {
        error: error.message,
      })
    )
  }
}

const showCancelLotteryDialog = ref(false)
const cancelReason = ref('')

const handleCancelLottery = async () => {
  if (!targetId.value) return
  cancelReason.value = ''
  showCancelLotteryDialog.value = true
}

const confirmCancelLottery = async () => {
  showCancelLotteryDialog.value = false
  if (!targetId.value) return
  try {
    await participationStore.cancelLottery(targetType.value, targetId.value, cancelReason.value)
    await loadLotteryStatus()
    showSuccess(t('agora', 'Lottery cancelled successfully'))
  } catch (error: any) {
    showError(t('agora', 'Failed to cancel lottery: {error}', { error: error.message }))
  }
}

const resetLottery = async () => {
  if (!targetId.value) return
  if (!confirm(t('agora', 'Are you sure you want to reset this lottery?.'))) return
  try {
    await participationStore.resetLottery(targetType.value, targetId.value)
    await loadLotteryStatus()
    showSuccess(t('agora', 'Lottery reset successfully'))
  } catch (error: any) {
    showError(t('agora', 'Failed to reset lottery: {error}', { error: error.message }))
  }
}

// ============================================================
// LOAD
// ============================================================
const loadedTarget = ref('')

const loadAccessData = async () => {
  if (!participationTargetId.value) return
  const key = `${participationTargetType.value}:${participationTargetId.value}`
  try {
    if (loadedTarget.value !== key || !participationStore.participation) {
      await participationStore.loadParticipation(
        participationTargetType.value,
        participationTargetId.value
      )
      loadedTarget.value = key
    }

    localParticipationType.value = participationStore.participationType
    if (participationStore.participation) {
      localParticipationConfig.value = fromBackendConfig(
        participationStore.participation.policyConfig
      )
    }
    showLotteryConfig.value = participationStore.isLottery
    if (participationStore.isLottery) {
      await loadLotteryStatus()
    }
  } catch (error) {
    console.error('Failed to load access data:', error)
    showError(t('agora', 'Failed to load access data'))
  }
}

onMounted(loadAccessData)

watch(
  () => inquiryGroupStore.id,
  (n, o) => {
    if (n && n !== o) loadAccessData()
  }
)

// ============================================================
// ACTIONS
// ============================================================
async function publishGroup() {
  if (!canEdit.value) return
  try {
    await inquiryGroupStore.updatePublicationStatus('published')
    showSuccess(t('agora', 'Group published successfully'))
  } catch (error) {
    showError(
      t('agora', 'Failed to publish group', {
        error: (error as Error).message,
      })
    )
  }
}

async function archiveGroup() {
  if (!canEdit.value) return
  try {
    await inquiryGroupStore.archive()
    showSuccess(t('agora', 'Group archived successfully'))
  } catch (error) {
    showError(t('agora', 'Failed to archive group', error))
  }
}

// ============================================================
// INFO TEXT
// ============================================================
const infoText = computed((): string => {
  const visibility = inquiryGroupStore.configuration.visibility
  const groupStatus = inquiryGroupStore.status.groupStatus

  const parts: string[] = []

  parts.push(
    t('agora', 'Status: {status}', {
      status: groupStatusLabels[groupStatus] || groupStatus,
    })
  )

  switch (visibility) {
    case 'everyone':
      parts.push(t('agora', 'Open to everyone'))
      break
    case 'users':
      if (inquiryGroupStore.configuration.visibilityUsers?.length) {
        parts.push(
          n(
            'agora',
            'Visible to {count} participant',
            'Visible to {count} participants',
            inquiryGroupStore.configuration.visibilityUsers.length,
            { count: inquiryGroupStore.configuration.visibilityUsers.length }
          )
        )
      } else {
        parts.push(t('agora', 'Visible to participants only'))
      }
      break
    case 'groups':
      if (inquiryGroupStore.configuration.visibilityGroups?.length) {
        parts.push(
          n(
            'agora',
            'Visible to {count} group',
            'Visible to {count} groups',
            inquiryGroupStore.configuration.visibilityGroups.length,
            { count: inquiryGroupStore.configuration.visibilityGroups.length }
          )
        )
      } else {
        parts.push(t('agora', 'Visible only to the owner'))
      }
      break
    case 'private':
      parts.push(t('agora', 'Private (owner only)'))
      break
  }
  return parts.join(' • ')
})
</script>

<template>
  <div class="sidebar-group-access">
    <!-- Header -->
    <div class="access-header">
      <h2>{{ t('agora', 'Access & Voting') }}</h2>
      <p class="subtitle">
        {{ t('agora', 'Manage who can view the group and vote on inquiries') }}
      </p>
    </div>

    <!-- ============================================================
			GROUP STATUS
			============================================================ -->
    <div class="access-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Group Status') }}</h3>
        <div class="section-badge">
          <span class="badge" :class="inquiryGroupStore.status.groupStatus">
            {{ groupStatusLabels[inquiryGroupStore.status?.groupStatus] }}
          </span>
        </div>
      </div>
      <p class="section-desc">
        {{ t('agora', 'Control the workflow status of this group') }}
      </p>

      <NcSelect
        :model-value="selectedGroupStatus"
        :options="groupStatusOptions"
        :label-outside="true"
        :option-label="(opt: string) => groupStatusLabels[opt] || opt"
        :label="t('agora', 'Status')"
        :disabled="!canEdit || isSaving"
        input-label="Select group status"
        @update:model-value="selectedGroupStatus = $event"
      />

      <!-- Quick actions -->
      <div class="status-actions">
        <NcButton
          v-if="inquiryGroupStore.isDraft"
          type="primary"
          :disabled="!canEdit || isSaving"
          @click="publishGroup"
        >
          {{ t('agora', 'Activate') }}
        </NcButton>
        <NcButton
          v-if="inquiryGroupStore.isActive"
          type="warning"
          :disabled="!canEdit || isSaving"
          @click="archiveGroup"
        >
          {{ t('agora', 'Archive') }}
        </NcButton>
      </div>
    </div>

    <!-- ============================================================
				VISIBILITY
	============================================================ -->
    <div class="access-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Visibility') }}</h3>
        <div class="section-badge">
          <span class="badge">{{
            visibilityOptionLabels[inquiryGroupStore.configuration.visibility]
          }}</span>
        </div>
      </div>
      <p class="section-desc">
        {{ t('agora', 'Who can view this inquiry group and its inquiries') }}
      </p>

      <NcSelect
        :model-value="selectedVisibility"
        :options="visibilityOptions"
        :label-outside="true"
        :option-label="(opt: string) => visibilityOptionLabels[opt] || opt"
        :label="t('agora', 'Visibility')"
        :disabled="!canEdit || isSaving"
        input-label="Select visibility"
        @update:model-value="selectedVisibility = $event"
      />

      <!-- Groups visibility -->
      <div v-if="inquiryGroupStore.configuration?.visibility === 'groups'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Visible to specific groups') }}</label>
          <UserSearch
            :model-value="visibilityGroups"
            :search-types="[SEARCH_TYPE_GROUPS]"
            multiple
            :disabled="!canEdit || isSaving"
            :placeholder="t('agora', 'Type to search for groups')"
            :aria-label="t('agora', 'Select groups that can view this group')"
            @update:model-value="visibilityGroups = $event"
          />
          <span v-if="inquiryGroupStore.configuration?.visibilityGroups?.length === 0" class="hint">
            {{ t('agora', 'No groups selected. Only the owner can view.') }}
          </span>
          <span v-else class="hint">
            {{
              n(
                'agora',
                '{count} group selected',
                '{count} groups selected',
                inquiryGroupStore.configuration?.visibilityGroups?.length || 0,
                { count: inquiryGroupStore.configuration?.visibilityGroups?.length || 0 }
              )
            }}
          </span>
        </div>
      </div>

      <!-- Users visibility -->
      <div v-if="inquiryGroupStore.configuration?.visibility === 'users'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Visible to specific users') }}</label>
          <UserSearch
            :model-value="visibilityUsers"
            :search-types="[SEARCH_TYPE_USERS]"
            multiple
            :disabled="!canEdit || isSaving"
            :placeholder="t('agora', 'Type to search for users')"
            :aria-label="t('agora', 'Select users that can view this group')"
            @update:model-value="visibilityUsers = $event"
          />
          <span v-if="inquiryGroupStore.configuration?.visibilityUsers?.length === 0" class="hint">
            {{ t('agora', 'No users selected. Only the owner can view.') }}
          </span>
          <span v-else class="hint">
            {{
              t('agora', '{count} users selected', {
                count: inquiryGroupStore.configuration?.visibilityUsers?.length || 0,
              })
            }}
          </span>
        </div>
      </div>
    </div>

    <!-- ============================================================
					PARTICIPATION
					============================================================ -->
    <div class="access-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Participation') }}</h3>
        <div class="section-badge">
          <span class="badge">
            {{ participationOptionLabels[participationType] }}
          </span>
        </div>
      </div>
      <p class="section-desc">
        {{
          t('agora', 'Who can participate (vote, comment, contribute) in inquiries of this group')
        }}
      </p>

      <NcSelect
        :model-value="participationType"
        :options="participationOptions"
        :label-outside="true"
        :option-label="
          (opt: string) => participationOptionLabels[opt as ParticipationPolicyType] || opt
        "
        :label="t('agora', 'Participation Policy')"
        :disabled="!canEdit || isSaving"
        :loading="loading.participation"
        input-label="Select participation policy"
        @update:model-value="(val: ParticipationPolicyType) => (participationType = val)"
      />

      <!-- Users -->
      <div v-if="participationType === 'users'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Select Users') }}</label>
          <UserSearch
            :model-value="participationConfig.user_ids || []"
            :search-types="[SEARCH_TYPE_USERS]"
            multiple
            :disabled="!canEdit || isSaving"
            :placeholder="t('agora', 'Type to search for users')"
            :aria-label="t('agora', 'Select users who can participate')"
            @update:model-value="(val) => handleParticipationConfigChange('user_ids', val)"
          />
          <span v-if="!participationConfig.user_ids?.length" class="hint">
            {{ t('agora', 'No users selected. Only you can participate.') }}
          </span>
          <span v-else class="hint">
            {{
              t('agora', '{count} users selected', {
                count: participationConfig.user_ids.length,
              })
            }}
          </span>
        </div>
      </div>

      <!-- Groups -->
      <div v-if="participationType === 'groups'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Select Groups') }}</label>
          <UserSearch
            :model-value="participationConfig.group_ids || []"
            :search-types="[SEARCH_TYPE_GROUPS]"
            multiple
            :disabled="!canEdit || isSaving"
            :placeholder="t('agora', 'Type to search for groups')"
            :aria-label="t('agora', 'Select groups that can participate')"
            @update:model-value="(val) => handleParticipationConfigChange('group_ids', val)"
          />
          <span v-if="!participationConfig.group_ids?.length" class="hint">
            {{ t('agora', 'No groups selected. Only you can participate.') }}
          </span>
          <span v-else class="hint">
            {{
              t('agora', '{count} groups selected', {
                count: participationConfig.group_ids.length,
              })
            }}
          </span>
        </div>
      </div>

      <!-- ── PER-USER participation levels (users policy) ── -->
      <div v-if="participationType === 'users'" class="config-panel participation-level-panel">
        <div class="config-group">
          <div class="level-header">
            <label>{{ t('agora', 'Actions per user') }}</label>
            <div class="level-bulk-actions">
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.user_ids?.length || !canEdit"
                @click="bulkSetUserLevels(PARTICIPATION_ALL)"
              >
                {{ t('agora', 'All → full') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.user_ids?.length || !canEdit"
                @click="bulkSetUserLevels(PARTICIPATION_NONE)"
              >
                {{ t('agora', 'All → none') }}
              </button>
            </div>
          </div>
          <p class="hint level-hint">
            {{ t('agora', 'Choose the actions each selected user may perform.') }}
          </p>

          <div v-if="!participationConfig.user_ids?.length" class="hint">
            {{ t('agora', 'Select at least one user to assign levels.') }}
          </div>
          <div v-else class="participation-level-rows">
            <div v-for="uid in participationConfig.user_ids" :key="uid" class="level-row">
              <span class="level-row-name">{{ uid }}</span>
              <div class="participation-levels compact">
                <label
                  v-for="opt in participationLevelOptions"
                  :key="`${uid}-${opt.value}`"
                  class="level-checkbox compact"
                >
                  <input
                    type="checkbox"
                    :checked="hasEntityLevel(getUserLevel(uid), opt.value)"
                    :disabled="!canEdit"
                    @change="toggleUserLevel(uid, opt.value)"
                  />
                  <span class="level-label">{{ t('agora', opt.label) }}</span>
                </label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── PER-GROUP participation levels (groups policy) ── -->
      <div v-if="participationType === 'groups'" class="config-panel participation-level-panel">
        <div class="config-group">
          <div class="level-header">
            <label>{{ t('agora', 'Actions per group') }}</label>
            <div class="level-bulk-actions">
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.group_ids?.length || !canEdit"
                @click="bulkSetGroupLevels(PARTICIPATION_ALL)"
              >
                {{ t('agora', 'All → full') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.group_ids?.length || !canEdit"
                @click="bulkSetGroupLevels(PARTICIPATION_NONE)"
              >
                {{ t('agora', 'All → none') }}
              </button>
            </div>
          </div>
          <p class="hint level-hint">
            {{ t('agora', 'Choose the actions each selected group may perform.') }}
          </p>

          <div v-if="!participationConfig.group_ids?.length" class="hint">
            {{ t('agora', 'Select at least one group to assign levels.') }}
          </div>
          <div v-else class="participation-level-rows">
            <div v-for="gid in participationConfig.group_ids" :key="gid" class="level-row">
              <span class="level-row-name">{{ gid }}</span>
              <div class="participation-levels compact">
                <label
                  v-for="opt in participationLevelOptions"
                  :key="`${gid}-${opt.value}`"
                  class="level-checkbox compact"
                >
                  <input
                    type="checkbox"
                    :checked="hasEntityLevel(getGroupLevel(gid), opt.value)"
                    :disabled="!canEdit"
                    @change="toggleGroupLevel(gid, opt.value)"
                  />
                  <span class="level-label">{{ t('agora', opt.label) }}</span>
                </label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Lottery config (basic — full run/validate UI lives on the inquiry sidebar) -->
      <div v-if="participationType === 'lottery'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Selection Size') }}</label>
          <NcTextField
            :model-value="String(participationConfig.selection_size)"
            type="number"
            min="1"
            max="100"
            :disabled="!canEdit || isSaving"
            :label="t('agora', 'Number of participants to select')"
            @update:model-value="
              (v: string) => handleParticipationConfigChange('selection_size', Number(v))
            "
          />
        </div>
        <div class="config-group">
          <label>{{ t('agora', 'Selection Method') }}</label>
          <NcSelect
            :model-value="participationConfig.method"
            :options="['random', 'weighted', 'stratified']"
            :label-outside="true"
            :disabled="!canEdit || isSaving"
            input-label="Select selection method"
            @update:model-value="(val: string) => handleParticipationConfigChange('method', val)"
          />
        </div>
        <span class="hint">
          {{
            t(
              'agora',
              'Run and validate this lottery from the participation settings of each inquiry.'
            )
          }}
        </span>
      </div>

      <!-- ── GLOBAL participation level (everyone / lottery) ── -->
      <div
        v-if="participationType === 'everyone' || participationType === 'lottery'"
        class="config-panel participation-level-panel"
      >
        <div class="config-group">
          <div class="level-header">
            <label>
              {{
                participationType === 'lottery'
                  ? t('agora', 'Allowed actions for selected winners')
                  : t('agora', 'Allowed Actions')
              }}
            </label>
            <div class="level-bulk-actions">
              <button
                type="button"
                class="bulk-btn"
                :disabled="!canEdit || participationLevel === PARTICIPATION_ALL"
                @click="setAllParticipationLevels(true)"
              >
                {{ t('agora', 'Select all') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="!canEdit || participationLevel === PARTICIPATION_NONE"
                @click="setAllParticipationLevels(false)"
              >
                {{ t('agora', 'Clear') }}
              </button>
            </div>
          </div>
          <p class="hint level-hint">
            {{ t('agora', 'Choose which actions participants are allowed to perform.') }}
          </p>

          <div class="participation-levels">
            <label
              v-for="opt in participationLevelOptions"
              :key="opt.value"
              class="level-checkbox"
              :class="{ 'is-disabled': !canEdit }"
            >
              <input
                type="checkbox"
                :checked="hasParticipationLevel(opt.value)"
                :disabled="!canEdit"
                @change="toggleParticipationLevel(opt.value)"
              />
              <span class="level-label">{{ t('agora', opt.label) }}</span>
            </label>
          </div>

          <div v-if="participationLevel === PARTICIPATION_NONE" class="level-warning">
            ⚠️ {{ t('agora', "No actions allowed — participants won't be able to do anything.") }}
          </div>
        </div>
      </div>

      <!-- Reset -->
      <div class="reset-group">
        <button
          class="reset-button"
          :disabled="!canEdit || isSaving || participationType === 'none'"
          @click="resetParticipation"
        >
          {{ t('agora', 'Disable participation') }}
        </button>
        <span class="hint">
          {{ t('agora', 'Remove all participation restrictions') }}
        </span>
      </div>
    </div>

    <!-- ============================================================
						ACCESS
						============================================================ -->
    <div class="access-section shares-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Access') }}</h3>
        <div class="section-badge">
          <span class="badge">{{ sharesStore.active.length }} {{ t('agora', 'shares') }}</span>
        </div>
      </div>
      <p class="section-desc">
        {{ t('agora', 'Manage individual and public shares for this group') }}
      </p>

      <ShareListInquiryGroup class="shares effective" />
      <SharesListLocked class="shares" />
    </div>

    <!-- Info text -->
    <div class="info-text">
      <span class="icon">ℹ️</span>
      <span>{{ infoText }}</span>
    </div>
  </div>
</template>

<style lang="scss" scoped>
.sidebar-group-access {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 16px;

  .access-header {
    margin-bottom: 4px;

    h2 {
      font-size: 20px;
      font-weight: 700;
      margin: 0;
      color: var(--color-text);
      letter-spacing: -0.3px;
    }

    .subtitle {
      font-size: 14px;
      color: var(--color-text-maxcontrast);
      margin: 4px 0 0;
    }
  }

  .access-section {
    background: var(--color-background-hover);
    border-radius: 12px;
    padding: 18px 20px;
    border: 1px solid var(--color-border);

    .section-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 6px;

      h3 {
        font-size: 15px;
        font-weight: 600;
        margin: 0;
        color: var(--color-text);
      }

      .badge {
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        background: var(--color-primary-element);
        color: var(--color-primary-text);
        padding: 2px 12px;
        border-radius: 12px;
        letter-spacing: 0.3px;

        &.draft {
          background: var(--color-warning);
          color: var(--color-text);
        }
        &.pending {
          background: var(--color-warning);
          color: var(--color-text);
        }
        &.published {
          background: var(--color-success);
          color: var(--color-primary-text);
        }
        &.archived {
          background: var(--color-text-maxcontrast);
          color: var(--color-primary-text);
        }
        &.deleted {
          background: var(--color-error);
          color: var(--color-primary-text);
        }
      }
    }

    .section-desc {
      font-size: 13px;
      color: var(--color-text-maxcontrast);
      margin: 0 0 14px;
    }

    .status-actions {
      display: flex;
      gap: 8px;
      margin-top: 12px;
    }
  }

  .config-panel {
    margin-top: 12px;
    padding: 16px;
    background: var(--color-background);
    border-radius: 8px;
    border: 1px solid var(--color-border);

    .config-group {
      margin-bottom: 0;

      label {
        display: block;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 6px;
        color: var(--color-text);
      }

      .hint {
        display: block;
        font-size: 12px;
        color: var(--color-text-maxcontrast);
        margin-top: 6px;
        opacity: 0.8;
      }
    }
  }

  /* ============================================================
     PARTICIPATION LEVEL (bitmask) panel
     ============================================================ */
  .participation-level-panel {
    .level-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin-bottom: 4px;

      label {
        margin-bottom: 0;
      }

      .level-bulk-actions {
        display: flex;
        align-items: center;
        gap: 4px;
        font-size: 12px;

        .bulk-btn {
          background: none;
          border: none;
          color: var(--color-text-maxcontrast);
          cursor: pointer;
          padding: 2px 6px;
          font-size: 12px;
          font-weight: 600;
          border-radius: var(--border-radius);

          &:hover:not(:disabled) {
            background: var(--color-background-hover);
            color: var(--color-main-text);
          }

          &:disabled {
            opacity: 0.4;
            cursor: not-allowed;
          }
        }

        .bulk-sep {
          color: var(--color-text-maxcontrast);
        }
      }
    }

    .level-hint {
      margin: 0 0 12px;
    }

    .participation-levels {
      display: flex;
      flex-direction: column;
      gap: 2px;

      &.compact {
        flex-direction: row;
        flex-wrap: wrap;
        gap: 2px 16px;
      }

      .level-checkbox {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 4px 6px;
        border-radius: var(--border-radius);
        cursor: pointer;
        font-size: 13px;

        &:hover:not(.is-disabled) {
          background: var(--color-background-hover);
        }
        &.is-disabled {
          opacity: 0.6;
          cursor: not-allowed;
        }

        &.compact {
          padding: 2px 0;
          background: none;
          &:hover:not(.is-disabled) {
            background: none;
          }
        }

        input[type='checkbox'] {
          margin: 0;
          cursor: pointer;
          accent-color: var(--color-primary-element);
          &:disabled {
            cursor: not-allowed;
          }
        }

        .level-label {
          color: var(--color-main-text);
          font-weight: 500;
          user-select: none;
        }
      }
    }

    .participation-level-rows {
      display: flex;
      flex-direction: column;
      gap: 2px;
    }

    .level-row {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 6px 0;
      border-bottom: 1px solid var(--color-border);

      &:last-child {
        border-bottom: none;
      }

      .level-row-name {
        flex: 0 0 10em;
        min-width: 0;
        font-family: var(--font-face-monospace, monospace);
        font-size: 12px;
        color: var(--color-text-maxcontrast);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
      }
    }

    .level-warning {
      margin-top: 10px;
      padding: 8px 12px;
      background: var(--color-warning-hover);
      color: var(--color-warning-text);
      border: 1px solid var(--color-warning);
      border-radius: var(--border-radius);
      font-size: 12px;
      font-weight: 600;
    }
  }

  .reset-group {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid var(--color-border);
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;

    .reset-button {
      background: #856404;
      color: #ffffff;
      border: none;
      padding: 6px 18px;
      border-radius: 8px;
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;

      &:hover:not(:disabled) {
        background: #634a03;
        transform: translateY(-1px);
        box-shadow: 0 4px 8px rgba(133, 100, 4, 0.2);
      }

      &:disabled {
        opacity: 0.5;
        cursor: not-allowed;
      }
    }

    .hint {
      font-size: 12px;
      color: var(--color-text-maxcontrast);
      opacity: 0.8;
    }
  }

  .shares-section {
    .shares-list-wrapper {
      margin-top: 8px;
    }
  }

  .info-text {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 14px 16px;
    background: var(--color-background-dark);
    border-radius: 8px;
    font-size: 13px;
    color: var(--color-text-maxcontrast);
    border: 1px solid var(--color-border);
    line-height: 1.5;

    .icon {
      font-size: 18px;
      flex-shrink: 0;
      margin-top: 1px;
    }
  }

  // Dark mode fixes
  :deep(.vs__search) {
    color: var(--color-text) !important;
  }

  :deep(.vs__dropdown-option) {
    color: var(--color-text) !important;
    background: var(--color-background) !important;

    &:hover {
      background: var(--color-background-hover) !important;
    }
  }

  :deep(.vs__dropdown-option--highlight) {
    background: var(--color-primary-element) !important;
    color: var(--color-primary-text) !important;
  }

  :deep(.vs__selected) {
    color: var(--color-text) !important;
    background: var(--color-background-dark) !important;
  }

  :deep(.vs__dropdown-toggle) {
    background: var(--color-background-dark) !important;
    border-color: var(--color-border) !important;
  }

  :deep(.vs__clear) {
    fill: var(--color-text-maxcontrast) !important;
  }

  :deep(.vs__open-indicator) {
    fill: var(--color-text-maxcontrast) !important;
  }
}
</style>
