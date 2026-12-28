<!--
	- SPDX-FileCopyrightText: 2026 Nextcloud contributors
	- SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { t, n } from '@nextcloud/l10n'
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'

import { useParticipationStore } from '../../stores/participation.ts'
import { useSharesStore } from '../../stores/shares.ts'
import { useInquiryStore } from '../../stores/inquiry.ts'

import UserSearch from '../User/UserSearch.vue'
import { SEARCH_TYPE_GROUPS, SEARCH_TYPE_USERS } from '../../Types/index.ts'

import ShareList from '../Shares/SharesList.vue'
import SharesListUnsent from '../Shares/SharesListUnsent.vue'
import SharesListLocked from '../Shares/SharesListLocked.vue'

import { ALLOWED_PARTICIPATION } from '../../Types/participation.types.ts'
import {
  PARTICIPATION_NONE,
  PARTICIPATION_VOTE,
  PARTICIPATION_COMMENT,
  PARTICIPATION_OPTION,
  PARTICIPATION_CREATE,
  PARTICIPATION_ALL,
  PARTICIPATION_BITS,
  GROUP_PARTICIPATION_BITS,
  maskGroupLevel,
} from '../../Types/participation.types.ts'
import type {
  ParticipationPolicyType,
  ParticipationTargetType,
  LotteryMode,
  LotteryMethod,
} from '../../Types/participation.types.ts'

// ============================================================
// PARTICIPATION LEVELS  (mirrors OCA\Agora\Db\Trait\HasParticipationLevel)
// ============================================================

