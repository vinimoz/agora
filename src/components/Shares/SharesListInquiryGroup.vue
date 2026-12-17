<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import { SEARCH_TYPE_GROUPS, SEARCH_TYPE_USERS } from '../../Types/index.ts'
import { t } from '@nextcloud/l10n'
import type { User } from '../../Types/index.ts'
import ShareIcon from 'vue-material-design-icons/ShareVariant.vue'

import { ConfigBox } from '../Base/index.ts'
import ShareItem from './ShareItem.vue'
import UserSearch from '../User/UserSearch.vue'

import { useSharesStore } from '../../stores/shares.ts'
import { showError } from '@nextcloud/dialogs'

const sharesStore = useSharesStore()
const { info } = defineProps<{
  info?: string
}>()

const configBoxProps = {
  sharesList: {
    name: t('agora', 'Shares'),
  },
}

async function addShare(user: User) {
  try {
    await sharesStore.add(user, 'inquiryGroup')
  } catch {
    showError(t('agora', 'Error while adding share'))
  }
}
</script>

<template>
  <ConfigBox v-bind="configBoxProps.sharesList" :info="info">
    <template #icon>
      <ShareIcon />
    </template>

    <UserSearch
      class="add-share"
      :aria-label="t('agora', 'Add shares')"
      :placeholder="t('agora', 'Type to add an individual share')"
      :search-types="[SEARCH_TYPE_USERS, SEARCH_TYPE_GROUPS]"
      @user-selected="(user: User) => addShare(user)"
    />

    <div v-if="sharesStore.shares" class="shares-list shared">
      <TransitionGroup tag="div" name="list" :css="false">
        <ShareItem v-for="share in sharesStore.active" :key="share.id" :share="share" />
      </TransitionGroup>
    </div>
  </ConfigBox>
</template>

<style lang="scss">
.shares-list.shared {
  border-top: 1px solid var(--color-border);
  padding-top: 24px;
  margin-top: 16px;
}
</style>
