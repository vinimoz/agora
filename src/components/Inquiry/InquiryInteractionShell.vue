
<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
  <NcAppSidebar
    v-if="target === 'panel' && isOpen"
    :name="inquiry?.title || t('agora', 'Inquiry')"
    @close="close"
  >
    <InquiryModalBody
      :inquiry="inquiry"
      :mode="mode"
    />
  </NcAppSidebar>

  <NcDialog
    v-else-if="(target === 'dialog' || target === 'modal') && isOpen"
    :name="inquiry?.title || t('agora', 'Inquiry')"
    size="large"
    @closing="close"
  >
    <InquiryModalBody
      :inquiry="inquiry"
      :mode="mode"
    />

    <template #actions>
      <NcButton
        type="primary"
        @click="openFullInquiry"
      >
        {{ t("agora", "View full") }}
      </NcButton>
    </template>
  </NcDialog>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { useRouter } from "vue-router";
import { t } from "@nextcloud/l10n";
import NcAppSidebar from "@nextcloud/vue/components/NcAppSidebar";
import NcDialog from "@nextcloud/vue/components/NcDialog";
import NcButton from "@nextcloud/vue/components/NcButton";
import InquiryModalBody from "./InquiryModalBody.vue";
import type { Inquiry } from "../../Types/index.ts";

const router = useRouter();

const isOpen = ref(false);
const target = ref<"panel" | "dialog" | "modal">("dialog");
const inquiry = ref<Inquiry | null>(null);
const mode = ref<"view" | "edit">("view");

function open(payload: {
  inquiry: Inquiry;
  target: "panel" | "dialog" | "modal";
}) {
  if (!payload?.inquiry) return;
  inquiry.value = payload.inquiry;
  target.value = payload.target;
  mode.value = "view";
  isOpen.value = true;
}

function close() {
  isOpen.value = false;
  inquiry.value = null;
}

function openFullInquiry() {
  const id = inquiry.value?.id;
  if (!id) return;
  router.push({ name: "inquiry", params: { id } });
  close();
}

defineExpose({ open, close });
</script>