const participationLevelOptions = PARTICIPATION_BITS.map((b) => ({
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

const localParticipationConfig = ref<ParticipationConfig>({
  selection_size: 10,
  source_groups: [],
  method: 'random',
  mode: 'groups',
  user_ids: [],
  group_ids: [],
  participation_level: PARTICIPATION_ALL,
  user_levels: {},
  group_levels: {},
})

// ── Global participation level (bitmask) ────────────────────
const participationLevel = computed(() => localParticipationConfig.value.participation_level)
const hasParticipationLevel = (bit: number): boolean => (participationLevel.value & bit) === bit

const isLotteryLocked = computed(() => participationStore.lotteryStatus?.is_validated === true)
const isLoadingLotteryStatus = computed(() => participationStore.loading.lottery)

const toggleParticipationLevel = (bit: number) => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }
  const current = participationLevel.value
  const next = (current & bit) === bit ? current & ~bit : current | bit
  handleParticipationConfigChange('participation_level', next)
}

const setAllParticipationLevels = (enabled: boolean) => {
  if (isLotteryLocked.value) return
  handleParticipationConfigChange(
    'participation_level',
    enabled ? PARTICIPATION_ALL : PARTICIPATION_NONE
  )
}

const onUserIdsChange = (val: Array<string | SearchItem>) => {
  const ids = extractIds(val)
  const prev = localParticipationConfig.value.user_levels
  const base = localParticipationConfig.value.participation_level
  const nextLevels: Record<string, number> = {}
  for (const uid of ids) nextLevels[uid] = prev[uid] ?? base
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    user_ids: ids,
    user_levels: nextLevels,
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const onGroupIdsChange = (val: Array<string | SearchItem>) => {
  const ids = extractIds(val)
  const visible = visibilityGroups.value
  const invalid = ids.filter((gid) => !visible.includes(gid))
  if (invalid.length > 0) {
    showError(
      t('agora', 'These groups are not in the visibility: {groups}', { groups: invalid.join(', ') })
    )
    return
  }
  const prev = localParticipationConfig.value.group_levels
  const base = localParticipationConfig.value.participation_level
  const nextLevels: Record<string, number> = {}
  for (const gid of ids) nextLevels[gid] = prev[gid] ?? base
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    group_ids: ids,
    group_levels: nextLevels,
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}
// ── local UI state (MUST be declared before any computed/watch that
//    reads it — Vue's `computed` getters run lazily and read on first
//    access during setup/render, which will throw a ReferenceError
//    if the declaration is below them) ──────────────────────────

// ── Per-entity participation level helpers (users / groups) ──
const getUserLevel = (uid: string): number =>
  localParticipationConfig.value.user_levels[uid] ??
  localParticipationConfig.value.participation_level

const getGroupLevel = (gid: string): number =>
  localParticipationConfig.value.group_levels[gid] ??
  localParticipationConfig.value.participation_level

const hasEntityLevel = (level: number, bit: number): boolean => (level & bit) === bit

const toggleUserLevel = (uid: string, bit: number) => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }
  const current = getUserLevel(uid)
  const next = hasEntityLevel(current, bit) ? current & ~bit : current | bit
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    user_levels: { ...localParticipationConfig.value.user_levels, [uid]: next },
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const toggleGroupLevel = (gid: string, bit: number) => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }
  const current = getGroupLevel(gid)
  const next = hasEntityLevel(current, bit) ? current & ~bit : current | bit
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    group_levels: { ...localParticipationConfig.value.group_levels, [gid]: next },
  }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const bulkSetUserLevels = (level: number) => {
  if (isLotteryLocked.value) return
  const next: Record<string, number> = {}
  for (const uid of localParticipationConfig.value.user_ids) next[uid] = level
  localParticipationConfig.value = { ...localParticipationConfig.value, user_levels: next }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

const bulkSetGroupLevels = (level: number) => {
  if (isLotteryLocked.value) return
  const next: Record<string, number> = {}
  for (const gid of localParticipationConfig.value.group_ids) next[gid] = level
  localParticipationConfig.value = { ...localParticipationConfig.value, group_levels: next }
  saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
}

// ============================================================
// STORES
// ============================================================
const participationStore = useParticipationStore()
const sharesStore = useSharesStore()
const inquiryStore = useInquiryStore()

const targetType = computed((): ParticipationTargetType => 'inquiry')
const targetId = computed(() => inquiryStore.id)
const configuration = computed(() => inquiryStore.configuration)

const loading = computed(() => participationStore.loading)

const participationConfig = computed({
  get: (): ParticipationConfig => localParticipationConfig.value,
  set: (config: ParticipationConfig) => {
    if (isLotteryLocked.value) return
    localParticipationConfig.value = config
    if (localParticipationType.value !== 'lottery') {
      saveParticipationPolicy(localParticipationType.value, config)
    }
  },
})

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

const isParticipationForced = computed(() => allowedParticipationOptions.value.length === 1)

// ============================================================
// VISIBILITY
// ============================================================
const visibilityType = computed({
  get: () => configuration.value?.visibility || 'private',
  set: (value: string) => {
    if (!configuration.value) return
    configuration.value.visibility = value
    if (value !== 'groups') configuration.value.visibilityGroups = []
    inquiryStore.write()
  },
})

const allowedParticipationOptions = computed<ParticipationPolicyType[]>(() => {
  const allowed = ALLOWED_PARTICIPATION[visibilityType.value]
  if (allowed) return allowed
  return ['none']
})

watch(visibilityType, (vis) => {
  const allowed = ALLOWED_PARTICIPATION[vis] ?? ['everyone']
  if (!allowed.includes(localParticipationType.value)) {
    const next = allowed[0]
    localParticipationType.value = next
    saveParticipationPolicy(next, localParticipationConfig.value)
  }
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
  get: (): string[] => configuration.value?.visibilityGroups || [],
  set: (groups: string[] | unknown[]) => {
    const normalized = extractIds(groups)
    if (!configuration.value) return
    configuration.value.visibilityGroups = normalized
    if (configuration.value.visibility === 'groups' && normalized.length === 0) {
      configuration.value.visibility = 'private'
    }
    inquiryStore.write()
  },
})

const visibilityGroupsForDisplay = computed({
  get: () => {
    const groups = configuration.value?.visibilityGroups || []
    if (Array.isArray(groups) && groups.length > 0 && typeof groups[0] === 'string') {
      return groups.map((id) => ({
        id,
        groupId: id,
        displayName: id,
        type: 'group',
      }))
    }
    return groups
  },
  set: (selected: any[]) => {
    visibilityGroups.value = extractIds(selected)
  },
})

// ============================================================
// PARTICIPATION STATE
// ============================================================
const localParticipationType = ref<ParticipationPolicyType>('everyone')

const participationType = computed({
  get: (): ParticipationPolicyType => localParticipationType.value,
  set: (value: ParticipationPolicyType) => {
    if (isLotteryLocked.value) {
      showError(t('agora', 'Lottery is validated and cannot be changed'))
      return
    }
    localParticipationType.value = value
    showLotteryConfig.value = value === 'lottery'
    if (value !== 'lottery') {
      saveParticipationPolicy(value, localParticipationConfig.value)
    } else {
      loadLotteryStatus()
    }
  },
})

const participationGroupViolations = computed<string[]>(() => {
  if (localParticipationType.value !== 'groups') return []
  const visible = visibilityGroups.value
  return (localParticipationConfig.value.group_ids ?? []).filter((gid) => !visible.includes(gid))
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
    participation_level: c.participation_level,
  }
  if (Object.keys(c.user_levels).length > 0) base.user_levels = c.user_levels
  if (Object.keys(c.group_levels).length > 0) base.group_levels = c.group_levels
  return base
}

const fromBackendConfig = (raw: Record<string, unknown> | undefined): ParticipationConfig => {
  const r = raw ?? {}
  const rawLevel = Number(r.participation_level ?? r.participationLevel ?? 15)
  const level = Number.isNaN(rawLevel) ? PARTICIPATION_ALL : Math.max(0, Math.min(15, rawLevel))

  const toLevelMap = (v: unknown): Record<string, number> => {
    if (!v || typeof v !== 'object') return {}
    const out: Record<string, number> = {}
    for (const [k, val] of Object.entries(v as Record<string, unknown>)) {
      const n = Number(val)
      if (!Number.isNaN(n)) out[k] = Math.max(0, Math.min(15, n))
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
const saveParticipationPolicy = async (
  type: ParticipationPolicyType,
  config: ParticipationConfig
) => {
  if (!targetId.value) return
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }

  if (participationGroupViolations.value.length > 0) {
    showError(t('agora', 'Participation groups must also be in the visibility groups.'))
    return
  }

  try {
    await participationStore.setParticipation(
      targetType.value,
      targetId.value,
      type,
      toBackendConfig(config)
    )
    coerceParticipationToVisibility()
  } catch (error) {
    if ((error as { code?: string })?.code === 'ERR_CANCELED') return
    console.error('Failed to save participation policy', {
      error,
      type,
      config,
    })
  }
}

// ============================================================
// OPTIONS
// ============================================================

const participationOptionLabels: Record<ParticipationPolicyType, string> = {
  none: t('agora', 'No participation'),
  everyone: t('agora', 'Everyone'),
  users: t('agora', 'Specific users'),
  groups: t('agora', 'Specific groups'),
  lottery: t('agora', '🎲 Lottery'),
}

const visibilityOptions = ['everyone', 'participants', 'groups', 'private']
const visibilityOptionLabels: Record<string, string> = {
  everyone: t('agora', 'Everyone'),
  participants: t('agora', 'Participants only'),
  groups: t('agora', 'Specific groups'),
  private: t('agora', 'Private'),
}

const coerceParticipationToVisibility = (vis: VisibilityType) => {
  const allowed = ALLOWED_PARTICIPATION[vis] ?? ['none']
  if (!allowed.includes(localParticipationType.value)) {
    const next = allowed[0]
    localParticipationType.value = next
    return next
  }
  return null
}

// ============================================================
// LOAD
// ============================================================
const loadAccessData = async () => {
  if (!targetId.value) return
  try {
    if (!participationStore.participation) {
      await participationStore.loadParticipation(targetType.value, targetId.value)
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
    coerceParticipationToVisibility()
  } catch (error) {
    console.error('Failed to load access data:', error)
    showError(t('agora', 'Failed to load access data'))
  }
}

onMounted(loadAccessData)

watch(
  () => inquiryStore.id,
  (n, o) => {
    if (n && n !== o) loadAccessData()
  }
)

watch(localSelectionSize, (newVal) => {
  if (!isLotteryLocked.value) handleLotteryConfigChange('selection_size', newVal)
})

watch(
  () => localParticipationConfig.value.selection_size,
  (newVal) => {
    localSelectionSize.value = newVal
  },
  { immediate: true }
)

// ── Lottery status / actions ────────────────────────────────
const getStatusLabel = (status: string): string =>
  ({
    not_run: t('agora', 'Not Run'),
    running: t('agora', 'Running'),
    completed: t('agora', 'Completed'),
    validated: t('agora', 'Validated'),
    failed: t('agora', 'Failed'),
    cancelled: t('agora', 'Cancelled'),
  })[status] ?? status

const getSelectionStatusLabel = (status: string): string =>
  ({
    pending: t('agora', 'Pending'),
    accepted: t('agora', 'Accepted'),
    declined: t('agora', 'Declined'),
    expired: t('agora', 'Expired'),
  })[status] ?? status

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
// PARTICIPATION HANDLERS
// ============================================================
const handleParticipationConfigChange = async (field: keyof ParticipationConfig, value: any) => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }
  if (Array.isArray(value)) value = extractIds(value)
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    [field]: value,
  }
  if (localParticipationType.value !== 'lottery') {
    saveParticipationPolicy(localParticipationType.value, localParticipationConfig.value)
  }
}

const handleLotteryConfigChange = (field: keyof ParticipationConfig, value: any) => {
  if (isLotteryLocked.value) {
    showError(t('agora', 'Lottery is validated and cannot be changed'))
    return
  }
  if (field === 'source_groups' && Array.isArray(value)) value = extractIds(value)
  localParticipationConfig.value = {
    ...localParticipationConfig.value,
    [field]: value,
  }
}

/** Clears the policy entirely (backend `'everyone'` = no row). */
const resetParticipation = async () => {
  if (!targetId.value) return
  try {
    await participationStore.deleteParticipation(targetType.value, targetId.value)
    localParticipationType.value = 'everyone'
    localParticipationConfig.value = {
      selection_size: 10,
      source_groups: [],
      method: 'random',
      mode: 'groups',
      user_ids: [],
      group_ids: [],
      participation_level: PARTICIPATION_ALL,
      user_levels: {},
      group_levels: {},
    }
    showLotteryConfig.value = false
    lotteryStatus.value = null
    showSuccess(t('agora', 'Participation reset to everyone'))
  } catch (error: any) {
    showError(
      t('agora', 'Failed to reset participation: {error}', {
        error: error.message,
      })
    )
  }
}
</script>

<template>
  <div class="sidebar-participation">
    <!-- Header -->
    <div class="participation-header">
      <h2>{{ t('agora', 'Access & participation') }}</h2>
      <p class="subtitle">
        {{ t('agora', 'Manage who can view, participate, and share') }}
      </p>
    </div>

    <!-- ============================================================
			VISIBILITY SECTION
			============================================================ -->
    <div class="participation-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Visibility') }}</h3>
        <div class="section-badge">
          <span class="badge">{{ visibilityOptionLabels[visibilityType] || visibilityType }}</span>
        </div>
      </div>
      <p class="section-desc">{{ t('agora', 'Who can view') }}</p>

      <NcSelect
        :model-value="visibilityType"
        :options="visibilityOptions"
        :label-outside="true"
        :option-label="(opt: string) => visibilityOptionLabels[opt] || opt"
        :input-label="t('agora', 'Visibility')"
        @update:model-value="(val: string) => (visibilityType = val)"
      />

      <div v-if="visibilityType === 'groups'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Select groups') }}</label>
          <UserSearch
            :model-value="visibilityGroupsForDisplay"
            :search-types="[SEARCH_TYPE_GROUPS]"
            multiple
            :placeholder="t('agora', 'Type to search for groups')"
            :aria-label="t('agora', 'Select the groups allowed to view this')"
            @update:model-value="(val) => (visibilityGroupsForDisplay = val)"
          />
          <span
            v-if="participationGroupViolations.length"
            class="hint"
            style="color: var(--color-error)"
          >
            {{
              t('agora', 'Groups not in visibility: {groups}', {
                groups: participationGroupViolations.join(', '),
              })
            }}
          </span>
          <span v-if="visibilityGroups.length === 0" class="hint">
            {{ t('agora', 'No groups selected.') }}
          </span>
          <span v-else class="hint">
            {{
              n(
                'agora',
                '{count} group selected',
                '{count} groups selected',
                visibilityGroups.length,
                {
                  count: visibilityGroups.length,
                }
              )
            }}
          </span>
        </div>
      </div>
    </div>

    <!-- ============================================================
				PARTICIPATION SECTION
				============================================================ -->
    <div class="participation-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Participation') }}</h3>
        <div class="section-badge">
          <span class="badge">{{
            participationOptionLabels[participationType] || participationType
          }}</span>
        </div>
      </div>
      <p class="section-desc">
        {{ t('agora', 'Who can participate (vote, comment, contribute)') }}
      </p>

      <NcSelect
        :model-value="participationType"
        :options="allowedParticipationOptions"
        :label-outside="true"
        :option-label="(opt: string) => participationOptionLabels[opt] || opt"
        :input-label="t('agora', 'Participation Policy')"
        :loading="loading.participation"
        :disabled="isLotteryLocked || isParticipationForced"
        @update:model-value="(val) => (participationType = val)"
      />

      <!-- Users participation type: pick users -->
      <div v-if="participationType === 'users'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Select users') }}</label>
          <UserSearch
            :model-value="participationConfig.user_ids || []"
            :search-types="[SEARCH_TYPE_USERS]"
            multiple
            :placeholder="t('agora', 'Type to search for users')"
            :aria-label="t('agora', 'Select users who can participate')"
            @update:model-value="onUserIdsChange"
          />
          <span v-if="!participationConfig.user_ids?.length" class="hint">
            {{ t('agora', 'No users selected. Only you can participate.') }}
          </span>
          <span v-else class="hint">
            {{
              n(
                'agora',
                '{count} user selected',
                '{count} users selected',
                participationConfig.user_ids.length,
                {
                  count: participationConfig.user_ids.length,
                }
              )
            }}
          </span>
        </div>
      </div>

      <!-- Groups participation type: pick groups -->
      <div v-if="participationType === 'groups'" class="config-panel">
        <div class="config-group">
          <label>{{ t('agora', 'Select groups') }}</label>
          <UserSearch
            :model-value="participationConfig.group_ids || []"
            :search-types="[SEARCH_TYPE_GROUPS]"
            multiple
            :placeholder="t('agora', 'Type to search for groups')"
            :aria-label="t('agora', 'Select groups that can participate')"
            @update:model-value="onGroupIdsChange"
          />
          <span v-if="!participationConfig.group_ids?.length" class="hint">
            {{ t('agora', 'No groups selected. Only you can participate.') }}
          </span>
          <span v-else class="hint">
            {{
              n(
                'agora',
                '{count} group selected',
                '{count} groups selected',
                participationConfig.group_ids.length,
                {
                  count: participationConfig.user_ids.length,
                }
              )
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
                :disabled="!participationConfig.user_ids?.length"
                @click="bulkSetUserLevels(PARTICIPATION_ALL)"
              >
                {{ t('agora', 'All → full') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.user_ids?.length"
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
                :disabled="!participationConfig.group_ids?.length"
                @click="bulkSetGroupLevels(PARTICIPATION_ALL)"
              >
                {{ t('agora', 'All → full') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="!participationConfig.group_ids?.length"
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
                    @change="toggleGroupLevel(gid, opt.value)"
                  />
                  <span class="level-label">{{ t('agora', opt.label) }}</span>
                </label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Lottery Config -->
      <div v-if="showLotteryConfig" class="config-panel">
        <!-- Locked notification -->
        <div v-if="isLotteryLocked" class="locked-notification">
          <span class="lock-icon">🔒</span>
          {{ t('agora', 'This lottery is validated and locked') }}
        </div>

        <div class="config-group">
          <label>{{ t('agora', 'Selection Size') }}</label>
          <NcTextField
            v-model="localSelectionSize"
            type="number"
            min="1"
            max="100"
            :disabled="isLotteryLocked"
            :label="t('agora', 'Number of participants to select')"
          />
        </div>

        <div class="config-group">
          <label>{{ t('agora', 'Source groups') }}</label>
          <UserSearch
            :model-value="participationConfig.source_groups || []"
            :search-types="[SEARCH_TYPE_GROUPS]"
            multiple
            :disabled="isLotteryLocked"
            :placeholder="t('agora', 'Type to search for groups')"
            :aria-label="t('agora', 'Select groups to include in lottery')"
            @update:model-value="(val) => handleLotteryConfigChange('source_groups', val)"
          />
          <span v-if="!participationConfig.source_groups?.length" class="hint">
            {{ t('agora', 'No groups selected. All users eligible.') }}
          </span>
          <span v-else class="hint">
            {{
              n(
                'agora',
                '{count} group selected as source',
                '{count} groups selected as source',
                participationConfig.source_groups.length,
                {
                  count: participationConfig.source_groups.length,
                }
              )
            }}
          </span>
        </div>

        <div class="config-group">
          <label>{{ t('agora', 'Selection method') }}</label>
          <NcSelect
            :model-value="participationConfig.method || 'random'"
            :options="['random', 'weighted', 'stratified']"
            :label-outside="true"
            :input-label="t('agora', 'Selection method')"
            :disabled="isLotteryLocked"
            :option-label="(opt: string) => t('agora', opt.charAt(0).toUpperCase() + opt.slice(1))"
            :placeholder="t('agora', 'Select selection method')"
            @update:model-value="(val: string) => handleLotteryConfigChange('method', val)"
          />
        </div>

        <!-- Lottery Status & Actions -->
        <div class="lottery-status">
          <!-- Loading state -->
          <div v-if="isLoadingLotteryStatus" class="status-loading">
            <span class="spinner" />
            {{ t('agora', 'Loading lottery status…') }}
          </div>
          <!-- Normal state -->
          <div v-else-if="lotteryStatus" class="status-display">
            <div class="status-info">
              <span class="status-label">{{ t('agora', 'Status:') }}</span>
              <span class="status-value" :class="lotteryStatus.status">
                {{ getStatusLabel(lotteryStatus.status) }}
              </span>
              <span v-if="lotteryStatus.is_validated" class="validation-badge">
                ✅ {{ t('agora', 'Validated') }}
              </span>
              <span v-if="lotteryStatus.pool_size" class="pool-size">
                {{
                  n('agora', 'Pool: {count} user', 'Pool: {count} users', lotteryStatus.pool_size, {
                    count: lotteryStatus.pool_size,
                  })
                }}
              </span>
            </div>

            <!-- Actions based on status -->
            <div class="lottery-actions">
              <template v-if="!isLotteryLocked && lotteryStatus.status !== 'running'">
                <button
                  class="action-button run"
                  :disabled="isLotteryRunning || loading.lottery"
                  @click="handleRunLottery"
                >
                  <span v-if="isLotteryRunning" class="spinner" />
                  {{ isLotteryRunning ? t('agora', 'Running...') : t('agora', 'Run lottery') }}
                </button>

                <button
                  v-if="lotteryStatus.status === 'cancelled'"
                  class="action-button cancel"
                  @click="handleCancelLottery"
                >
                  {{ t('agora', 'Cancel') }}
                </button>

                <button
                  v-if="lotteryStatus.run"
                  class="action-button view"
                  @click="showLotteryResults = !showLotteryResults"
                >
                  {{ showLotteryResults ? t('agora', 'Hide results') : t('agora', 'View results') }}
                </button>
              </template>

              <div
                v-if="lotteryStatus.status === 'completed' && !lotteryStatus.is_validated"
                class="validate-action"
              >
                <button class="action-button validate" @click="handleValidateLottery">
                  {{ t('agora', 'Validate lottery') }}
                </button>
              </div>

              <div v-if="lotteryStatus.status === 'running'" class="running-info">
                <span class="spinner" />
                {{ t('agora', 'Lottery in progress…') }}
              </div>

              <div v-if="lotteryStatus.is_validated" class="validated-info">
                <span class="success-message"
                  >✅ {{ t('agora', 'Lottery validated and active') }}</span
                >
                <button
                  class="action-button view"
                  @click="showLotteryResults = !showLotteryResults"
                >
                  {{ showLotteryResults ? t('agora', 'Hide results') : t('agora', 'View results') }}
                </button>
                <button class="action-button reset" @click="resetLottery">
                  {{ t('agora', 'Reset lottery') }}
                </button>
              </div>

              <div v-if="lotteryStatus.status === 'cancelled'" class="cancelled-actions">
                <span class="info-message">ℹ️ {{ t('agora', 'Lottery was cancelled') }}</span>
                <button
                  class="action-button run"
                  :disabled="isLotteryRunning || loading.lottery || isLotteryLocked"
                  @click="handleRunLottery"
                >
                  {{ t('agora', 'Run new lottery') }}
                </button>
                <button
                  class="action-button view"
                  @click="showLotteryResults = !showLotteryResults"
                >
                  {{ showLotteryResults ? t('agora', 'Hide results') : t('agora', 'View results') }}
                </button>
              </div>
            </div>

            <!-- Pool information (only for not_run) -->
            <div v-if="lotteryStatus.status === 'not_run'" class="pool-info">
              <button class="action-button info" @click="showPoolInfo = !showPoolInfo">
                {{ showPoolInfo ? t('agora', 'Hide pool info') : t('agora', 'Show pool info') }}
              </button>
              <div v-if="showPoolInfo" class="pool-details">
                <p>
                  {{
                    n(
                      'agora',
                      'Available user: {count}',
                      'Available users: {count}',
                      poolInfo?.length || 0,
                      { count: poolInfo?.length || 0 }
                    )
                  }}
                </p>
                <p>
                  {{
                    t('agora', 'Requested: {count}', {
                      count: participationConfig.selection_size || 1,
                    })
                  }}
                </p>
                <p
                  v-if="poolInfo && poolInfo.length < (participationConfig.selection_size || 1)"
                  class="warning"
                >
                  ⚠️
                  {{ t('agora', 'Warning: Requested more users than available') }}
                </p>
              </div>
            </div>
          </div>

          <!-- Results display -->
          <div v-if="showLotteryResults && lotteryStatus?.run" class="results-display">
            <h4>{{ t('agora', 'Lottery results') }}</h4>
            <div class="results-meta">
              <span>{{ t('agora', 'Run ID:') }} {{ lotteryStatus.run.id }}</span>
              <span
                >{{ t('agora', 'Status:') }} {{ getStatusLabel(lotteryStatus.run.status) }}</span
              >
              <span>
                {{
                  n(
                    'agora',
                    'Selected: {count} user',
                    'Selected: {count} users',
                    lotteryStatus.run.selection_count || 0,
                    { count: lotteryStatus.run.selection_count || 0 }
                  )
                }}
              </span>
            </div>
            <div class="results-grid">
              <div
                v-for="selection in lotteryStatus.run.selections || []"
                :key="selection.id"
                class="result-item"
              >
                <span class="rank">#{{ selection.rank }}</span>
                <span class="user">{{ selection.selected_user_id || 'Unknown' }}</span>
                <span class="status" :class="selection.status">
                  {{ getSelectionStatusLabel(selection.status) }}
                </span>
                <span v-if="selection.accepted_at" class="accepted-date">
                  {{ new Date(selection.accepted_at * 1000).toLocaleDateString() }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Reset to everyone option -->
        <div class="config-group reset-group">
          <button class="reset-button" :disabled="isLotteryLocked" @click="resetParticipation">
            {{ t('agora', 'Reset to everyone') }}
          </button>
          <span class="hint">
            {{ t('agora', 'Remove participation restrictions') }}
          </span>
        </div>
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
                  : t('agora', 'Allowed actions')
              }}
            </label>
            <div class="level-bulk-actions">
              <button
                type="button"
                class="bulk-btn"
                :disabled="isLotteryLocked || participationLevel === PARTICIPATION_ALL"
                @click="setAllParticipationLevels(true)"
              >
                {{ t('agora', 'Select all') }}
              </button>
              <span class="bulk-sep">·</span>
              <button
                type="button"
                class="bulk-btn"
                :disabled="isLotteryLocked || participationLevel === PARTICIPATION_NONE"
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
              :class="{ 'is-disabled': isLotteryLocked }"
            >
              <input
                type="checkbox"
                :checked="hasParticipationLevel(opt.value)"
                :disabled="isLotteryLocked"
                @change="toggleParticipationLevel(opt.value)"
              />
              <span class="level-label">{{ t('agora', opt.label) }}</span>
            </label>
          </div>

          <div v-if="participationLevel === PARTICIPATION_NONE" class="level-warning">
            ⚠️ {{ t('agora', 'No actions allowed') }}
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================
					ACCESS SECTION
					============================================================ -->
    <div class="participation-section shares-section">
      <div class="section-header">
        <h3>{{ t('agora', 'Access') }}</h3>
        <div class="section-badge">
          <span class="badge">{{ sharesStore.active.length }} {{ t('agora', 'shares') }}</span>
        </div>
      </div>
      <p class="section-desc">
        {{ t('agora', 'Manage individual and public shares') }}
      </p>

      <ShareList class="shares effective" />
      <SharesListUnsent class="shares unsent" />
      <SharesListLocked class="shares" />
    </div>

    <!-- ============================================================
						LOTTERY CONFIRMATION DIALOG
						============================================================ -->
    <NcDialog
      v-if="showLotteryConfirm"
      :name="t('agora', 'Run lottery?')"
      @closing="showLotteryConfirm = false"
    >
      <p>{{ confirmMessage }}</p>

      <template #actions>
        <NcButton @click="showLotteryConfirm = false">
          {{ t('agora', 'Cancel') }}
        </NcButton>
        <NcButton type="primary" @click="confirmLottery">
          {{ t('agora', 'Continue') }}
        </NcButton>
      </template>
    </NcDialog>
  </div>
</template>
<style lang="scss" scoped>
/* ============================================================
   SHELL
	   ============================================================ */
.sidebar-participation {
  display: flex;
  flex-direction: column;
  gap: 16px;

  .participation-header {
    h2 {
      font-size: 18px;
      font-weight: 700;
      margin: 0;
      color: var(--color-main-text);
    }
    .subtitle {
      font-size: 13px;
      color: var(--color-text-maxcontrast);
      margin: 4px 0 0;
    }
  }
}

/* ============================================================
       SECTIONS (white cards)
       ============================================================ */
.participation-section {
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: var(--border-radius-large);
  padding: 16px;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);

  .section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 4px;

    h3 {
      font-size: 15px;
      font-weight: 600;
      margin: 0;
      color: var(--color-main-text);
    }

    .badge {
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
      background: var(--color-primary-element);
      color: var(--color-primary-text);
      padding: 2px 10px;
      border-radius: var(--border-radius-pill);
      letter-spacing: 0.5px;
      white-space: nowrap;
    }
  }

  .section-desc {
    font-size: 12px;
    color: var(--color-text-maxcontrast);
    margin: 0 0 12px;
  }
}

/* ============================================================
       CONFIG PANELS (inset)
       ============================================================ */
.config-panel {
  margin-top: 12px;
  padding: 12px;
  background: var(--color-background-dark);
  border: 1px solid var(--color-border);
  border-radius: var(--border-radius);

  .config-group {
    margin-bottom: 14px;

    &:last-child {
      margin-bottom: 0;
    }

    label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      margin-bottom: 6px;
      color: var(--color-main-text);
    }

    .hint {
      display: block;
      font-size: 12px;
      color: var(--color-text-maxcontrast);
      margin-top: 4px;
    }
  }

  .reset-group {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid var(--color-border);

    .reset-button {
      padding: 6px 14px;
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);
      background: var(--color-main-background);
      color: var(--color-main-text);
      font-size: 13px;
      font-weight: 600;
      cursor: pointer;

      &:hover:not(:disabled) {
        border-color: var(--color-primary-element);
      }

      &:disabled {
        opacity: 0.5;
        cursor: not-allowed;
      }
    }
  }
}

/* ============================================================
       PARTICIPATION LEVEL (bitmask) — single global panel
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

/* ============================================================
       LOTTERY STATUS / ACTIONS / RESULTS
	       ============================================================ */
.lottery-status {
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px solid var(--color-border);

  .status-loading {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px;
    border-radius: var(--border-radius);
    color: var(--color-text-maxcontrast);
    font-size: 13px;
  }

  .status-display {
    .status-info {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 10px;
      flex-wrap: wrap;

      .status-label {
        font-weight: 600;
        color: var(--color-text-maxcontrast);
        font-size: 13px;
      }

      .status-value {
        font-weight: 600;
        padding: 2px 12px;
        border-radius: var(--border-radius-pill);
        font-size: 12px;
        background: var(--color-background-hover);
        color: var(--color-main-text);
        border: 1px solid var(--color-border);

        &.not_run {
          color: var(--color-text-maxcontrast);
        }
        &.running {
          color: var(--color-info-text);
          background: var(--color-info-hover);
          border-color: var(--color-info);
        }
        &.completed,
        &.validated {
          color: var(--color-success-text);
          background: var(--color-success-hover);
          border-color: var(--color-success);
        }
        &.failed {
          color: var(--color-error-text);
          background: var(--color-error-hover);
          border-color: var(--color-error);
        }
        &.cancelled {
          color: var(--color-warning-text);
          background: var(--color-warning-hover);
          border-color: var(--color-warning);
        }
      }

      .validation-badge {
        font-weight: 600;
        color: var(--color-success-text);
        background: var(--color-success-hover);
        padding: 2px 10px;
        border-radius: var(--border-radius-pill);
        font-size: 12px;
      }

      .pool-size {
        font-size: 12px;
        color: var(--color-text-maxcontrast);
        background: var(--color-background-hover);
        padding: 2px 10px;
        border-radius: var(--border-radius-pill);
      }
    }

    .lottery-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin: 10px 0;

      .action-button {
        padding: 6px 14px;
        border: 1px solid transparent;
        border-radius: var(--border-radius);
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;

        &:disabled {
          opacity: 0.5;
          cursor: not-allowed;
        }

        &.run {
          background: var(--color-primary-element);
          color: var(--color-primary-text);

          &:hover:not(:disabled) {
            background: var(--color-primary-element-hover);
          }
        }
        &.validate {
          background: var(--color-success);
          color: var(--color-success-text);
        }
        &.cancel {
          background: var(--color-error);
          color: var(--color-error-text);
        }
        &.view,
        &.info {
          background: var(--color-main-background);
          border-color: var(--color-border);
          color: var(--color-main-text);

          &:hover:not(:disabled) {
            border-color: var(--color-primary-element);
          }
        }
        &.reset {
          background: var(--color-warning);
          color: var(--color-warning-text);
        }
      }

      .validate-action,
      .cancelled-actions,
      .validated-info,
      .running-info {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        width: 100%;
        align-items: center;
      }

      .validated-info {
        padding: 8px 12px;
        border-radius: var(--border-radius);
        background: var(--color-success-hover);
        border: 1px solid var(--color-success);

        .success-message {
          color: var(--color-success-text);
          font-weight: 600;
          font-size: 13px;
        }
      }

      .running-info {
        padding: 8px 12px;
        border-radius: var(--border-radius);
        background: var(--color-info-hover);
        border: 1px solid var(--color-info);
        color: var(--color-info-text);
        font-weight: 500;
      }

      .cancelled-actions .info-message {
        padding: 6px 12px;
        background: var(--color-warning-hover);
        color: var(--color-warning-text);
        border-radius: var(--border-radius);
        font-size: 13px;
        border: 1px solid var(--color-warning);
      }
    }

    .pool-info {
      margin: 8px 0;

      .pool-details {
        margin-top: 8px;
        padding: 12px;
        background: var(--color-background-hover);
        border: 1px solid var(--color-border);
        border-radius: var(--border-radius);

        p {
          margin: 4px 0;
          font-size: 13px;
          color: var(--color-main-text);
        }

        .warning {
          color: var(--color-warning-text);
          background: var(--color-warning-hover);
          padding: 6px 10px;
          border-radius: var(--border-radius);
          margin-top: 6px;
          font-weight: 600;
        }
      }
    }
  }
}

/* ============================================================
       LOCKED / RESULTS
	       ============================================================ */
.locked-notification {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  margin-bottom: 12px;
  background: var(--color-warning-hover);
  color: var(--color-warning-text);
  border: 1px solid var(--color-warning);
  border-radius: var(--border-radius);
  font-size: 13px;
  font-weight: 600;

  .lock-icon {
    font-size: 18px;
  }
}

.results-display {
  margin-top: 10px;
  padding: 12px;
  background: var(--color-main-background);
  border: 1px solid var(--color-border);
  border-radius: var(--border-radius);

  h4 {
    margin: 0 0 10px;
    font-size: 14px;
    font-weight: 600;
    color: var(--color-main-text);
  }

  .results-meta {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    font-size: 12px;
    color: var(--color-text-maxcontrast);
    margin-bottom: 10px;

    span {
      background: var(--color-background-hover);
      padding: 2px 8px;
      border-radius: var(--border-radius);
    }
  }

  .results-grid {
    display: grid;
    gap: 4px;
    max-height: 300px;
    overflow-y: auto;

    .result-item {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 4px 10px;
      background: var(--color-background-hover);
      border: 1px solid var(--color-border);
      border-radius: var(--border-radius);

      .rank {
        font-weight: 700;
        color: var(--color-text-maxcontrast);
        min-width: 28px;
        font-size: 12px;
      }

      .user {
        flex: 1;
        color: var(--color-main-text);
        font-weight: 500;
        font-size: 13px;
      }

      .status {
        font-size: 11px;
        padding: 1px 10px;
        border-radius: var(--border-radius-pill);
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.4px;

        &.pending {
          background: var(--color-warning-hover);
          color: var(--color-warning-text);
        }
        &.accepted {
          background: var(--color-success-hover);
          color: var(--color-success-text);
        }
        &.declined {
          background: var(--color-error-hover);
          color: var(--color-error-text);
        }
        &.expired {
          background: var(--color-background-dark);
          color: var(--color-text-maxcontrast);
        }
      }

      .accepted-date {
        font-size: 11px;
        color: var(--color-text-maxcontrast);
      }
    }
  }
}

/* ============================================================
       SPINNER
	       ============================================================ */
.spinner {
  display: inline-block;
  width: 14px;
  height: 14px;
  border: 2px solid var(--color-border-dark);
  border-top-color: var(--color-primary-element);
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
