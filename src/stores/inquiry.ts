/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { defineStore } from 'pinia'
import domPurify from 'dompurify'
import { marked } from 'marked'
import { gfmHeadingId } from 'marked-gfm-heading-id'
import { t } from '@nextcloud/l10n'
import { showError } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { AxiosError } from '@nextcloud/axios'
import { Logger } from '../helpers/index.ts'
import { PublicAPI, InquiriesAPI } from '../Api/index.ts'
import { createDefault, Event, User, UserType } from '../Types/index.ts'

import { useInquiriesStore } from './inquiries.ts'
import { useSessionStore } from './session.ts'
import { useOptionsStore } from './options.ts'
import { useSubscriptionStore } from './subscription.ts'
import { useSharesStore } from './shares.ts'
import { useSupportsStore } from './supports.ts'
import { useCommentsStore } from './comments.ts'
import { useSupportEngineStore } from './supportEngine.ts'
import { useAttachmentsStore } from './attachments.ts'
import { useAppSettingsStore } from '../stores/appSettings.ts'
import { useSupportResultStore } from './supportResult.ts'
import { useParticipationStore } from './participation.ts'
import type { ParticipationPolicy } from '../Types/participation.types.ts'

import type {
  Inquiry,
  InquiryType,
  VisibilityType,
  ModerationWorkflowStatus,
  InquiryWorkflowStatus,
} from '@/Types'

const markedPrefix = {
  prefix: 'desc-',
}

