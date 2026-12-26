<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Service;

use OCA\Agora\Db\Inquiry;
use OCA\Agora\Db\InquiryMapper;
use OCA\Agora\Db\InquiryMiscMapper;
use OCA\Agora\Db\InquiryStatusMapper;
use OCA\Agora\Db\InquiryTypeMapper;
use OCA\Agora\Db\UserMapper;
use OCA\Agora\Dto\InquiryDto;
use OCA\Agora\Dto\InquiryReadDto;
use OCA\Agora\Event\InquiryArchivedEvent;
use OCA\Agora\Event\InquiryCloseEvent;
use OCA\Agora\Event\InquiryCreatedEvent;
use OCA\Agora\Event\InquiryDeletedEvent;
use OCA\Agora\Event\InquiryOwnerChangeEvent;
use OCA\Agora\Event\InquiryReopenEvent;
use OCA\Agora\Event\InquiryRestoredEvent;
use OCA\Agora\Event\InquiryUpdatedEvent;
use OCA\Agora\Exceptions\AlreadyDeletedException;
use OCA\Agora\Exceptions\EmptyTitleException;
use OCA\Agora\Exceptions\ForbiddenException;
use OCA\Agora\Exceptions\InvalidAccessException;
use OCA\Agora\Exceptions\InvalidShowResultsException;
use OCA\Agora\Exceptions\InvalidUsernameException;
use OCA\Agora\Exceptions\NotFoundException;
use OCA\Agora\Exceptions\UserNotFoundException;
use OCA\Agora\Model\Settings\AppSettings;
use OCA\Agora\Model\UserBase;
use OCA\Agora\UserSession;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\Search\ISearchQuery;
use Psr\Log\LoggerInterface;

class InquiryService
{
    public function __construct(
        private AppSettings $appSettings,
        private IEventDispatcher $eventDispatcher,
        private Inquiry $inquiry,
        private InquiryMapper $inquiryMapper,
        private InquiryMiscMapper $inquiryMiscMapper,
        private InquiryStatusMapper $inquiryStatusMapper,
        private InquiryTypeMapper $inquiryTypeMapper,
        private UserMapper $userMapper,
        private UserSession $userSession,
        private TrendingService $trendingService,
        private ParticipationResolver $participationResolver,
        private IGroupManager $groupManager,
        private OptionService $optionService,
        private LoggerInterface $logger,
    ) {
    }

    public function toReadDto(Inquiry $inquiry): InquiryReadDto
    {
        $user = $this->userSession->getCurrentUser();

        return InquiryReadDto::fromInquiry(
            $inquiry,
            $this->participationResolver,
            $this->userSession->getCurrentUserId(),
            isSystemModerator: $user->getIsModerator(),
            isSystemAdmin:     $user->getIsAdmin(),
        );
    }

    /**
     * Get list of inquiries
     */

    public function listInquiries(): array
    {
        $inquiryList = $this->inquiryMapper->findForMe($this->userSession->getCurrentUserId());

        // Keep the regular list consistent with the detail view for every user,
        // including administrators. Administrative listings are handled separately.
        return array_values(
            array_filter(
                $inquiryList,
                function (Inquiry $inquiry): bool {
                    return $inquiry->getIsAllowed(Inquiry::PERMISSION_INQUIRY_VIEW);
                }
            )
        );
    }

