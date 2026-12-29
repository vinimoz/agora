<!--
  - SPDX-FileCopyrightText: 2024 Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed } from 'vue'
import { t, n } from '@nextcloud/l10n'
import { emit } from '@nextcloud/event-bus'
import { DateTime } from 'luxon'

import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'

import { useInquiryStore } from '../../stores/inquiry'
import { useParticipationStore } from '../../stores/participation'
import { useSessionStore } from '../../stores/session'
import { Event } from '../../Types/index.ts'

import { InquiryGeneralIcons, StatusIcons } from '../../utils/icons.ts'
import {
  createInquiryContext,
  canEdit,
  canVoteInInquiry,
  canCommentInInquiry,
  canAccessOptionsInInquiry,
  canCreateInInquiry,
  canParticipateInInquiry,
} from '../../utils/permissions.ts'

import BadgeDiv from '../Base/modules/BadgeDiv.vue'
import CardDiv from '../Base/modules/CardDiv.vue'

const inquiryStore = useInquiryStore()
const participationStore = useParticipationStore()
const sessionStore = useSessionStore()

// Permission context (same pattern as SideBarTabComments)
const context = computed(() => (inquiryStore.id ? createInquiryContext(inquiryStore) : null))

// ── Role / identity ────────────────────────────────────────────
const isOwner = computed(() => inquiryStore.currentUserStatus?.isOwner ?? false)
const isModerator = computed(() => sessionStore.currentUser?.isModerator ?? false)
const isAdmin = computed(() => sessionStore.currentUser?.isAdmin ?? false)
const isEditor = computed(() => (context.value ? canEdit(context.value) : false))

const userRoleLabel = computed(() => {
  if (isOwner.value) return t('agora', 'Owner')
  if (isModerator.value) return t('agora', 'Moderator')
  if (isAdmin.value) return t('agora', 'Administrator')
  if (isEditor.value) return t('agora', 'Editor')
  return t('agora', 'Participant')
})

// ── Effective permissions ──────────────────────────────────────
// Derived from the participation policy; fall back to context-only
// checks when no policy is loaded.
const rights = computed(() => {
  const policy = participationStore.participation
  const ctx = context.value
  if (!ctx) {
    return {
      canParticipate: false,
      canVote: false,
      canComment: false,
      canAccessOptions: false,
      canCreate: false,
    }
  }
  return {
    canParticipate: canParticipateInInquiry(ctx, policy),
    canVote: canVoteInInquiry(ctx, policy),
    canComment: canCommentInInquiry(ctx, policy),
    canAccessOptions: canAccessOptionsInInquiry(ctx, policy),
    canCreate: canCreateInInquiry(ctx, policy),
  }
})

const permissionRows = computed(() => [
  { key: 'vote', label: t('agora', 'Vote'), allowed: rights.value.canVote },
  { key: 'comment', label: t('agora', 'Comment'), allowed: rights.value.canComment },
  { key: 'options', label: t('agora', 'Add options'), allowed: rights.value.canAccessOptions },
  { key: 'create', label: t('agora', 'Create inquiries'), allowed: rights.value.canCreate },
])

// ── Participation policy summary ───────────────────────────────
const policyType = computed(() => participationStore.participationType)
const hasPolicy = computed(() => participationStore.hasPolicy)

const isPendingLotterySelectee = computed(
  () => isLottery.value && lotteryStatus.value === 'pending'
)

const policyLabel = computed(() => {
  const map: Record<string, string> = {
    none: t('agora', 'No participation policy'),
    everyone: t('agora', 'Everyone'),
    users: t('agora', 'Selected users'),
    groups: t('agora', 'Selected groups'),
    lottery: t('agora', 'Lottery'),
  }
  return map[policyType.value] ?? policyType.value
})

