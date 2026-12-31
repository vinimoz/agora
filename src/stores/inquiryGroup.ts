/**
 * SPDX-FileCopyrightText: 2025 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { defineStore } from 'pinia'
import { t } from '@nextcloud/l10n'
import { showError } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { AxiosError } from 'axios'
import { UpdateInquiryGroupPayload } from '../Types/inquiryGroups.types.ts'

import { Logger } from '../helpers/index.ts'
import { InquiryGroupsAPI } from '../Api/index.ts'
import type { User, UserType, SupportResult } from '../Types/index.ts'
import { useSessionStore } from './session.ts'
import { useInquiriesStore } from './inquiries.ts'
import { useInquiryGroupsStore } from './inquiryGroups.ts'
import { useParticipationStore } from './participation.ts'
import { useSupportEngineStore } from './supportEngine.ts'
import { useSupportResultStore } from './supportResult.ts'
import { AppSettings } from '../Types/appSettings.types.ts'
import type {
  Inquiry,
  InquiryGroup,
  InquiryGroupType,
  InquiryGroupConfiguration,
  InquiryGroupStatus,
  InquiryGroupWorkflowStatus,
  VisibilityInquiryGroupType,
  InquiryGroupUIConfig,
  DisplayZone,
  SupportEngine,
  InquiryGroupPermissions,
  CurrentUserInquiryGroupStatus,
} from '@/Types'

// ===== STORE =====
export const useInquiryGroupStore = defineStore('inquiryGroup', {
  // ============================================================
  // STATE - Now matches inquiry.ts pattern with permissions in state
  // ============================================================
  state: () => ({
    id: 0,
    parentId: null as number | null,
    created: 0,
    updated: undefined as number | undefined,
    deleted: 0,
    description: '',
    ownedGroup: '',
    metadata: null as string | null,
    order: 0,
    expire: null as number | null,
    type: 'default',
    title: '',
    titleExt: '',
    slug: '',
    inquiryIds: [] as number[],
    childs: [] as number[],
    coverId: null as number | null,
    miscFields: {} as Record<string, string>,
    trendingScore: undefined as number | undefined,
    meta: 'loaded' as 'loaded' | 'loading' | 'error',
    updating: false,

    // Configuration
    configuration: {
      visibility: 'private' as VisibilityInquiryGroupType,
      visibilityGroups: [] as string[],
      visibilityUsers: [] as string[],
      expire: null as number | null,
      supportEngine: [] as SupportEngine[],
      description: '',
      protected: false,
      titleExt: null as string | null,
      ui: {
        experience: 'dashboard',
        features: [] as string[],
        layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
        displayArchitecture: undefined,
      } as InquiryGroupUIConfig,
    },
    currentUserStatus: {
      isOwner: false,
      isLoggedIn: false,
      isShared: false,
      userId: '',
      participationLevel: 0,
      shareToken: '',
      userRole: '' as UserType,
      canEdit: false,
      isProtected: false,
    } as CurrentUserInquiryGroupStatus,

    // Status - matches inquiry.ts pattern
    status: {
      groupStatus: 'draft' as InquiryGroupWorkflowStatus,
      created: 0,
      deleted: 0,
      updated: 0,
      supportResult: [] as SupportResult[],
    } as InquiryGroupStatus,

    // Owner - matches inquiry.ts pattern
    owner: {
      id: '',
      displayName: '',
      type: 'user' as UserType,
      isOwner: false,
      groups: [] as string[],
    },

    // ============================================================
    // ============================================================
    permissions: {
      view: false,
      edit: false,
      delete: false,
      addInquiries: false,
      reorderInquiries: false,
      changeOwner: false,
      archive: false,
      clone: false,
    } as InquiryGroupPermissions,
  }),

  // ============================================================
  // ============================================================
  getters: {
    visibility(state): VisibilityInquiryGroupType {
      return state.configuration.visibility || 'private'
    },
    visibilityGroups(state): string[] {
      return state.configuration.visibilityGroups || []
    },
    visibilityUsers(state): string[] {
      return state.configuration.visibilityUsers || []
    },
    /**
     * Get the type template from session store
     */
    typeTemplate(): InquiryGroupType | undefined {
      if (!this.type) return undefined
      const sessionStore = useSessionStore()
      const tabs = (sessionStore.appSettings as AppSettings)?.inquiryGroupTypeTab as
        | InquiryGroupType[]
        | undefined
      return tabs?.find((t: InquiryGroupType) => t.type === this.type || t.group_type === this.type)
    },

    /**
     * Get UI configuration from template
     */
    ui(): InquiryGroupUIConfig {
      const template = this.typeTemplate
      if (!template) {
        return {
          experience: 'dashboard',
          features: [],
          layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
        }
      }

      if (Array.isArray(template.ui)) {
        return {
          experience: 'dashboard',
          features: template.ui,
          layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
        }
      }

      const uiConfig = template.ui as InquiryGroupUIConfig
      if (!uiConfig.displayArchitecture) {
        return {
          ...uiConfig,
          displayArchitecture: {},
        }
      }

      if ('display_architecture' in uiConfig && !uiConfig.displayArchitecture) {
        return {
          ...uiConfig,
          displayArchitecture: (uiConfig as { display_architecture?: Record<string, DisplayZone> })
            .display_architecture as Record<string, DisplayZone>,
        }
      }

      return uiConfig
    },

    /**
     * Get family from template
     */
    family(): string {
      return this.typeTemplate?.family || ''
    },

    /**
     * Get display architecture from UI config
     */
    displayArchitecture(): Record<string, DisplayZone> | undefined {
      return this.ui?.displayArchitecture
    },

    /**
     * Get experience mode from UI config
     */
    experience(): string {
      return this.ui?.experience || 'dashboard'
    },

    /**
     * Get layout from UI config
     */
    layout(): {
      type: string
      columns: number
      rows: number
      responsive: boolean
    } {
      const layout = this.ui?.layout
      return {
        type: layout?.type ?? 'grid',
        columns: layout?.columns ?? 2,
        rows: layout?.rows ?? 2,
        responsive: layout?.responsive ?? true,
      }
    },
    /**
     * Get features from UI config
     */
    features(): string[] {
      return this.ui?.features || []
    },

    /**
     * Get allowed inquiry types from template
     */
    allowedInquiryTypes(): string[] {
      const template = this.typeTemplate
      if (!template) return []
      const types = template.allowed_inquiry_types
      if (typeof types === 'string') {
        return types.split(',').map((s) => s.trim())
      }
      return types || []
    },

    /**
     * Get is_root from template
     */
    isRoot(): boolean {
      return this.typeTemplate?.is_root || false
    },

    /**
     * Get actions from template
     */
    actions(): Array<{ key: string; label: string; icon?: string }> {
      return this.typeTemplate?.actions || []
    },

    fields(): NonNullable<InquiryGroupType['fields']> {
      return this.typeTemplate?.fields || []
    },

    /**
     * Get icon from template
     */
    icon(): string {
      return this.typeTemplate?.icon || 'Folder'
    },

    /**
     * Get label from template
     */
    label(): string {
      return this.typeTemplate?.label || this.type || 'Group'
    },

    /**
     * Get description from template
     */
    templateDescription(): string {
      return this.typeTemplate?.description || ''
    },

    /**
     * Get rules from template
     */
    rules(): Record<string, unknown> {
      return this.typeTemplate?.rules || {}
    },

    /**
     * Get allowed response from template
     */
    allowedResponse(): string[] {
      const template = this.typeTemplate
      if (!template) return []
      const response = template.allowed_response
      if (typeof response === 'string') {
        return response.split(',').map((s) => s.trim())
      }
      return response || []
    },

    /**
     * Get fields from template
     */

    // ============================================================
    // COMPUTED - Basic status (matches inquiry.ts pattern)
    // ============================================================
    isDraft(): boolean {
      return this.status.groupStatus === 'draft'
    },

    isActive(): boolean {
      return this.status.groupStatus === 'active'
    },

    isArchived(): boolean {
      return this.status.groupStatus === 'archived'
    },

    isClosed(): boolean {
      return this.status.groupStatus === 'closed'
    },
    isCompleted(): boolean {
      return this.status.groupStatus === 'completed'
    },
    isSuspended(): boolean {
      return this.status.groupStatus === 'suspended'
    },
    isCanceled(): boolean {
      return this.status.groupStatus === 'canceled'
    },

    // ============================================================
    // ============================================================
    inquiryGroup(): InquiryGroup {
      const sessionStore = useSessionStore()
      return {
        id: this.id,
        parentId: this.parentId,
        created: this.created,
        deleted: this.deleted,
        description: this.description || null,
        owner: this.owner as unknown as User,
        coverId: this.coverId,
        type: this.type,
        configuration: {
          visibility: this.configuration.visibility,
          visibilityGroups: this.configuration.visibilityGroups,
          visibilityUsers: this.configuration.visibilityUsers,
          expire: this.configuration.expire,
          supportEngine: this.configuration.supportEngine,
          description: this.configuration.description,
          protected: this.configuration.protected,
          titleExt: this.configuration.titleExt,
          ui: this.configuration.ui,
        },
        currentUserStatus: {
          isOwner: this.owner.id === sessionStore.currentUser.id,
          isLoggedIn: sessionStore.currentUser.id !== '',
          isShared: this.currentUserStatus.isShared,
          userId: sessionStore.currentUser.id,
          userRole: sessionStore.currentUser.type,
          canEdit: this.permissions.edit,
          isProtected: this.configuration.protected,
          participationLevel: this.currentUserStatus.participationLevel,
          shareToken: this.currentUserStatus.shareToken,
        },
        status: {
          groupStatus: this.status.groupStatus,
          created: this.status.created,
          deleted: this.status.deleted,
          updated: this.status.updated || 0,
          supportResult: this.status.supportResult || [],
        },
        title: this.title,
        titleExt: this.titleExt || null,
        ownedGroup: this.ownedGroup || null,
        order: this.order,
        expire: this.expire,
        metadata: this.metadata,
        inquiryIds: this.inquiryIds,
        childs: this.childs,
        slug: this.slug,
        miscFields: this.miscFields,
        trendingScore: this.trendingScore,
        inquiryGroupType: this.typeTemplate,
        permissions: this.permissions,
      }
    },
  },

  // ============================================================
  // ============================================================
  actions: {
    /**
     * Check if a specific feature is enabled
     */
    hasFeature(featureName: string): boolean {
      return this.features.includes(featureName)
    },

    /**
     * Check if a specific zone exists
     */
    hasZone(zoneName: string): boolean {
      return !!this.displayArchitecture?.[zoneName]
    },

    /**
     * Get UI configuration for a specific zone
     */
    getZoneConfig(zoneName: string): DisplayZone | undefined {
      return this.displayArchitecture?.[zoneName]
    },

    /**
     * Get zone content for a specific zone
     */
    getZoneContent(zoneName: string): string | undefined {
      return this.displayArchitecture?.[zoneName]?.content
    },

    /**
     * Get zone scope for a specific zone
     */
    getZoneScope(zoneName: string): DisplayZone['scope'] | undefined {
      return this.displayArchitecture?.[zoneName]?.scope
    },

    /**
     * Get zone display config for a specific zone
     */
    getZoneDisplay(zoneName: string): Record<string, unknown> | undefined {
      return this.displayArchitecture?.[zoneName]?.display
    },

    /**
     * Get the default experience for this group type
     */
    getDefaultExperience(): string {
      return this.experience
    },

    /**
     * Sync current group state to the collection store
     */
    syncToCollectionStore() {
      if (this.id === 0) return
      const inquiryGroupsStore = useInquiryGroupsStore()
      inquiryGroupsStore.addOrUpdateInquiryGroupInList({
        inquiryGroup: this.inquiryGroup,
      })
    },

    setVisibility(value: VisibilityInquiryGroupType) {
      this.configuration.visibility = value
      void this.updateConfiguration({ visibility: value })
    },
    setVisibilityGroups(groups: string[]) {
      this.configuration.visibilityGroups = groups
      void this.updateConfiguration({ visibilityGroups: groups })
    },
    setVisibilityUsers(users: string[]) {
      this.configuration.visibilityUsers = users
      void this.updateConfiguration({ visibilityUsers: users })
    },

    /**
     * Sync UI configuration from template to configuration.ui
     */
    syncUIToTemplate() {
      const template = this.typeTemplate

      if (!this.configuration.ui) {
        this.configuration.ui = {}
      }

      if (!template) {
        if (!this.configuration.ui.experience) {
          this.configuration.ui.experience = 'dashboard'
        }
        if (!this.configuration.ui.layout) {
          this.configuration.ui.layout = {
            type: 'grid',
            columns: 2,
            rows: 2,
            responsive: true,
          }
        }
        if (!this.configuration.ui.displayArchitecture) {
          this.configuration.ui.displayArchitecture = {}
        }
        this.syncToCollectionStore()
        return
      }
      /*
      let uiConfig: InquiryGroupUIConfig
      if (Array.isArray(template.ui)) {
        uiConfig = {
          experience: 'dashboard',
          features: template.ui,
          layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
          displayArchitecture: {},
        }
      } else {
        uiConfig = template.ui as InquiryGroupUIConfig
      }*/
      let uiConfig: InquiryGroupUIConfig
      if (Array.isArray(template.ui)) {
        uiConfig = {
          experience: 'dashboard',
          features: template.ui,
          layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
          displayArchitecture: {},
        }
      } else {
        uiConfig = { ...(template.ui as InquiryGroupUIConfig) }
      }

      if (uiConfig && 'display_architecture' in uiConfig && !uiConfig.displayArchitecture) {
        uiConfig = {
          ...uiConfig,
          displayArchitecture: (uiConfig as { display_architecture?: Record<string, DisplayZone> })
            .display_architecture,
        }
      }

      if (!uiConfig.displayArchitecture) {
        uiConfig.displayArchitecture = {}
      }

      if (!uiConfig.layout) {
        uiConfig.layout = {
          type: 'grid',
          columns: 2,
          rows: 2,
          responsive: true,
        }
      }

      this.configuration.ui = {
        ...this.configuration.ui,
        ...uiConfig,
        displayArchitecture: {
          ...(this.configuration.ui?.displayArchitecture || {}),
          ...(uiConfig.displayArchitecture || {}),
        },
      }

      this.syncToCollectionStore()
    },

    // ============================================================
    // ============================================================
    calculatePermissions(): void {
      const sessionStore = useSessionStore()
      const isOwner = this.owner.id === sessionStore.currentUser.id
      const isAdmin = sessionStore.currentUser.isAdmin
      const isGroupEditor = sessionStore.currentUser.isGroupEditor
      const isProtected = this.configuration.protected

      this.permissions = {
        view: true,
        edit: (isOwner || isAdmin || isGroupEditor) && (!isProtected || isGroupEditor || isAdmin),
        delete: (isOwner || isAdmin) && !isProtected,
        addInquiries:
          (isOwner || isAdmin || isGroupEditor) && (!isProtected || isAdmin || isGroupEditor),
        reorderInquiries: (isOwner || isAdmin) && !isProtected,
        changeOwner: (isOwner || isAdmin) && !isProtected,
        archive: (isOwner || isAdmin) && !isProtected,
        clone: true,
      }
    },

    /**
     * Patch state from API response -
     */
    patchFromResponse(data: Partial<InquiryGroup>) {
      // Basic fields
      if (data.id !== undefined) this.id = data.id
      if (data.parentId !== undefined) this.parentId = data.parentId
      if (data.created !== undefined) this.created = data.created
      if (data.updated !== undefined) this.updated = data.updated
      if (data.deleted !== undefined) this.deleted = data.deleted
      if (data.description !== undefined) this.description = data.description || ''
      if (data.ownedGroup !== undefined) this.ownedGroup = data.ownedGroup || ''
      if (data.metadata !== undefined) this.metadata = data.metadata || null
      if (data.configuration?.protected !== undefined)
        this.configuration.protected = data.configuration?.protected || false
      if (data.order !== undefined) this.order = data.order || 0
      if (data.expire !== undefined) this.expire = data.expire || null
      if (data.type !== undefined) this.type = data.type || 'default'
      if (data.title !== undefined) this.title = data.title || ''
      if (data.titleExt !== undefined) this.titleExt = data.titleExt || ''
      if (data.slug !== undefined) this.slug = data.slug || ''
      if (data.inquiryIds !== undefined) this.inquiryIds = data.inquiryIds || []
      if (data.childs !== undefined) this.childs = data.childs || []
      if (data.coverId !== undefined) this.coverId = data.coverId || null
      if (data.miscFields !== undefined) this.miscFields = data.miscFields || {}
      if (data.trendingScore !== undefined) this.trendingScore = data.trendingScore
      if (data.owner !== undefined) this.owner = data.owner || this.owner
      if (data.currentUserStatus) {
        this.currentUserStatus = {
          ...this.currentUserStatus,
          ...data.currentUserStatus,
        }
      }

      // Handle status
      if (data.status) {
        this.status = {
          groupStatus: data.status.groupStatus || this.status.groupStatus || 'draft',
          created: data.status.created !== undefined ? data.status.created : this.status.created,
          deleted: data.status.deleted !== undefined ? data.status.deleted : this.status.deleted,
          updated: data.status.updated !== undefined ? data.status.updated : this.status.updated,
          supportResult: data.status.supportResult || this.status.supportResult || [],
        }
      }

      // Handle configuration
      if (data.configuration) {
        this.configuration = {
          ...this.configuration,
          ...data.configuration,
          ui: data.configuration.ui
            ? {
                ...this.configuration.ui,
                ...data.configuration.ui,
              }
            : this.configuration.ui,
        }
      } else if (data.configuration === null) {
        this.resetConfiguration()
      }

      // ============================================================
      // ============================================================
      this.calculatePermissions()

      this.syncUIToTemplate()
      this.syncToCollectionStore()
    },

    resetConfiguration() {
      this.configuration = {
        visibility: 'private',
        visibilityGroups: [],
        visibilityUsers: [],
        expire: null,
        protected: false,
        supportEngine: [] as SupportEngine[],
        description: '',
        titleExt: null,
        ui: {
          experience: 'dashboard',
          features: [],
          layout: { type: 'grid', columns: 2, rows: 2, responsive: true },
          displayArchitecture: {},
        },
      }
      this.status = {
        groupStatus: 'draft',
        created: 0,
        deleted: 0,
        updated: 0,
        supportResult: [],
      }
    },

    reset() {
      this.id = 0
      this.parentId = null
      this.created = 0
      this.updated = undefined
      this.deleted = 0
      this.description = ''
      this.ownedGroup = ''
      this.metadata = null
      this.configuration.protected = false
      this.order = 0
      this.expire = null
      this.type = 'default'
      this.title = ''
      this.titleExt = ''
      this.slug = ''
      this.inquiryIds = []
      this.childs = []
      this.coverId = null
      this.miscFields = {}
      this.trendingScore = undefined
      this.resetConfiguration()
      this.owner = {
        id: '',
        displayName: '',
        type: 'user',
        isOwner: false,
        groups: [],
      }
      this.currentUserStatus = {
        isOwner: false,
        isLoggedIn: false,
        isShared: false,
        userId: '',
        participationLevel: 0,
        shareToken: '',
        userRole: '' as UserType,
        canEdit: false,
        isProtected: false,
      }

      this.meta = 'loaded'
      this.updating = false
      // Reset permissions
      this.permissions = {
        view: false,
        edit: false,
        delete: false,
        addInquiries: false,
        reorderInquiries: false,
        changeOwner: false,
        archive: false,
        clone: false,
      }
    },

    /**
     * Load inquiry group by ID
     */
    async load(inquiryGroupId?: number | null): Promise<InquiryGroup | void> {
      let groupId = inquiryGroupId
      const sessionStore = useSessionStore()
      if (!groupId && sessionStore.route?.params?.id) {
        groupId = Number(sessionStore.route.params.id)
      }

      if (!groupId || groupId === 0) {
        Logger.warn('No inquiry group ID provided')
        return
      }

      this.meta = 'loading'
      try {
        const response = await InquiryGroupsAPI.getInquiryGroup(groupId)

        if (!response.data?.inquiryGroup) {
          throw new Error('No inquiry group data in response')
        }

        const { inquiryGroup, supportEngine, supportResult, participation } = response.data

        useParticipationStore().$patch({
          ...participation,
        })

        this.$patch({
          status: {
            ...this.status,
            supportResult,
          },
          configuration: {
            ...this.configuration,
            supportEngine,
          },
        })

        const groupData = response.data.inquiryGroup
        this.patchFromResponse(groupData)
        this.meta = 'loaded'

        return groupData
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        this.meta = 'error'
        Logger.error('Error loading inquiry group', { error })
        showError(t('agora', 'Failed to load inquiry group'))
        throw error
      }
    },

    /**
     * Create a new inquiry group
     */
    async add(payload: {
      title?: string
      titleExt?: string
      description?: string
      type?: string
      parentId?: number
      protected?: boolean
      ownedGroup?: string
      groupStatus?: string
      inquiryIds?: number[]
    }): Promise<InquiryGroup | void> {
      try {
        const response = await InquiryGroupsAPI.addGroup({
          title: payload.title ?? '',
          title_ext: payload.titleExt ?? '',
          type: payload.type || 'default',
          parentId: payload.parentId ?? undefined,
          protected: payload.protected ?? true,
          ownedGroup: payload.ownedGroup ?? '',
          groupStatus: payload.groupStatus || 'draft',
          inquiryIds: payload.inquiryIds,
        })
        if (response.data?.inquiryGroup) {
          const group = response.data.inquiryGroup
          this.patchFromResponse(group)
          return group
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error adding inquiry group:', { error, payload })
        throw error
      }
    },

    /**
     * Update the current inquiry group
    async update(payload: {
      title?: string;
      titleExt?: string;
      description?: string;
      type?: string;
      parentId?: number;
      protected?: boolean;
      ownedGroup?: string;
      groupStatus?: InquiryGroupWorkflowStatus;
      expire?: number;
      configuration?: InquiryGroupConfiguration;
    }): Promise<InquiryGroup | void> {
      try {
	      const response = await InquiryGroupsAPI.updateGroup(this.id, {
      title: payload.title ?? this.title,
      titleExt: payload.titleExt ?? this.titleExt,
      description: payload.description ?? this.description,
      type: payload.type ?? this.type,
      parentId: payload.parentId ?? this.parentId,
      protected: payload.protected ?? this.configuration.protected,
      ownedGroup: payload.ownedGroup ?? this.ownedGroup,
      groupStatus: payload.groupStatus ?? this.status.groupStatus,
      expire: payload.expire ?? this.expire,
      configuration: payload.configuration ?? this.configuration,
        } as Parameters<typeof InquiryGroupsAPI.updateGroup>[1]);

        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup);

          emit("update:inquiry-group", {
            store: "inquiryGroup",
            message: t("agora", "Inquiry group updated"),
          });

          return response.data.inquiryGroup;
        }
      } catch (error) {
        if ((error as AxiosError)?.code === "ERR_CANCELED") {
          return;
        }
        Logger.error("Error updating inquiry group", { error, payload });
        throw error;
      }
    },
*/
    async update(payload: UpdateInquiryGroupPayload): Promise<void> {
      if (this.id === 0) return

      this.updating = true

      try {
        const response = await InquiryGroupsAPI.updateGroup(this.id, payload)
        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup)
        } else {
          throw new Error('updateGroup returned no inquiryGroup')
        }
      } catch (error) {
        Logger.error('Error updating inquiry group', {
          error,
          payload,
        })
        throw error
      } finally {
        this.updating = false
      }
    },

    /**
     * Update configuration only
    async updateConfiguration(
      configUpdate: Partial<InquiryGroupConfiguration>,
    ): Promise<void> {
      if (this.id === 0) return;

      this.configuration = {
        ...this.configuration,
        ...configUpdate,
      };

      if (this.updating) return;

      try {
        this.updating = true;
        await this.update({
          configuration: this.configuration,
        });
        this.syncUIToTemplate();
      } catch (error) {
        Logger.error("Error updating configuration", { error, configUpdate });
        throw error;
      } finally {
        this.updating = false;
      }
    },
     */
    async updateConfiguration(configUpdate: Partial<InquiryGroupConfiguration>): Promise<void> {
      console.log(' INQUIRY GROUP ID', this.id)
      console.log(' INQUIRY GROUP IDi CONFIGR UPDATE', configUpdate)
      if (this.id === 0) return
      const previous = { ...this.configuration }
      this.configuration = { ...this.configuration, ...configUpdate }
      try {
        await this.update({ configuration: this.configuration })
      } catch (e) {
        this.configuration = previous // revert so UI matches DB
        throw e
      }
    },
    /**
     * Update visibility
     */
    async updateVisibility(params: {
      visibility: VisibilityInquiryGroupType
      visibilityGroups?: string[]
      visibilityUsers?: string[]
    }): Promise<void> {
      this.configuration.visibility = params.visibility
      if (params.visibilityGroups !== undefined) {
        this.configuration.visibilityGroups = params.visibilityGroups
      }
      if (params.visibilityUsers !== undefined) {
        this.configuration.visibilityUsers = params.visibilityUsers
      }
      try {
        await this.update({ configuration: this.configuration })
      } catch (error) {
        Logger.error('Error updating visibility', { error, params })
        throw error
      }
    },

    /**
     * Add inquiry to group
     */
    async addInquiry(inquiryId: number): Promise<void> {
      try {
        const response = await InquiryGroupsAPI.addInquiryToGroup(inquiryId, this.id)

        if (response.data?.inquiryGroup?.inquiryIds) {
          this.inquiryIds = response.data.inquiryGroup.inquiryIds
          this.syncToCollectionStore()
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error adding inquiry to group', {
          error,
          inquiryId,
          inquiryGroupId: this.id,
        })
        throw error
      }
    },

    /**
     * Remove inquiry from group
     */
    async removeInquiry(inquiryId: number): Promise<void> {
      const inquiryGroupsStore = useInquiryGroupsStore()
      const inquiriesStore = useInquiriesStore()

      try {
        const response = await InquiryGroupsAPI.removeInquiryFromGroup(this.id, inquiryId)

        if (response.data?.inquiryGroup === null) {
          this.reset()
          inquiryGroupsStore.removeInquiryGroup(this.id)
        } else if (response.data?.inquiryGroup?.inquiryIds) {
          this.inquiryIds = response.data.inquiryGroup.inquiryIds
          this.syncToCollectionStore()
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error removing inquiry from group', {
          error,
          inquiryId,
          inquiryGroupId: this.id,
        })
        throw error
      }
    },

    /**
     * Write all changes to API
     */
    async write(): Promise<void> {
      if (!this.title) {
        showError(t('agora', 'Group title must not be empty!'))
        return
      }

      this.updating = true
      try {
        const response = await InquiryGroupsAPI.updateGroup(this.id, {
          title: this.title,
          titleExt: this.titleExt,
          description: this.description,
          type: this.type,
          parentId: this.parentId,
          ownedGroup: this.ownedGroup,
          groupStatus: this.status.groupStatus,
          configuration: this.configuration,
        } as Parameters<typeof InquiryGroupsAPI.updateGroup>[1])

        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup)

          emit('update:inquiry-group', {
            store: 'inquiryGroup',
            message: t('agora', 'Group successfully updated'),
          })
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error writing inquiry group:', { error })
        showError(t('agora', 'Error writing inquiry group'))
        throw error
      } finally {
        this.updating = false
      }
    },

    /**
     * Archive the current inquiry group
     */
    async archive(inquiryGroupId?: number): Promise<void> {
      const groupId = inquiryGroupId || this.id
      try {
        const response = await InquiryGroupsAPI.updateGroup(groupId, {
          groupStatus: 'archived',
          ownedGroup: this.ownedGroup || '',
        })
        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup)
          emit('archive:inquiry-group', {
            store: 'inquiryGroup',
            message: t('agora', 'Inquiry group archived'),
          })
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error archiving inquiry group', {
          error,
          inquiryGroupId: groupId,
        })
        throw error
      }
    },

    /**
     * Restore an archived inquiry group
     */
    async restore(groupId?: string): Promise<void> {
      try {
        const grpId = groupId ? Number(groupId) : this.id
        const response = await InquiryGroupsAPI.updateGroup(grpId, {
          groupStatus: 'active',
          ownedGroup: this.ownedGroup || '',
        })
        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup)
          emit('restore:inquiry-group', {
            store: 'inquiryGroup',
            message: t('agora', 'Inquiry group restored'),
          })
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error restoring inquiry group', {
          error,
          inquiryGroupId: this.id,
        })
        throw error
      }
    },

    /**
     * Delete the current inquiry group
     */
    async deleteGroup(inquiryGroupId?: number): Promise<void> {
      const groupId = inquiryGroupId || this.id
      const inquiryGroupsStore = useInquiryGroupsStore()
      try {
        await InquiryGroupsAPI.deleteGroup(groupId)
        // Clear the current group data after deletion
        this.reset()
        inquiryGroupsStore.removeInquiryGroup(groupId)
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error deleting inquiry group', {
          error,
          inquiryGroupId: groupId,
        })
        throw error
      }
    },

    /**
     * Update misc field
     */
    async updateMiscField(key: string, value: string): Promise<void> {
      try {
        await InquiryGroupsAPI.updateMiscField(this.id, { key, value })
        this.miscFields = { ...this.miscFields, [key]: value }
        this.syncToCollectionStore()
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error updating misc field:', { error, key, value })
        throw error
      }
    },

    /**
     * Reorder inquiries
     */
    async reorderInquiries(inquiryIds: number[]): Promise<void> {
      try {
        const response = await InquiryGroupsAPI.reorderInquiriesInGroup(this.id, inquiryIds)
        if (response.data?.inquiryGroup) {
          this.patchFromResponse(response.data.inquiryGroup)
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error reordering inquiries', {
          error,
          inquiryGroupId: this.id,
        })
        throw error
      }
    },

    /**
     * Clone the group
     */
    async clone(): Promise<InquiryGroup | void> {
      const inquiryGroupsStore = useInquiryGroupsStore()
      try {
        const response = await InquiryGroupsAPI.cloneGroup(this.id)
        if (response.data?.inquiryGroup) {
          const newGroup = response.data.inquiryGroup
          inquiryGroupsStore.addInquiryGroup(newGroup)
          return newGroup
        }
      } catch (error) {
        if ((error as AxiosError)?.code === 'ERR_CANCELED') {
          return
        }
        Logger.error('Error cloning inquiry group', {
          error,
          inquiryGroupId: this.id,
        })
        throw error
      }
    },
  },
})
