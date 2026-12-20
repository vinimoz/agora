<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate } from 'vue-router'
import { t } from '@nextcloud/l10n'
import type { Inquiry } from '../../Types/index.ts'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'

import CommentAdd from '../Comments/CommentAdd.vue'
import Comments from '../Comments/Comments.vue'
import CommentsIcon from 'vue-material-design-icons/CommentProcessingOutline.vue'

import { useInquiryStore } from '../../stores/inquiry'
import { useCommentsStore } from '../../stores/comments'
import { useParticipationStore } from '../../stores/participation'
import ConfigBox from '../Base/modules/ConfigBox.vue'
import CardDiv from '../Base/modules/CardDiv.vue'

import { canCommentInInquiry, createInquiryContext } from '../../utils/permissions.ts'

const props = defineProps<{ inquiry?: Inquiry }>()

const inquiryStore = useInquiryStore()
const commentsStore = useCommentsStore()
const participationStore = useParticipationStore()

const commentContext = computed(() => (inquiryStore.id ? createInquiryContext(inquiryStore) : null))

const canComposeComment = computed(() =>
  commentContext.value
    ? canCommentInInquiry(commentContext.value, participationStore.participation)
    : false
)

const currentInquiryId = computed(() => props.inquiry?.id ?? inquiryStore.id)

defineOptions({
  inheritAttrs: false,
})

const emptyContentProps = {
  name: t('agora', 'No comments'),
  description: t('agora', 'Be the first.'),
}

const showEmptyContent = computed(() => commentsStore.comments.length === 0)

onMounted(() => {
  if (currentInquiryId.value) commentsStore.load(currentInquiryId.value)
})

onBeforeRouteUpdate(async () => {
  if (currentInquiryId.value) commentsStore.load(currentInquiryId.value)
})

watch(currentInquiryId, (id) => {
  if (id) commentsStore.load(id)
})

watch([() => inquiryStore.permissions.comment, () => inquiryStore.permissions.seeUsernames], () => {
  if (currentInquiryId.value) commentsStore.load(currentInquiryId.value)
})

onBeforeRouteLeave(() => {
  commentsStore.$reset()
})
</script>

<template>
  <ConfigBox v-if="inquiryStore.permissions.edit" :name="t('agora', 'Configuration')">
    <!--	<ConfigAllowComment @change="inquiryStore.write" />
    <ConfigForceConfidentialComments @change="inquiryStore.write" /> -->
    <CardDiv v-if="!inquiryStore.configuration.allowComment" type="warning">
      {{
        t('agora', 'Comments are disabled, except for owner and delegated inquiry administration.')
      }}
    </CardDiv>
  </ConfigBox>

  <CommentAdd v-if="canComposeComment" />
  <Comments v-if="!showEmptyContent" :inquiry-only="true" />

  <NcEmptyContent v-else v-bind="emptyContentProps">
    <template #icon>
      <CommentsIcon />
    </template>
  </NcEmptyContent>
</template>