    public function get(int $inquiryId, $lightweight = false)
    {
        try {
            if ($lightweight) {
                $this->inquiry = $this->inquiryMapper->get($inquiryId, false, withRoles: true);
            } else {
                $this->inquiry = $this->inquiryMapper->find($inquiryId);
            }

            $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_VIEW);

            // Participation policy loading is handled by the mapper's joins.
            // Kept commented for reference:
            // if ($inquiry->getParticipationPolicy() === null) {
            //     $participation = $this->participationMapper->findByTarget('inquiry', $inquiryId);
            //     if ($participation !== null) {
            //         $inquiry->setParticipationPolicy($participation);
            //     }
            // }

            return $this->inquiry;
        } catch (DoesNotExistException $e) {
            throw new NotFoundException('Inquiry not found');
        }
    }

    public function getChildsInquiryIds(int $inquiryId)
    {
        try {
            $childInquiryIds = $this->inquiryMapper->getChildInquiryIds($inquiryId);

            $children = [];
            foreach ($childInquiryIds as $childId) {
                $childInquiry = $this->inquiryMapper->find($childId);
                $children[] = $childInquiry;
            }

            return $children;
        } catch (DoesNotExistException $e) {
            throw new NotFoundException('Inquiry children not found for inquiry parent');
        }
    }

    /**
     * Get list of inquiries
     */
    public function search(ISearchQuery $query): array
    {
        $inquiryList = [];
        try {
            $inquiries = $this->inquiryMapper->search($query);

            foreach ($inquiries as $inquiry) {
                try {
                    $inquiry->request(Inquiry::PERMISSION_INQUIRY_VIEW);
                    $inquiryList[] = $inquiry;
                } catch (ForbiddenException $e) {
                    continue;
                }
            }
        } catch (DoesNotExistException $e) {
            // silent catch
        }
        return $inquiryList;
    }

    /**
     * Get list of inquiries
     *
     * @return Inquiry[]
     */
    public function listForAdmin(): array
    {
        $inquiryList = [];
        if ($this->userSession->getCurrentUser()->getIsAdmin()) {
            try {
                $inquiryList = $this->inquiryMapper->findForAdmin($this->userSession->getCurrentUserId());
            } catch (DoesNotExistException $e) {
                // silent catch
            }
        }
        return $inquiryList;
    }

    /**
     * @return       Inquiry[]
     * @psalm-return array<Inquiry>
     */
    public function transferInquiries(string $sourceUserId, string $targetUserId): array
    {
        try {
            $targetUser = $this->userMapper->getUserFromUserBase($targetUserId);
        } catch (UserNotFoundException $e) {
            throw new InvalidUsernameException('The user id "' . $targetUserId . '" for the target user is not valid.');
        }

        $inquiriesToTransfer = $this->inquiryMapper->listByOwner($sourceUserId);

        foreach ($inquiriesToTransfer as &$inquiry) {
            $inquiry = $this->transferInquiry($inquiry, $targetUser);
        }
        return $inquiriesToTransfer;
    }

    /**
     * Update inquiry configuration
     *
     * @return Inquiry
     */
    public function takeover(int $inquiryId, ?UserBase $targetUser = null): Inquiry
    {
        if ($targetUser === null) {
            $targetUser = $this->userSession->getCurrentUser();
        }
        return $this->transferInquiry($inquiryId, $targetUser);
    }

    /**
     * Transfer ownership of a inquiry
     *
     * @param int|Inquiry     $inquiry    inquiry or inquiryId of inquiry to transfer ownership
     * @param string|UserBase $targetUser User to transfer inquiries to. If null the current user will be used
     */
    public function transferInquiry(int|Inquiry $inquiry, string|UserBase $targetUser): Inquiry
    {
        if (!($inquiry instanceof Inquiry)) {
            $inquiry = $this->inquiryMapper->get($inquiry, withRoles: true);
        }

        $inquiry->request(Inquiry::PERMISSION_INQUIRY_CHANGE_OWNER);

        if (!($targetUser instanceof UserBase)) {
            $userId = $targetUser;
            try {
                $targetUser = $this->userMapper->getUserFromUserBase($userId);
            } catch (UserNotFoundException $e) {
                // to keep psalm quiet
                throw new InvalidUsernameException('The user id "' . $userId . '" for the target user is not valid.');
            }
        }

        $oldOwner = $inquiry->getOwner();

        $inquiry->setOwner($targetUser->getId());
        $inquiry = $this->inquiryMapper->update($inquiry);

        $this->eventDispatcher->dispatchTyped(new InquiryOwnerChangeEvent($inquiry, $oldOwner, $inquiry->getOwner()));

        return $inquiry;
    }

    public function getInquiryOwnerFromDB(int $inquiryId): UserBase
    {
        try {
            $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
            return $inquiry->getUser();
        } catch (DoesNotExistException $e) {
            throw new NotFoundException('Inquiry not found');
        }
    }

    /**
     * Get fields configuration for specific inquiry type
     */
    public function getFields(string $inquiryType): array
    {
        return $this->inquiryTypeMapper->getFields($inquiryType);
    }

    /**
     * Get allowed response configuration for specific inquiry type
     */
    public function getAllowedResponse(string $inquiryType): array
    {
        return $this->inquiryTypeMapper->getAllowedResponse($inquiryType);
    }

    /**
     * Get allowed option type configuration for specific inquiry type
     */
    public function getAllowedOptionType(string $inquiryType): array
    {
        return $this->inquiryTypeMapper->getAllowedOptiontype($inquiryType);
    }

    /**
     * Get allowed transformation configuration for specific inquiry type
     */
    public function getAllowedTransformation(string $inquiryType): array
    {
        return $this->inquiryTypeMapper->getAllowedTransformation($inquiryType);
    }

    /**
     * Create a new inquiry from DTO
     *
     * @param  InquiryDto $dto
     * @return Inquiry
     * @throws \RuntimeException
     */
    public function createFromDto(InquiryDto $dto): Inquiry
    {
        if (!$this->appSettings->getInquiryCreationAllowed()) {
            throw new ForbiddenException('Inquiry creation is disabled');
        }

        if (!$dto->title) {
            throw new EmptyTitleException('Title must not be empty');
        }

        $timestamp = time();
        $this->inquiry = new Inquiry();
        $this->inquiry->setTitle($dto->title);
        $this->inquiry->setType($dto->type);
        $this->inquiry->setFamily($dto->family);
        $this->inquiry->setOwnedGroup($dto->ownedGroup);
        $this->inquiry->setCreated($timestamp);
        $this->inquiry->setLastInteraction($timestamp);
        $this->inquiry->setOwner($this->userSession->getCurrentUserId());
        $this->inquiry->setParentId($dto->parentId);
        $this->inquiry->setLocationId($dto->locationId);
        $this->inquiry->setCategoryId($dto->categoryId);

        // Optional fields with defaults
        $this->inquiry->setDescription($dto->description ?? '');

        if ($this->appSettings->getAutoExpireEnabled()) {
            $expireDays = $this->appSettings->getAutoExpireOffsetDays();
            $expireTimestamp = $timestamp + ($expireDays * 24 * 60 * 60);
        } else {
            $expireTimestamp = 0;
        }
        $this->inquiry->setExpire($expireTimestamp);
        $this->inquiry->setShowResults(Inquiry::SHOW_RESULTS_ALWAYS);

        // ── Visibility (1.8) ──
        $this->inquiry->setVisibility($dto->visibility);

        if ($dto->visibility === Inquiry::VISIBILITY_GROUPS) {
            $groups = $dto->visibilityGroups ?? [];

            // Fallback to owned group if client sent nothing
            if (empty($groups)) {
                $ownedGroup = $dto->ownedGroup;
                if ($ownedGroup !== '' && $ownedGroup !== null) {
                    $groups = [$ownedGroup];
                }
            }

            $groups = $this->validateGroups($groups);

            $this->inquiry->setVisibilityGroups($groups);
            $this->inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_PUBLISHED);
            $this->inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_ACCEPTED);
        } else {
            $this->inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_DRAFT);
            $this->inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_DRAFT);
            $this->inquiry->setVisibilityGroups([]);
        }

        $this->inquiry = $this->inquiryMapper->insert($this->inquiry);

        if ($this->inquiry->getVisibility() === Inquiry::VISIBILITY_GROUPS) {
            $this->inquiryMapper->saveVisibilityGroups($this->inquiry);
        }

        if ($this->inquiry->getVisibility() === Inquiry::VISIBILITY_USERS) {
            $this->inquiryMapper->saveUserVisibility($this->inquiry);
        }

        // Get fields configuration for this inquiry type
        $fieldsDefinition = $this->getFields($dto->type);
        if (!empty($fieldsDefinition) && !empty($dto->miscFields)) {
            foreach ($fieldsDefinition as &$fieldDef) {
                $key = $fieldDef['key'];
                if (array_key_exists($key, $dto->miscFields)) {
                    $fieldDef['default'] = $dto->miscFields[$key];
                }
            }
            unset($fieldDef);
        }

        $this->inquiryMapper->saveDynamicFields($this->inquiry, $fieldsDefinition);

        $this->eventDispatcher->dispatchTyped(new InquiryCreatedEvent($this->inquiry));

        return $this->inquiry;
    }

    /**
     * Validate that group IDs exist in Nextcloud
     */
    private function validateGroups(array $groupIds): array
    {
        $validGroups = [];
        foreach ($groupIds as $groupId) {
            if ($this->groupManager->groupExists($groupId)) {
                $validGroups[] = $groupId;
            }
        }
        return $validGroups;
    }

    /**
     * Change only visibility of an inquiry
     */
    public function updateVisibility(int $inquiryId, string $visibility, ?array $groups = null): Inquiry
    {
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);

        if (!in_array($visibility, $this->getValidVisibility())) {
            throw new InvalidAccessException('Invalid visibility type');
        }

        $this->inquiry->setVisibility($visibility);

        if ($visibility === Inquiry::VISIBILITY_GROUPS && is_array($groups)) {
            $validGroups = $this->validateGroups($groups);
            $this->inquiry->setVisibilityGroups($validGroups);
            $this->inquiryMapper->saveVisibilityGroups($this->inquiry);
        } else {
            $this->inquiry->setVisibilityGroups([]);
            $this->inquiryMapper->saveVisibilityGroups($this->inquiry);
        }

        // Clear user visibility if switching from users
        if ($visibility !== Inquiry::VISIBILITY_USERS) {
            $this->inquiry->setVisibilityUsers([]);
            $this->inquiryMapper->saveUserVisibility($this->inquiry);
        }

        $this->inquiry = $this->inquiryMapper->update($this->inquiry);
        $this->eventDispatcher->dispatchTyped(new InquiryUpdatedEvent($this->inquiry));

        return $this->inquiry;
    }

    /**
     * Partially update an inquiry from DTO
     *
     * @param  int        $inquiryId
     * @param  InquiryDto $dto
     * @return Inquiry
     * @throws DoesNotExistException|MultipleObjectsReturnedException|\RuntimeException
     */
    public function updatePartial(int $inquiryId, InquiryDto $dto): Inquiry
    {
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        if ($dto->type != Inquiry::TYPE_DEBATE) {
            $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);
        }

        $timestamp = time();

        // Update only provided fields
        $this->inquiry->setTitle($dto->title);

        if ($dto->description !== null) {
            $this->inquiry->setDescription($dto->description);
        }

        if ($dto->parentId !== null) {
            $this->inquiry->setParentId($dto->parentId);
        }
        if ($dto->locationId !== null) {
            $this->inquiry->setLocationId($dto->locationId);
        }
        if ($dto->categoryId !== null) {
            $this->inquiry->setCategoryId($dto->categoryId);
        }

        $this->inquiry->setLastInteraction($timestamp);
        $this->inquiry = $this->inquiryMapper->update($this->inquiry);

        // Update misc fields if provided
        $fields = $this->getFields($this->inquiry->getType());
        if ($dto->miscFields) {
            $this->inquiryMapper->updateDynamicFields($this->inquiry, $dto->miscFields, $fields);
        }

        $this->eventDispatcher->dispatchTyped(new InquiryUpdatedEvent($this->inquiry));

        return $this->inquiry;
    }

    /**
     * Get valid values for visibility
     */
    private function getValidVisibility(): array
    {
        return [
            Inquiry::VISIBILITY_PRIVATE,
            Inquiry::VISIBILITY_EVERYONE,
            Inquiry::VISIBILITY_GROUPS,
            Inquiry::VISIBILITY_PARTICIPANTS,
        ];
    }

    /**
     * Get valid values for showResult
     */
    private function getValidShowResults(): array
    {
        return [
            Inquiry::SHOW_RESULTS_ALWAYS,
            Inquiry::SHOW_RESULTS_CLOSED,
            Inquiry::SHOW_RESULTS_NEVER,
        ];
    }

    /**
     * Update inquiry configuration
     *
     * @return Inquiry
     */
    public function updateConfig(int $inquiryId, array $inquiryConfiguration): Inquiry
    {
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);

        // Validate values
        if (isset($inquiryConfiguration['showResults']) && !in_array($inquiryConfiguration['showResults'], $this->getValidShowResults())) {
            throw new InvalidShowResultsException('Invalid value for prop showResults');
        }

        // Visibility block (1.8)
        $visibility = $inquiryConfiguration['visibility'] ?? null;
        if ($visibility !== null) {
            if (!in_array($visibility, $this->getValidVisibility())) {
                throw new InvalidAccessException('Invalid value for prop visibility: ' . $visibility);
            }
            $this->inquiry->setVisibility($visibility);
        }

        if ($visibility === Inquiry::VISIBILITY_GROUPS && isset($inquiryConfiguration['visibilityGroups'])) {
            $groups = $inquiryConfiguration['visibilityGroups'];
            if (is_array($groups)) {
                $validGroups = $this->validateGroups($groups);
                $this->inquiry->setVisibilityGroups($validGroups);
                $this->inquiryMapper->saveVisibilityGroups($this->inquiry);
            }
        } elseif ($visibility !== null && $visibility !== Inquiry::VISIBILITY_GROUPS) {
            // Clear groups if visibility is not 'groups'
            $this->inquiry->setVisibilityGroups([]);
            $this->inquiryMapper->saveVisibilityGroups($this->inquiry);
        }

        $this->logger->debug(
            'DEBUG allowComment = ' . var_export($inquiryConfiguration['allowComment'] ?? 'KEY_MISSING', true),
            ['app' => 'agora']
        );

        if (array_key_exists('allowComment', $inquiryConfiguration)) {
            $value = $inquiryConfiguration['allowComment'];

            if ($value === null) {
                $this->inquiry->setAllowComment(null);
            } elseif (!$value) {
                $this->inquiry->setAllowComment(0);
            } else {
                $this->inquiry->setAllowComment(1);
            }
        }

        if (isset($inquiryConfiguration['expire'])) {
            $this->inquiry->setExpire($inquiryConfiguration['expire']);
        }

        if (isset($inquiryConfiguration['forceConfidentialComments'])) {
            $this->inquiry->setForceConfidentialComments($inquiryConfiguration['forceConfidentialComments'] ? 1 : 0);
        }

        if (isset($inquiryConfiguration['supportFeature'])) {
            $this->inquiry->setSupportFeature($inquiryConfiguration['supportFeature']);
        }

        if (isset($inquiryConfiguration['showResults'])) {
            $this->inquiry->setShowResults($inquiryConfiguration['showResults']);
        }

        $this->inquiry = $this->inquiryMapper->update($this->inquiry);

        $this->eventDispatcher->dispatchTyped(new InquiryUpdatedEvent($this->inquiry));

        return $this->inquiry;
    }

    /**
     * Update timestamp for last interaction with inquiries
     */
    public function setLastInteraction(int $inquiryId): void
    {
        if ($inquiryId) {
            $this->inquiryMapper->setLastInteraction($inquiryId);
        }
    }

    /**
     * Move to archive or restore with recursive functionality.
     * Uses simple recursion: calls itself on each child.
     *
     * @return array [inquiry: Inquiry, archivedCount: int]
     */
    public function toggleArchiveRecursive(int $inquiryId, ?bool $archiveState = null): array
    {
        // Get the inquiry
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_DELETE);

        // Determine archive state if not provided
        if ($archiveState === null) {
            $archiveState = !$this->inquiry->getArchived();
        }

        $archivedTime = $archiveState ? time() : 0;
        $archivedCount = 1;

        try {
            // Archive/restore this inquiry - ONLY set archived, NOT deleted!
            $this->inquiry->setArchived($archivedTime);
            // DO NOT setDeleted() - that's for permanent deletion
            $this->inquiry->setLastInteraction(time());

            if ($archiveState) {
                $this->eventDispatcher->dispatchTyped(new InquiryArchivedEvent($this->inquiry));
            } else {
                $this->eventDispatcher->dispatchTyped(new InquiryRestoredEvent($this->inquiry));
            }

            $this->inquiry = $this->inquiryMapper->update($this->inquiry);

            // Archive/restore all options for this inquiry
            $options = $this->optionService->getByTargetId($inquiryId);
            foreach ($options as $option) {
                try {
                    $result = $this->optionService->toggleArchiveRecursive($option->getId(), $archiveState);
                    $archivedCount += $result['archivedCount'];
                } catch (\Exception $e) {
                    $this->logger->error("Failed to archive/restore option {$option->getId()}: " . $e->getMessage());
                }
            }

            // RECURSION: Call the same method on each child inquiry
            $childIds = $this->inquiryMapper->getChildInquiryIds($inquiryId);
            foreach ($childIds as $childId) {
                try {
                    $result = $this->toggleArchiveRecursive($childId, $archiveState);
                    $archivedCount += $result['archivedCount'];
                } catch (ForbiddenException $e) {
                    $this->logger->error("Permission denied for child inquiry {$childId}: " . $e->getMessage());
                    continue;
                } catch (\Exception $e) {
                    $this->logger->error("Error processing child inquiry {$childId}: " . $e->getMessage());
                    continue;
                }
            }

            return [
                'inquiry' => $this->inquiry,
                'archivedCount' => $archivedCount
            ];
        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * Get inquiry with trending scores included
     */

    public function getWithTrending(int $inquiryId): array
    {
        $inquiry = $this->get($inquiryId);
        $dto     = $this->toReadDto($inquiry);

        // Keep shape identical to InquiryController::getFullInquiry()
        $dto->isShared   = $inquiry->getIsShared();
        $dto->shares     = [];   // not fetched here; empty is correct for this path
        // participationPolicies already set by fromInquiry() when user has edit

        $inquiryData = $inquiry->jsonSerialize();
        $inquiryData['effectivePermissions']  = $dto->effectivePermissions;
        $inquiryData['participationPolicies'] = $dto->participationPolicies;
        $inquiryData['isShared']              = $dto->isShared;
        $inquiryData['shares']                = $dto->shares;

        $trendingScores = $this->trendingService->getTrendingScoresWithFallback($inquiryId);
        $inquiryData['trending'] = $trendingScores;

        if (isset($inquiryData['childs']) && is_array($inquiryData['childs'])) {
            foreach ($inquiryData['childs'] as &$option) {
                if (isset($option['id']) && isset($trendingScores[$option['id']])) {
                    $option['trendingScore'] = $trendingScores[$option['id']]['score']
                        ?? $trendingScores[$option['id']];
                }
            }
        }

        return $inquiryData;
    }

    /**
     * Move to archive or restore
     *
     * @return Inquiry
     */
    public function toggleArchive(int $inquiryId): Inquiry
    {
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_DELETE);

        $this->inquiry->setArchived($this->inquiry->getArchived() ? 0 : time());

        if ($this->inquiry->getArchived()) {
            $this->eventDispatcher->dispatchTyped(new InquiryArchivedEvent($this->inquiry));
            $this->inquiry->setPublicationStatus('archived');
        } else {
            $this->eventDispatcher->dispatchTyped(new InquiryRestoredEvent($this->inquiry));
            $this->inquiry->setPublicationStatus('published');
        }
        $this->inquiry = $this->inquiryMapper->update($this->inquiry);

        return $this->inquiry;
    }

    /**
     * Delete inquiry with recursive deletion
     * Wrapped in a transaction — either everything is removed or nothing.
     *
     * @return Inquiry
     */
    public function delete(int $inquiryId): Inquiry
    {

        try {
            try {
                $this->inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
            } catch (DoesNotExistException $e) {
                throw new AlreadyDeletedException('Inquiry not found, assume already deleted');
            }

            $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_DELETE);

            // RECURSION with permission checks
            $childIds = $this->inquiryMapper->getChildInquiryIds($inquiryId);
            foreach ($childIds as $childId) {
                try {
                    // Check permission for child first
                    $childInquiry = $this->inquiryMapper->get($childId, withRoles: true);
                    $childInquiry->request(Inquiry::PERMISSION_INQUIRY_DELETE);
                    $this->delete($childId);
                } catch (ForbiddenException $e) {
                    $this->logger->error("Permission denied for child inquiry {$childId}: " . $e->getMessage());
                    continue;
                } catch (\Exception $e) {
                    $this->logger->error("Error deleting child inquiry {$childId}: " . $e->getMessage());
                    continue;
                }
            }

            // Delete all options
            $options = $this->optionService->getByTargetId($inquiryId);
            foreach ($options as $option) {
                try {
                    $this->optionService->delete($option->getId());
                } catch (\Exception $e) {
                    $this->logger->error("Failed to delete option {$option->getId()}: " . $e->getMessage());
                }
            }

            // Delete this inquiry
            $this->eventDispatcher->dispatchTyped(new InquiryDeletedEvent($this->inquiry));
            $this->inquiry->setDeleted(time());
            $this->inquiry->setArchived(time());
            $this->inquiry->setLastInteraction(time());

            $this->inquiryMapper->delete($this->inquiry);

            return $this->inquiry;

        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * Close inquiry
     *
     * @return Inquiry
     */
    public function close(int $inquiryId): Inquiry
    {
        $this->inquiryMapper->get($inquiryId, withRoles: true)->request(Inquiry::PERMISSION_INQUIRY_EDIT);
        return $this->toggleClose($inquiryId, time() - 5);
    }

    /**
     * Reopen inquiry
     *
     * @return Inquiry
     */
    public function reopen(int $inquiryId): Inquiry
    {
        $this->inquiryMapper->get($inquiryId, withRoles: true)->request(Inquiry::PERMISSION_INQUIRY_EDIT);
        return $this->toggleClose($inquiryId, 0);
    }

    /**
 * Load all misc fields for an inquiry and hydrate the entity.
 *
 * @return array<string, ?string> key => value map
 */
    public function loadMiscFields(Inquiry $inquiry): array
    {
        $id = $inquiry->getId();
        if ($id === null) {
            return [];
        }

        $miscEntities = $this->inquiryMiscMapper->findByInquiryId((int) $id);

        $inquiry->setMiscFields($miscEntities); // hydrates $this->miscFields

        return $inquiry->getMiscArray();
    }

    /**
     * Find  inquiry by id
     *
     * @return Inquiry
     */
    public function findById(int $inquiryId): Inquiry
    {
        $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        $inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);
        return $inquiry;
    }

    /**
     * Close inquiry
     *
     * @return Inquiry
     */
    private function toggleClose(int $inquiryId, int $expiry): Inquiry
    {
        $this->inquiry = $this->inquiryMapper->find($inquiryId);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);

        $this->inquiry->setExpire($expiry);
        if ($expiry > 0) {
            $this->eventDispatcher->dispatchTyped(new InquiryCloseEvent($this->inquiry));
        } else {
            $this->eventDispatcher->dispatchTyped(new InquiryReopenEvent($this->inquiry));
        }

        $this->inquiry = $this->inquiryMapper->update($this->inquiry);

        return $this->inquiry;
    }

    /**
     * Set status of inquiry
     */
    public function setInquiryStatus(int $inquiryId, string $status): Inquiry
    {
        $inquiry = $this->inquiryMapper->find($inquiryId);
        $inquiry->setInquiryStatus($status);
        $this->inquiryMapper->update($inquiry);

        return $inquiry;
    }

    /**
     * Set Moderation status of inquiry
     */
    public function setModerationStatus(int $inquiryId, string $status): Inquiry
    {
        $inquiry = $this->inquiryMapper->find($inquiryId);
        $inquiry->setModerationStatus($status);
        $this->inquiryMapper->update($inquiry);

        return $inquiry;
    }

    /**
     * Clone inquiry
     *
     * @return Inquiry
     */
    public function clone(int $inquiryId, string $inquiryType): Inquiry
    {
        $origin = $this->inquiryMapper->get($inquiryId, withRoles: true);
        $origin->request(Inquiry::PERMISSION_INQUIRY_VIEW);
        $this->appSettings->getInquiryCreationAllowed();

        $this->inquiry = new Inquiry();
        $this->inquiry->setCreated(time());
        $this->inquiry->setOwner($this->userSession->getCurrentUserId());
        $this->inquiry->setTitle('Clone of ' . $origin->getTitle());
        $this->inquiry->setDeleted(0);
        $this->inquiry->setVisibility(Inquiry::VISIBILITY_PRIVATE);
        $this->inquiry->setAllowComment($origin->getAllowComment());
        $this->inquiry->setSupportFeature($origin->getSupportFeature());

        if ($inquiryType) {
            $this->inquiry->setType($inquiryType);
        } else {
            $this->inquiry->setType($origin->getType());
        }

        $this->inquiry->setDescription($origin->getDescription());
        $this->inquiry->setExpire($origin->getExpire());
        // deanonymize cloned inquiries by default, to avoid locked anonymous inquiries
        $this->inquiry->setShowResults($origin->getShowResults());

        $this->inquiry = $this->inquiryMapper->insert($this->inquiry);
        $this->eventDispatcher->dispatchTyped(new InquiryUpdatedEvent($this->inquiry));
        return $this->inquiry;
    }

    /**
     * Collect email addresses from participants
     */
    public function getParticipantsEmailAddresses(int $inquiryId): array
    {
        $this->inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        $this->inquiry->request(Inquiry::PERMISSION_INQUIRY_EDIT);

        $supports = $this->inquiryMapper->findParticipantsByInquiry($this->inquiry->getId());
        $list = [];
        foreach ($supports as $support) {
            $user = $support->getUser();
            $list[] = [
                'displayName' => $user->getDisplayName(),
                'emailAddress' => $user->getEmailAddress(),
                'combined' => $user->getEmailAndDisplayName(),
            ];
        }
        return $list;
    }

    /**
     * Get valid values for configuration options
     *
     * @return array
     */
    public function getValidEnum(): array
    {
        return [
            'visibility' => $this->getValidVisibility(),
            'showResults' => $this->getValidShowResults(),
        ];
    }

    /**
     * Run a moderation/status action on an inquiry.
     */
    public function applyAction(int $inquiryId, string $action): Inquiry
    {
        $inquiry = $this->inquiryMapper->get($inquiryId, withRoles: true);
        if (!$inquiry) {
            throw new \Exception('Inquiry not found');
        }

        $inquiry->request(Inquiry::PERMISSION_INQUIRY_VIEW);   // ← ADD (main)

        $user = $this->userSession->getCurrentUser();
        $selfAccept = !$this->appSettings->getUseModeration()
            || ($user->getIsOfficial() && $this->appSettings->getOfficialBypassModeration());

        $allowed = match ($action) {
            'save_draft', 'submit_for_moderate' => $inquiry->getIsAllowed(Inquiry::PERMISSION_INQUIRY_EDIT),
            'submit_for_accepted' => $user->getIsModerator()
            || ($selfAccept && $inquiry->getIsAllowed(Inquiry::PERMISSION_INQUIRY_EDIT)),
            'submit_for_rejected' => $user->getIsModerator(),
            default => true,
        };
        if (!$allowed) {
            throw new ForbiddenException('denied action ' . $action);
        }

        $timestamp = time();

        switch ($action) {
            case 'save_draft':
                $inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_PENDING);
                $inquiry->setInquiryStatus('waiting_approval');
                $inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_PENDING);
                $inquiry->setLastInteraction($timestamp);
                $inquiry = $this->inquiryMapper->update($inquiry);
                break;

            case 'submit_for_moderate':
                $inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_PENDING);
                $inquiry->setInquiryStatus('waiting_approval');
                $inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_PENDING);
                $inquiry->setLastInteraction($timestamp);
                $inquiry = $this->inquiryMapper->update($inquiry);
                break;

            case 'submit_for_accepted':
                $inquiry->setVisibility(Inquiry::VISIBILITY_PRIVATE);
                $inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_PUBLISHED);
                $inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_ACCEPTED);
                $inquiry->setLastInteraction($timestamp);

                // ← Preserve the creator's chosen status if it is still valid
                //   for this inquiry type (fix from main).
                $statuses = $this->inquiryStatusMapper->findByInquiryType($inquiry->getType());
                $validKeys = array_map(fn ($s) => $s->getStatusKey(), $statuses);
                $currentStatus = $inquiry->getInquiryStatus();

                if (empty($currentStatus) || !in_array($currentStatus, $validKeys, true)) {
                    if (!empty($statuses)) {
                        usort($statuses, fn ($a, $b) => $a->getSortOrder() <=> $b->getSortOrder());
                        $firstStatus = $statuses[0] ?? null;
                        if ($firstStatus !== null) {
                            $inquiry->setInquiryStatus($firstStatus->getStatusKey());
                        }
                    }
                }
                $inquiry = $this->inquiryMapper->update($inquiry);
                break;

            case 'submit_for_rejected':
                $inquiry->setVisibility(Inquiry::VISIBILITY_PRIVATE);
                $inquiry->setPublicationStatus(Inquiry::PUBLICATION_STATUS_DRAFT);
                $inquiry->setModerationStatus(Inquiry::MODERATION_STATUS_REJECTED);
                $inquiry->setInquiryStatus('rejected');
                $inquiry->setLastInteraction($timestamp);
                $inquiry = $this->inquiryMapper->update($inquiry);
                break;

            default:
                throw new \InvalidArgumentException("Unknown action '$action'");
        }

        return $inquiry;
    }

}
