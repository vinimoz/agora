/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { defineStore } from 'pinia'
import { ParticipationAPI } from '../Api'
import { Logger } from '../helpers/modules/logger'
import { useInquiryStore } from './inquiry'
import { getParticipationStatus, createInquiryContext } from '../utils/permissions'
import type { AxiosError } from '@nextcloud/axios'
import type {
  ParticipationPolicy,
  ParticipationPolicyType,
  ParticipationTargetType,
  LotteryMode,
  LotteryMethod,
  LotteryConfigDto,
} from '../Types/participation.types.ts'

export interface ParticipationStore {
  participation: ParticipationPolicy | null
  lotteryStatus: LotteryConfigDto | null
  loading: { participation: boolean; lottery: boolean }
  target: { type: ParticipationTargetType; id: number } | null
}

export const useParticipationStore = defineStore('participation', {
  state: (): ParticipationStore => ({
    participation: null,
    lotteryStatus: null,
    loading: { participation: false, lottery: false },
    target: null as { type: ParticipationTargetType; id: number } | null,
  }),

  getters: {
    // ── “no policy” semantics ────────────────────────────────
    isNone: (state) => state.participation === null || state.participation.policyType === 'none',

    hasPolicy: (state) => state.participation !== null && state.participation.policyType !== 'none',

    participationType: (state): ParticipationPolicyType =>
      state.participation?.policyType ?? 'none',

    isLottery: (state) => state.participation?.policyType === 'lottery',

    lotteryConfig: (state) => state.participation?.policyConfig ?? {},

    // Mirror Participation::getLotteryConfig() defaults
    lotteryMode: (state): LotteryMode =>
      (state.participation?.policyConfig?.mode as LotteryMode) ?? 'groups',

    lotteryCount: (state): number => Number(state.participation?.policyConfig?.count ?? 1),

    lotterySeed: (state): string | number | null =>
      (state.participation?.policyConfig?.seed as string | number | null) ?? null,

    lotteryMethod: (state): LotteryMethod => {
      const m = state.participation?.policyConfig?.method
      return m === 'random' || m === 'weighted' || m === 'stratified' ? m : 'random'
    },

    participationStatus(state) {
      const inquiryStore = useInquiryStore()
      const ctx = createInquiryContext(
        inquiryStore,
        state.target?.type === 'inquiry_group' ? state.target : undefined
      )
      if (!ctx) {
        return {
          canParticipate: false,
          canVote: false,
          canComment: false,
          canAccessOptions: false,
          canCreate: false,
          isOwner: false,
        }
      }
      return getParticipationStatus(ctx, state.participation)
    },

    canCurrentUserParticipate(): boolean {
      return this.participationStatus.canParticipate
    },
  },
  actions: {
    async loadParticipation(targetType: ParticipationTargetType, targetId: number): Promise<void> {
      this.loading.participation = true
      try {
        this.target = { type: targetType, id: targetId }
        const response = await ParticipationAPI.getParticipation(targetType, targetId)
        const policy = response.data.participation
        this.participation = policy
        // Hydrate lottery status from the hydrated policy config
        this.lotteryStatus = (policy?.policyConfig?.lottery as LotteryConfigDto) ?? null
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error loading participation', { error, targetType, targetId })
        this.participation = null
        this.lotteryStatus = null
      } finally {
        this.loading.participation = false
      }
    },
    async setParticipation(
      targetType: ParticipationTargetType,
      targetId: number,
      policyType: ParticipationPolicyType,
      policyConfig: Record<string, unknown> = {}
    ): Promise<void> {
      if (policyType === 'none') {
        return this.deleteParticipation(targetType, targetId)
      }
      try {
        await ParticipationAPI.setParticipation(targetType, targetId, policyType, policyConfig)
        await this.loadParticipation(targetType, targetId)
        Logger.info('Participation policy updated', { targetType, targetId, policyType })
      } catch (error) {
        // A newer save cancelled this one — not a failure, ignore quietly.
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return
        Logger.error('Error setting participation', { error, targetType, targetId, policyType })
        throw error
      }
    },

    async deleteParticipation(
      targetType: ParticipationTargetType,
      targetId: number
    ): Promise<void> {
      try {
        await ParticipationAPI.deleteParticipation(targetType, targetId)
        this.participation = null
        this.lotteryStatus = null
        Logger.info('Participation policy deleted', { targetType, targetId })
      } catch (error) {
        Logger.error('Error deleting participation', { error, targetType, targetId })
        throw error
      }
    },

    async getLotteryStatus(targetType: ParticipationTargetType, targetId: number) {
      this.loading.lottery = true
      try {
        const response = await ParticipationAPI.getLotteryStatus(targetType, targetId)
        this.lotteryStatus = response.data as LotteryConfigDto
        return response.data
      } catch (error) {
        Logger.error('Error getting lottery status', { error, targetType, targetId })
        throw error
      } finally {
        this.loading.lottery = false
      }
    },

    async resetLottery(targetType: ParticipationTargetType, targetId: number): Promise<void> {
      try {
        await ParticipationAPI.resetLottery(targetType, targetId)
        // resetLottery() returns { deleted, deletedRuns, deletedSelections } —
        // no policy object. Re-fetch participation AND lottery status.
        await this.loadParticipation(targetType, targetId)
        this.lotteryStatus = this.participation?.policyConfig?.lottery
          ? (this.participation.policyConfig.lottery as LotteryConfigDto)
          : { status: 'not_run', is_validated: false }
        Logger.info('Lottery reset', { targetType, targetId })
      } catch (error) {
        Logger.error('Error resetting lottery', { error, targetType, targetId })
        throw error
      }
    },

    async getEligiblePool(targetType: ParticipationTargetType, targetId: number) {
      try {
        const response = await ParticipationAPI.getEligiblePool(targetType, targetId)
        return response.data
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') return []
        Logger.error('Error getting eligible pool', {
          error,
          targetType,
          targetId,
        })
        throw error
      }
    },

    async runLottery(
      targetType: ParticipationTargetType,
      targetId: number,
      seed?: string | number
    ) {
      this.loading.lottery = true
      try {
        const response = await ParticipationAPI.runLottery(targetType, targetId, seed)
        Logger.info('Lottery run completed', { targetType, targetId })
        this.lotteryStatus = response.data?.lottery ?? this.lotteryStatus
        return response.data
      } catch (error) {
        Logger.error('Error running lottery', { error, targetType, targetId })
        throw error
      } finally {
        this.loading.lottery = false
      }
    },

    async validateLottery(targetType: ParticipationTargetType, targetId: number) {
      this.loading.lottery = true
      try {
        const response = await ParticipationAPI.validateLottery(targetType, targetId)
        this.lotteryStatus = response.data?.lottery ?? this.lotteryStatus
        return response.data
      } catch (error) {
        Logger.error('Error validating lottery', {
          error,
          targetType,
          targetId,
        })
        throw error
      } finally {
        this.loading.lottery = false
      }
    },

    async cancelLottery(targetType: ParticipationTargetType, targetId: number, reason: string) {
      this.loading.lottery = true
      try {
        const response = await ParticipationAPI.cancelLottery(targetType, targetId, reason)
        this.lotteryStatus = response.data?.lottery ?? this.lotteryStatus
        return response.data
      } catch (error) {
        Logger.error('Error cancelling lottery', {
          error,
          targetType,
          targetId,
        })
        throw error
      } finally {
        this.loading.lottery = false
      }
    },

    reset(): void {
      this.participation = null
      this.target = null
      this.lotteryStatus = null
      this.loading = { participation: false, lottery: false }
    },
  },
})
