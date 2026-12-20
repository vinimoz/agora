<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { emit, subscribe, unsubscribe } from '@nextcloud/event-bus'
import { t } from '@nextcloud/l10n'

import NcAppSidebar from '@nextcloud/vue/components/NcAppSidebar'
import NcAppSidebarTab from '@nextcloud/vue/components/NcAppSidebarTab'
import { Event } from '../Types/index.ts'

import { InquiryGeneralIcons } from '../utils/icons.ts'
import {
  SideBarTabConfigurationInquiryGroup,
  SideBarTabAccessInquiryGroup,
  SideBarTabGroupMisc,
} from '../components/SideBar/index.js'
import { useInquiryGroupStore } from '../stores/inquiryGroup.ts'
import {
  createInquiryGroupContext,
  canModifyInquiryGroup,
  canShare,
  canViewInquiryGroup,
} from '../utils/permissions.ts'

const showSidebar = ref(window.innerWidth > 920)
const activeTab = ref(t('agora', 'Comments').toLowerCase())

const groupStore = useInquiryGroupStore()
const groupContext = computed(() => (groupStore.id ? createInquiryGroupContext(groupStore) : null))

const onSidebarToggle = (payload: { open?: boolean; activeTab?: string }) => {
  showSidebar.value = payload?.open ?? !showSidebar.value
  activeTab.value = payload?.activeTab ?? activeTab.value
}
const onSidebarChangeTab = (payload: { activeTab?: string }) => {
  activeTab.value = payload?.activeTab ?? activeTab.value
}

onMounted(() => {
  subscribe(Event.SidebarToggle, onSidebarToggle)
  subscribe(Event.SidebarChangeTab, onSidebarChangeTab)
})
onUnmounted(() => {
  unsubscribe(Event.SidebarToggle, onSidebarToggle)
  unsubscribe(Event.SidebarChangeTab, onSidebarChangeTab)
})

function closeSideBar() {
  showSidebar.value = false
  emit(Event.SidebarToggle, { open: false })
}
</script>

<template>
  <aside>
    <NcAppSidebar
      v-show="showSidebar"
      v-model="activeTab"
      :name="t('agora', 'Details')"
      @close="closeSideBar()"
    >
      <NcAppSidebarTab
        v-if="groupContext && canModifyInquiryGroup(groupContext)"
        id="configuration"
        :order="1"
        :name="t('agora', 'Configuration')"
      >
        <template #icon>
          <component :is="InquiryGeneralIcons.Wrench" />
        </template>
        <SideBarTabConfigurationInquiryGroup />
      </NcAppSidebarTab>

      <NcAppSidebarTab
        v-if="groupContext && canModifyInquiryGroup(groupContext)"
        id="misc"
        :order="2"
        :name="t('agora', 'Settings')"
      >
        <template #icon>
          <component :is="InquiryGeneralIcons.Map" />
        </template>
        <SideBarTabGroupMisc />
      </NcAppSidebarTab>

      <NcAppSidebarTab
        v-if="groupContext && canShare(groupContext)"
        id="sharing"
        :order="3"
        :name="t('agora', 'Access')"
      >
        <template #icon>
          <component :is="InquiryGeneralIcons.Share" />
        </template>
        <SideBarTabAccessInquiryGroup />
      </NcAppSidebarTab>
    </NcAppSidebar>
  </aside>
</template>