// Why the user cannot participate (when they can't)
const denialReason = computed(() => {
  const status = participationStore.participationStatus
  if (status.canParticipate) return null
  if (!hasPolicy.value) return null // ← no policy = nothing to deny

  const reasonMap: Record<string, string> = {
    lottery_pending_acceptance: t(
      'agora',
      'You were selected in the lottery but have not accepted yet.'
    ),
    not_selected: t('agora', 'You were not selected in the lottery.'),
    no_policy: t('agora', 'No participation policy is configured.'),
    denied: t('agora', 'You are not allowed to participate in this inquiry.'),
  }
  return reasonMap[status.reason] ?? t('agora', 'You cannot participate in this inquiry.')
})

// ── Lottery state ──────────────────────────────────────────────
const isLottery = computed(() => participationStore.isLottery)
const lotteryStatus = computed(() => participationStore.lotterySelectionStatus)
const selection = computed(() => participationStore.currentUserSelection)
const expiresAt = computed(() => participationStore.lotterySelectionExpiresAt)

const expiryRelative = computed(() => {
  if (!expiresAt.value) return null
  return DateTime.fromMillis(expiresAt.value).toRelative()
})

const expiryAbsolute = computed(() => {
  if (!expiresAt.value) return null
  return DateTime.fromMillis(expiresAt.value).toLocaleString(DateTime.DATETIME_MED)
})

const lotteryModeLabel = computed(() => {
  const mode = participationStore.lotteryMode
  return mode === 'groups' ? t('agora', 'by group') : t('agora', 'by user')
})

// ── Actions ────────────────────────────────────────────────────
// These call the ParticipationAPI via the store. Adjust the method
// names to whatever your backend exposes — see note below.
async function acceptSelection() {
  if (!selection.value) return
  try {
    await participationStore.acceptLotterySelection('inquiry', inquiryStore.id, selection.value.id)
  } catch (error) {
    console.error('[SideBarTabAbout] accept selection failed', error)
  }
}

async function declineSelection() {
  if (!selection.value) return
  try {
    await participationStore.declineLotterySelection('inquiry', inquiryStore.id, selection.value.id)
  } catch (error) {
    console.error('[SideBarTabAbout] decline selection failed', error)
  }
}
</script>

