/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { defineStore } from 'pinia'
import { SharesAPI } from '../Api/index.ts'
import { Logger } from '../helpers/index.ts'
import { useSessionStore } from './session.ts'
import { User } from '../Types/index.ts'
import { AxiosError } from '@nextcloud/axios'
import { SentResults } from '../Api/modules/shares.ts'
import { useInquiryGroupStore } from './inquiryGroup.ts'
import type {
  Share,
  Shares,
  ShareType,
  SharePurpose,
  ShareParticipationLevel,
  PublicInquiryEmailConditions,
} from '../Types/share.types.ts'
import { maskGroupLevel, maskPublicLevel } from '../Types/participation.types'

export type { Share, Shares, ShareType, SharePurpose, PublicInquiryEmailConditions }

export const useSharesStore = defineStore('shares', {
  state: (): Shares => ({
    shares: [],
  }),

  getters: {
    active: (state) => {
      // share types, which will be active, after the user gets his invitation
      const invitationTypes = ['email', 'external', 'contact']

      // sharetype which are active without sending an invitation
      const directShareTypes = ['user', 'group', 'admin', 'public']
      return state.shares.filter(
        (share) =>
          !share.locked &&
          (directShareTypes.includes(share.type) ||
            (invitationTypes.includes(share.type) &&
              (share.type === 'external' || share.invitationSent || share.supported)))
      )
    },

    locked: (state) => state.shares.filter((share) => !!share.locked),
    unsentInvitations: (state) =>
      state.shares.filter(
        (share) =>
          (share.user.emailAddress ||
            share.type === 'group' ||
            share.type === 'contactGroup' ||
            share.type === 'circle') &&
          !share.invitationSent &&
          !share.locked &&
          !share.supported
      ),
    public: (state) => state.shares.filter((share) => share.type === 'public'),
    hasShares: (state) => state.shares.length > 0,
    hasLocked() {
      return this.locked.length > 0
    },
  },

  actions: {
    async load(purpose: SharePurpose = 'inquiry'): Promise<void> {
      let inquiryOrInquiryGroupId = 0

      if (purpose === 'inquiryGroup') {
        const inquiryGroupStore = useInquiryGroupStore()
        if (inquiryGroupStore.id === 0) {
          // Not an error — group not yet loaded. Leave shares empty.
          return
        }
        inquiryOrInquiryGroupId = inquiryGroupStore.id
      } else {
        const sessionStore = useSessionStore()
        inquiryOrInquiryGroupId = sessionStore.currentInquiryId
        if (!inquiryOrInquiryGroupId) return
      }

      try {
        const response = await SharesAPI.getShares(inquiryOrInquiryGroupId, purpose)
        this.shares = response.data.shares ?? []
      } catch (error) {
        const axiosErr = error as AxiosError
        if (axiosErr?.code === 'ERR_CANCELED') return

        // 404 → the endpoint isn't implemented for this target type yet,
        // or the resource genuinely has no shares. Treat as empty, not error.
        if (axiosErr?.response?.status === 404) {
          Logger.info('Shares endpoint returned 404 — treating as empty', {
            payload: { purpose, id: inquiryOrInquiryGroupId },
          })
          this.shares = []
          return
        }

        Logger.error('Error loading shares', {
          error,
          payload: { purpose, id: inquiryOrInquiryGroupId },
        })
        // Read failures: don't throw. Leave shares unchanged.
      }
    },

    async add(user: User, purpose: SharePurpose = 'inquiry'): Promise<void> {
      let inquiryOrInquiryGroupId: number = 0

      if (purpose === 'inquiryGroup') {
        const inquiryGroupStore = useInquiryGroupStore()

        if (inquiryGroupStore.id === 0) {
          throw new Error('Current group is not set')
        }
        inquiryOrInquiryGroupId = inquiryGroupStore.id
      } else {
        const sessionStore = useSessionStore()
        inquiryOrInquiryGroupId = sessionStore.currentInquiryId
      }

      try {
        const response = await SharesAPI.addUserShare(inquiryOrInquiryGroupId, user, purpose)
        this.shares.push(response.data.share)
      } catch (error) {
        this.handleError(
          error,
          'Error adding user share',
          { purpose, id: inquiryOrInquiryGroupId, payload: user },
          purpose
        )
      }
    },

    async addPublicShare(): Promise<void> {
      const sessionStore = useSessionStore()
      try {
        const response = await SharesAPI.addPublicShare(sessionStore.currentInquiryId)
        this.shares.push(response.data.share)
      } catch (error) {
        this.handleError(
          error,
          'Error adding public share',
          { inquiryId: sessionStore.currentInquiryId },
          'inquiry'
        )
      }
    },

    update(payload: { share: Share }): void {
      const foundIndex = this.shares.findIndex((share: Share) => share.id === payload.share.id)
      if (foundIndex === -1) {
        // Share not present (e.g. deleted on server) — append so state converges
        this.shares.push(payload.share)
        return
      }
      Object.assign(this.shares[foundIndex], payload.share)
    },

    async switchAdmin(payload: { share: Share }): Promise<void> {
      const setTo = payload.share.type === 'user' ? 'admin' : 'user'

      try {
        const response = await SharesAPI.switchAdmin(payload.share.token, setTo)
        this.update(response.data)
      } catch (error) {
        this.handleError(error, `Error switching type to ${setTo}`, payload, 'inquiry')
      }
    },

    async setParticipationLevel(payload: {
      share: Share
      level: ShareParticipationLevel
    }): Promise<void> {
      const masked =
        payload.share.type === 'public'
          ? maskPublicLevel(payload.level)
          : payload.share.groupId
            ? maskGroupLevel(payload.level)
            : payload.level
      try {
        const response = await SharesAPI.setParticipationLevel(payload.share.token, masked)
        this.update(response.data)
      } catch (error) {
        this.handleError(error, 'Error setting participation level', payload, 'inquiry')
      }
    },

    async setPublicInquiryEmail(payload: {
      share: Share
      value: PublicInquiryEmailConditions
    }): Promise<void> {
      try {
        const response = await SharesAPI.setEmailAddressConstraint(
          payload.share.token,
          payload.value
        )
        this.update(response.data)
      } catch (error) {
        this.handleError(error, 'Error changing email register setting', payload, 'inquiry')
      }
    },

    async writeLabel(payload: { token: string; label: string }): Promise<void> {
      try {
        const response = await SharesAPI.writeLabel(payload.token, payload.label)
        this.update(response.data)
      } catch (error) {
        this.handleError(error, 'Error writing label', payload, 'inquiry')
      }
    },

    async inviteAll(payload: { inquiryId: number }) {
      try {
        const response = await SharesAPI.inviteAll(payload.inquiryId)
        return response
      } catch (error) {
        this.handleError(error, 'Error inviting all users', payload, 'inquiry')
      }
    },

    async sendInvitation(payload: { share: Share }): Promise<{
      share: Share
      sentResult: null | SentResults
    } | void> {
      try {
        const response = await SharesAPI.sendInvitation(payload.share.token)
        return response.data
      } catch (error) {
        this.handleError(error, 'Error sending share invitation', payload, 'inquiry')
      }
    },

    async resolveGroup(payload: { share: Share }): Promise<void> {
      try {
        await SharesAPI.resolveShare(payload.share.token)
        this.load()
      } catch (error) {
        this.handleError(error, 'Error resolving group share', payload, 'inquiry')
      }
    },

    async lock(payload: { share: Share }): Promise<void> {
      try {
        const response = await SharesAPI.lockShare(payload.share.token)
        this.update(response.data)
      } catch (error) {
        this.handleError(error, 'Error locking share', payload, 'inquiry')
      }
    },

    async unlock(payload: { share: Share }): Promise<void> {
      try {
        const response = await SharesAPI.unlockShare(payload.share.token)
        this.update(response.data)
      } catch (error) {
        this.handleError(error, 'Error unlocking share', payload, 'inquiry')
      }
    },

    async delete(payload: { share: Share }): Promise<void> {
      try {
        await SharesAPI.deleteShare(payload.share.token)
        this.update({ share: { ...payload.share, deleted: true } })
      } catch (error) {
        this.handleError(error, 'Error deleting share', payload, 'inquiry')
      }
    },

    async restore(payload: { share: Share }): Promise<void> {
      try {
        await SharesAPI.restoreShare(payload.share.token)
        this.update({ share: { ...payload.share, deleted: false } })
      } catch (error) {
        this.handleError(error, 'Error restoring share', payload, 'inquiry')
      }
    },

    reset(): void {
      this.shares = []
    },

    handleError(
      error: unknown,
      message: string,
      payload?: unknown,
      purpose: SharePurpose = 'inquiry'
    ): void {
      if ((error as AxiosError)?.code === 'ERR_CANCELED') return
      Logger.error(message, { error, payload, purpose })

      throw error
    },
  },
})