export const useInquiryStore = defineStore('inquiry', {
  state: (): Inquiry => ({
    id: 0,
    type: 'proposal',
    family: '',
    coverId: 0,
    title: '',
    description: '',
    descriptionSafe: '',
    parentId: null,
    locationId: 0,
    categoryId: 0,
    owner: createDefault<User>(),
    ownedGroup: '',
    inquiryGroups: [],
    childs: [],
    miscFields: {},
    configuration: {
      visibility: 'private',
      autoReminder: false,
      expire: 0,
      forceConfidentialComments: false,
      allowComment: null,
      supportFeature: 'none',
      supportEngine: [],
      visibilityGroups: [],
      visibilityUsers: [],
    },
    status: {
      moderationStatus: 'draft',
      inquiryStatus: 'draft',
      lastInteraction: 0,
      created: 0,
      isAnonymous: false,
      isArchived: false,
      isExpired: false,
      relevantThreshold: 0,
      deletionDate: 0,
      archivedDate: 0,
      supportResult: [],
      countParticipants: 0,
      countComments: 0,
      countSupports: 0,
      publicationStatus: 'draft',
      trendingScore: 0,
    },
    currentUserStatus: {
      groupInvitations: [],
      isInvolved: false,
      isShared: false,
      hasSupported: false,
      supportValue: null,
      isLocked: false,
      isLoggedIn: false,
      isOwner: false,
      shareToken: '',
      userId: '',
      userRole: '' as UserType,
      countInquiries: 0,
      orphanedInquiries: 0,
    },
    permissions: {
      view: false,
      edit: false,
      delete: false,
      archive: false,
      support: false,
      comment: false,
      addShares: false,
      addSharesExternal: false,
      changeForeignInquiries: false,
      changeOwner: false,
      reorderOptions: false,
      seeResults: false,
      seeUsernames: false,
      subscribe: true,
      takeOver: false,
      deanonymize: false,
      addOptions: false,
      confirmOptions: false,
      clone: false,
    },
    revealParticipants: false,
    sortParticipants: 'alphabetical',
    meta: {
      chunking: {
        size: 0,
        loaded: 0,
      },
      status: 'loaded',
    },
  }),

  getters: {
    /** Full, serializable */
    inquiryData(): Inquiry {
      return {
        id: this.id,
        type: this.type,
        family: this.family,
        coverId: this.coverId,
        title: this.title,
        description: this.description,
        descriptionSafe: this.descriptionSafe,
        parentId: this.parentId,
        locationId: this.locationId,
        categoryId: this.categoryId,
        owner: this.owner,
        ownedGroup: this.ownedGroup,
        inquiryGroups: this.inquiryGroups,
        childs: this.childs,
        miscFields: this.miscFields,
        configuration: this.configuration,
        status: this.status,
        currentUserStatus: this.currentUserStatus,
        permissions: this.permissions,
        revealParticipants: this.revealParticipants,
        sortParticipants: this.sortParticipants,
        meta: this.meta,
      }
    },

    isConfirmationAllowed(state): boolean {
      return state.permissions.confirmOptions || !this.isClosed
    },

    isOptionCloneAllowed(state): boolean {
      return !this.isClosed && state.permissions.edit
    },

    // In the getters section, replace the isClosed getter with:y

    isClosed(state): boolean {
      const now = Math.floor(Date.now() / 1000)
      const expire = state.configuration?.expire ?? 0
      return state.status.isExpired || (expire > 0 && expire < now)
    },

    isGroupRestricted(state): boolean {
      return (
        state.configuration.visibility === 'groups' &&
        (state.configuration.visibilityGroups?.length ?? 0) > 0
      )
    },

    /**
     * Check if the current user belongs to the inquiry's owned group.
     * Returns true if no ownedGroup is set (no restriction),
     * otherwise checks if the current user's groups include the ownedGroup.
     */

    isCurrentUserInAnyVisibilityGroup(): boolean {
      const groups = this.configuration.visibilityGroups ?? []
      if (groups.length === 0) return true
      const userGroups = useSessionStore().currentUser?.groups ?? []
      return groups.some((g) => userGroups.includes(g))
    },

    descriptionMarkDown(state): string {
      marked.use(gfmHeadingId(markedPrefix))
      return domPurify.sanitize(marked.parse(state.description).toString())
    },
  },

  actions: {
    syncToCollectionStore(): void {
      if (this.id === 0) return
      const inquiriesStore = useInquiriesStore()
      inquiriesStore.addInquiryToStore(this.inquiryData)
    },

    syncDeletionToCollectionStore(): void {
      if (this.id === 0) return
      const inquiriesStore = useInquiriesStore()
      inquiriesStore.inquiries = inquiriesStore.inquiries.filter((i) => i.id !== this.id)
    },

    reset(): void {
      this.$reset()
    },

    updateCommentCount(count: number): void {
      if (this.status) {
        this.status.countComments = count
      }
    },

    async resetInquiry(): Promise<void> {
      const inquiriesStore = useInquiriesStore()
      const sharesStore = useSharesStore()
      const commentsStore = useCommentsStore()
      const optionsStore = useOptionsStore()
      const supportsStore = useSupportsStore()
      const subscriptionStore = useSubscriptionStore()

      this.$reset()
      inquiriesStore.$reset()
      optionsStore.$reset()
      sharesStore.$reset()
      commentsStore.$reset()
      supportsStore.$reset()
      subscriptionStore.$reset()
    },

    async submitInquiry(
      action: 'submit_for_accepted' | 'submit_for_rejected' | 'submit_for_moderate'
    ): Promise<void> {
      const appSettingsStore = useAppSettingsStore()
      try {
        // Optimistic local update
        if (action === 'submit_for_accepted') {
          this.status.moderationStatus = 'accepted'
          this.status.publicationStatus = 'published'
          const firstKey = appSettingsStore.getFirstStatusKeyByInquiryType(this.type)
          this.status.inquiryStatus = (firstKey ?? 'draft') as InquiryWorkflowStatus
          this.configuration.visibility = 'everyone'
        } else if (action === 'submit_for_rejected') {
          this.status.moderationStatus = 'rejected'
          this.status.publicationStatus = 'draft'
          this.status.inquiryStatus = 'rejected'
          this.configuration.visibility = 'private'
        } else if (action === 'submit_for_moderate') {
          this.status.moderationStatus = 'pending'
          this.status.publicationStatus = 'pending'
          this.status.inquiryStatus = 'waiting_approval'
          this.configuration.visibility = 'private'
        }

        const response = await InquiriesAPI.submitInquiry(this.id, action)
        if (response?.data?.inquiry) {
          const inquiry = response.data.inquiry
          this.$patch((state) => {
            Object.assign(state, inquiry)
          })
        } else if (!response || !response.data) {
          this.$reset()
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error submitting inquiry', { error, action })
        throw error
      }
    },

    async loadByToken(token: string): Promise<void> {
      this.meta.status = 'loading'
      const sharesStore = useSharesStore()
      const commentsStore = useCommentsStore()
      const attachmentsStore = useAttachmentsStore()
      const subscriptionStore = useSubscriptionStore()
      const participationStore = useParticipationStore() // ← add

      try {
        const response = await PublicAPI.getInquiry(token)
        const inquiry = response.data.inquiry
        this.$patch((state) => {
          Object.assign(state, inquiry)
        })

        const data = response.data as typeof response.data & {
          attachments?: typeof attachmentsStore.attachments
          participationPolicies?: ParticipationPolicy[]
        }

        sharesStore.shares = response.data.shares ?? []
        commentsStore.comments = response.data.comments ?? []
        subscriptionStore.subscribed = response.data.subscribed ?? false
        attachmentsStore.attachments = data.attachments ?? []

        // ← add: sync participation policy for public shares
        const policies = data.participationPolicies
        if (Array.isArray(policies) && policies.length > 0) {
          participationStore.$patch({ participation: policies[0] })
        } else {
          participationStore.$patch({ participation: null })
        }

        this.meta.status = 'loaded'
      } catch (error) {
        this.meta.status = 'error'
        Logger.error('Error loading public inquiry', { error, token })
        throw error
      }
    },
    async load(inquiryId: number | null = null): Promise<unknown> {
      const sessionStore = useSessionStore()
      const optionsStore = useOptionsStore()
      const inquiriesStore = useInquiriesStore()
      const sharesStore = useSharesStore()
      const commentsStore = useCommentsStore()
      const attachmentsStore = useAttachmentsStore()
      const subscriptionStore = useSubscriptionStore()
      const supportEngineStore = useSupportEngineStore()
      const supportsStore = useSupportsStore()
      const supportResultStore = useSupportResultStore()

      this.meta.status = 'loading'

      try {
        const response = await (() => {
          if (sessionStore.route.name === 'publicInquiry') {
            return PublicAPI.getInquiry(sessionStore.route.params.token)
          }
          if (sessionStore.route.name === 'inquiry' || sessionStore.route.name === 'page') {
            return InquiriesAPI.getFullInquiry(inquiryId ?? sessionStore.currentInquiryId)
          }
          return Promise.resolve(null)
        })()

        if (!response) {
          this.$reset()
          return
        }
        const inquiry = response.data.inquiry
        this.$patch((state) => {
          Object.assign(state, inquiry)
        })

        const data = response.data as typeof response.data & {
          attachments?: typeof attachmentsStore.attachments
          supportResult?: Parameters<typeof supportResultStore.setResults>[0]
          supportEngine?: Parameters<typeof supportEngineStore.initializeFromInquiry>[1]
        }

        optionsStore.options = response.data.options
        supportsStore.supports = response.data.supports
        sharesStore.shares = response.data.shares
        commentsStore.comments = response.data.comments
        subscriptionStore.subscribed = response.data.subscribed
        attachmentsStore.attachments = data.attachments ?? []
        supportResultStore.setResults(data.supportResult ?? [])
        const participationStore = useParticipationStore()
        const policies = (response.data as { participationPolicies?: ParticipationPolicy[] })
          .participationPolicies
        if (Array.isArray(policies) && policies.length > 0) {
          participationStore.$patch({ participation: policies[0] })
        } else {
          participationStore.$patch({ participation: null })
        }

        const supportEngine = data.supportEngine ?? []
        await supportEngineStore.initializeFromInquiry(this.id, supportEngine)
        this.configuration.supportEngine = supportEngine

        // this.status.supportResult = response.data.supportResult
        inquiriesStore.setFamilyType(this.family)

        if (sessionStore.currentUser?.id && inquiry.owner?.id === sessionStore.currentUser.id) {
          sessionStore.currentUser.isOwner = true
        } else {
          sessionStore.currentUser.isOwner = false
        }

        this.meta.status = 'loaded'
        return response
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        this.meta.status = 'error'
        Logger.error('Error loading inquiry', { error })
        throw error
      }
    },

    async add(payload: {
      title?: string
      type?: string
      family: string
      ownedGroup?: string
      visibility?: VisibilityType
      description?: string
      parentId?: number
      locationId?: number
      categoryId?: number
      owner?: User
    }): Promise<Inquiry | undefined> {
      const inquiriesStore = useInquiriesStore()

      try {
        const response = await InquiriesAPI.addInquiry({
          title: payload.title ?? '',
          type: payload.type ?? 'proposal',
          family: payload.family,
          parentId: payload.parentId,
          locationId: payload.locationId,
          visibility: payload.visibility ?? 'private',
          categoryId: payload.categoryId,
          description: payload.description,
          owner: payload.owner ?? '',
          ownedGroup: payload.ownedGroup,
        })

        const newInquiry = response.data.inquiry
        if (newInquiry) {
          inquiriesStore.addInquiryToStore(newInquiry)
        }
        return newInquiry
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error adding inquiry:', {
          error,
          payload,
          state: this.$state,
        })
        throw error
      }
    },

    async update(payload: {
      id?: number
      title?: string
      type?: string
      description?: string
      parentId?: number | null
      locationId?: number | null
      categoryId?: number | null
    }): Promise<Inquiry | void> {
      const inquiriesStore = useInquiriesStore()

      const debouncedUpdate = this.$debounce(async () => {
        try {
          const inquiryId = payload.id ?? this.id

          const response = await InquiriesAPI.updateInquiry(inquiryId, {
            title: payload.title,
            type: payload.type as unknown as InquiryType | undefined,
            description: payload.description,
            parentId: payload.parentId ?? undefined,
            locationId: payload.locationId ?? undefined,
            categoryId: payload.categoryId ?? undefined,
          })
          const updatedInquiry = response.data.inquiry
          if (updatedInquiry) {
            const index = inquiriesStore.inquiries.findIndex((inq) => inq.id === updatedInquiry.id)
            if (index !== -1) {
              inquiriesStore.inquiries[index] = updatedInquiry
              inquiriesStore.inquiries = [...inquiriesStore.inquiries]
            }
          }
          return updatedInquiry
        } catch (error) {
          if ((error as AxiosError)?.code === 'ERR_CANCELED') {
            return
          }
          Logger.error('Error updating inquiry', {
            error,
            state: this.$state,
          })
          throw error
        }
      }, 500)

      return debouncedUpdate()
    },

    async updateMiscField(key: string, value: { key: string; value: string }): Promise<void> {
      try {
        await InquiriesAPI.updateMiscField(this.id, { key, value })
        this.miscFields[key] = value
        this.syncToCollectionStore()
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error updating misc field:', {
          error,
          key,
          value,
          state: this.$state,
        })
        throw error
      }
    },

    async setInquiryStatus(status: InquiryWorkflowStatus): Promise<void> {
      try {
        const response = await InquiriesAPI.updateInquiryStatus(this.id, status)
        this.status.inquiryStatus = status
        if (response?.data?.inquiry) {
          const inquiry = response.data.inquiry
          this.$patch((state) => {
            Object.assign(state, inquiry)
          })
          this.syncToCollectionStore()
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error setting inquiry status:', {
          error,
          status,
          state: this.$state,
        })
        throw error
      }
    },

    async setModerationStatus(status: ModerationWorkflowStatus): Promise<void> {
      try {
        await InquiriesAPI.updateModerationStatus(this.id, status)
        this.status.moderationStatus = status
        this.syncToCollectionStore()
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error setting moderation status:', {
          error,
          status,
          state: this.$state,
        })
        throw error
      }
    },

    async lockAnonymous(): Promise<void> {
      try {
        const response = await InquiriesAPI.lockAnonymous(this.id)
        if (response?.data?.inquiry) {
          const inquiry = response.data.inquiry
          this.$patch((state) => {
            Object.assign(state, inquiry)
          })
          this.syncToCollectionStore()
        }
        if (response?.data?.inquiry) {
          const inquiry = response.data.inquiry
          this.$patch((state) => {
            Object.assign(state, inquiry)
          })

          this.syncToCollectionStore()
        } else {
          this.status.isAnonymous = true
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error locking inquiry to anonymous:', {
          error,
          state: this.$state,
        })
        throw error
      }
    },

    async write(): Promise<void> {
      const debouncedWrite = this.$debounce(async () => {
        if (this.title === '') {
          showError(t('agora', 'Title must not be empty!'))
          return
        }
        try {
          const response = await InquiriesAPI.updateInquiryConfig(this.id, this.configuration)
          const inquiry = response.data.inquiry
          this.$patch((state) => {
            Object.assign(state, inquiry)
          })
          this.syncToCollectionStore()
          emit(Event.UpdateInquiry, {
            store: 'inquiry',
            message: t('agora', 'Successfully updated'),
          })
        } catch (error) {
          if ((error as AxiosError)?.code === 'ERR_CANCELED') return
          Logger.error('Error updating inquiry:', {
            error,
            inquiry: this.$state,
          })
          showError(t('agora', 'Error writing inquiry'))
          throw error
        }
      }, 500)

      await debouncedWrite()
    },

    async close(): Promise<void> {
      const inquiriesStore = useInquiriesStore()
      try {
        const response = await InquiriesAPI.closeInquiry(this.id)
        const updated = response.data.inquiry
        this.$patch((state) => {
          Object.assign(state, updated)
        })
        const index = inquiriesStore.inquiries.findIndex((i) => i.id === updated.id)
        if (index !== -1) {
          inquiriesStore.inquiries[index] = updated
          inquiriesStore.inquiries = [...inquiriesStore.inquiries]
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error closing inquiry', { error, inquiryId: this.id })
        throw error
      }
    },

    async reopen(): Promise<void> {
      const inquiriesStore = useInquiriesStore()
      try {
        const response = await InquiriesAPI.reopenInquiry(this.id)
        const updated = response.data.inquiry
        this.$patch((state) => {
          Object.assign(state, updated)
        })

        const index = inquiriesStore.inquiries.findIndex((i) => i.id === updated.id)
        if (index !== -1) {
          inquiriesStore.inquiries[index] = updated
          inquiriesStore.inquiries = [...inquiriesStore.inquiries]
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error reopening inquiry', { error, inquiryId: this.id })
        throw error
      }
    },

    async toggleArchive(inquiryId: number): Promise<void> {
      const inquiriesStore = useInquiriesStore()

      try {
        const response = await InquiriesAPI.toggleArchive(inquiryId)
        const updatedInquiry = response.data.inquiry

        if (updatedInquiry && this.id === inquiryId) {
          this.$patch((state) => {
            Object.assign(state, updatedInquiry)
          })

          const index = inquiriesStore.inquiries.findIndex((inq) => inq.id === updatedInquiry.id)
          if (index !== -1) {
            inquiriesStore.inquiries[index] = updatedInquiry
            inquiriesStore.inquiries = [...inquiriesStore.inquiries]
          }
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error archiving/restoring', { error, inquiryId })
        throw error
      }
    },
  },
})