<template>
  <div v-if="!context" class="about-empty">
    <NcEmptyContent :name="t('agora', 'No information')" />
  </div>

  <div v-else class="about-tab">
    <!-- ── Lottery decision card (primary, when pending) ─────── -->
    <CardDiv
      v-if="isLottery && lotteryStatus === 'pending'"
      type="info"
      class="lottery-card lottery-card--pending"
    >
      <div class="lottery-card__header">
        <component :is="InquiryGeneralIcons.Trophy" :size="20" />
        <h3 class="lottery-card__title">
          {{ t('agora', 'You have been selected') }}
        </h3>
      </div>

      <p class="lottery-card__body">
        {{
          t(
            'agora',
            'You were selected in the lottery for this inquiry ({mode}). Accept to participate.',
            { mode: lotteryModeLabel }
          )
        }}
      </p>

      <div v-if="selection?.rank" class="lottery-card__meta">
        <BadgeDiv>
          <template #icon>
            <component :is="StatusIcons.Trophy" :size="16" />
          </template>
          {{ t('agora', 'Rank {rank}', { rank: selection.rank }) }}
        </BadgeDiv>
        <BadgeDiv v-if="expiryRelative">
          <template #icon>
            <component :is="StatusIcons.Expiration" :size="16" />
          </template>
          <span :title="expiryAbsolute">
            {{ t('agora', 'Expires {when}', { when: expiryRelative }) }}
          </span>
        </BadgeDiv>
      </div>

      <div class="lottery-card__actions">
        <NcButton type="primary" @click="acceptSelection">
          {{ t('agora', 'Accept selection') }}
        </NcButton>
        <NcButton type="tertiary" @click="declineSelection">
          {{ t('agora', 'Decline') }}
        </NcButton>
      </div>
    </CardDiv>

    <!-- ── Accepted confirmation ─────────────────────────────── -->
    <NcNoteCard
      v-else-if="isLottery && lotteryStatus === 'accepted'"
      type="success"
      class="lottery-card lottery-card--accepted"
    >
      <p>
        {{ t('agora', 'You accepted your lottery slot. You can now participate.') }}
      </p>
    </NcNoteCard>

    <!-- ── Declined / expired notice ─────────────────────────── -->
    <NcNoteCard
      v-else-if="isLottery && (lotteryStatus === 'declined' || lotteryStatus === 'expired')"
      :type="lotteryStatus === 'expired' ? 'warning' : 'info'"
      class="lottery-card"
    >
      <p v-if="lotteryStatus === 'declined'">
        {{ t('agora', 'You declined your lottery slot.') }}
      </p>
      <p v-else>
        {{ t('agora', 'Your lottery slot expired before you accepted it.') }}
      </p>
    </NcNoteCard>

    <!-- ── Role & status ─────────────────────────────────────── -->
    <section class="about-section">
      <h3 class="about-section__title">
        {{ t('agora', 'Your status') }}
      </h3>

      <BadgeDiv>
        <template #icon>
          <component :is="StatusIcons.AccountMultiple" :size="16" />
        </template>
        {{ t('agora', 'Role:') }} {{ userRoleLabel }}
      </BadgeDiv>

      <BadgeDiv v-if="isOwner">
        <template #icon>
          <component :is="StatusIcons.Owner" :size="16" />
        </template>
        {{ t('agora', 'You own this inquiry') }}
      </BadgeDiv>

      <BadgeDiv v-if="hasPolicy">
        <template #icon>
          <component :is="InquiryGeneralIcons.Gavel" :size="16" />
        </template>
        {{ t('agora', 'Participation:') }} {{ policyLabel }}
      </BadgeDiv>
    </section>

    <!-- ── Denial reason ─────────────────────────────────────── -->
    <NcNoteCard
      v-if="
        hasPolicy &&
        denialReason &&
        !isPendingLotterySelectee &&
        lotteryStatus !== 'accepted' &&
        inquiryStore.currentUserStatus.participationLevel === 0
      "
      type="warning"
      class="about-section__notice"
    >
      <p>{{ denialReason }}</p>
    </NcNoteCard>

    <!-- ── Effective permissions ─────────────────────────────── -->
    <section class="about-section">
      <h3 class="about-section__title">
        {{ t('agora', 'What you can do') }}
      </h3>

      <ul class="permission-list">
        <li
          v-for="row in permissionRows"
          :key="row.key"
          class="permission-list__item"
          :class="{ 'is-allowed': row.allowed, 'is-denied': !row.allowed }"
        >
          <component
            :is="row.allowed ? StatusIcons.Check : StatusIcons.Close"
            :size="16"
            class="permission-list__icon"
          />
          <span>{{ row.label }}</span>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped lang="scss">
.about-tab {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 4px 0;
}

.about-section {
  display: flex;
  flex-direction: column;
  gap: 6px;

  &__title {
    font-size: 11px;
    font-weight: 600;
    color: var(--color-text-lighter);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin: 0 0 4px;
  }

  &__notice {
    margin: 0;
  }
}

/* ── Lottery cards ─────────────────────────────────────────── */
.lottery-card {
  &__header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
  }

  &__title {
    font-size: 15px;
    font-weight: 600;
    margin: 0;
  }

  &__body {
    margin: 0 0 12px;
    font-size: 13px;
    line-height: 1.5;
  }

  &__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-bottom: 12px;
  }

  &__actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }
}

/* ── Permissions checklist ─────────────────────────────────── */
.permission-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 4px;

  &__item {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    padding: 4px 8px;
    border-radius: 6px;

    &.is-allowed {
      color: var(--color-main-text);

      .permission-list__icon {
        color: var(--color-success);
      }
    }

    &.is-denied {
      color: var(--color-text-lighter);

      .permission-list__icon {
        color: var(--color-text-lighter);
        opacity: 0.6;
      }
    }
  }

  &__icon {
    flex-shrink: 0;
  }
}

.about-empty {
  padding: 24px 0;
}
</style>
