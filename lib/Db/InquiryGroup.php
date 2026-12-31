<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Db;

use JsonSerializable;
use OCA\Agora\Exceptions\ForbiddenException;
use OCA\Agora\Helper\Container;
use OCA\Agora\UserSession;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * @psalm-api
 * @method int getId()
 * @method void setId(int $value)
 * @method ?int getParentId()
 * @method void setParentId(?int $value)
 * @method int getCreated()
 * @method void setCreated(int $value)
 * @method int getDeleted()
 * @method void setDeleted(int $value)
 * @method ?string getDescription()
 * @method void setDescription(?string $value)
 * @method string getGroupStatus()
 * @method void setGroupStatus(string $value)
 * @method string getType()
 * @method void setType(string $value)
 * @method string getOwner()
 * @method void setOwner(string $value)
 * @method string getTitle()
 * @method void setTitle(string $value)
 * @method ?string getTitleExt()
 * @method void setTitleExt(?string $value)
 * @method bool getProtected()
 * @method void setProtected(?bool $value)
 * @method int getOrder()
 * @method void setOrder(int $value)
 * @method ?int getExpire()
 * @method void setExpire(?int $value)
 * @method ?string getMetadata()
 * @method void setMetadata(?string $value)
 * @method ?int getCoverId()
 * @method void setCoverId(?int $value)
 * @method string getVisibility()
 * @method void setVisibility(string $value)
 */
class InquiryGroup extends EntityWithUser implements JsonSerializable
{
    public const TABLE = 'agora_inq_group';
    public const RELATION_TABLE = 'agora_groups_inquiries';
    public const CONCAT_SEPARATOR = ',';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';
    public const STATUS_DRAFT = 'draft';

    // User roles
    public const ROLE_USER = 'user';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_EMAIL = 'email';
    public const ROLE_CONTACT = 'contact';
    public const ROLE_EXTERNAL = 'external';
    public const ROLE_OWNER = 'owner';
    public const ROLE_NONE = 'none';
    public const ROLE_COMISSIONS = 'comissions';
    public const ROLE_ASSOCIATIONS = 'associations';
    public const ROLE_OFFICIAL = 'official';

    public const PERMISSION_VIEW = 'view';
    public const PERMISSION_EDIT = 'edit';
    public const PERMISSION_DELETE = 'delete';
    public const PERMISSION_ADD_INQUIRIES = 'addInquiries';
    public const PERMISSION_REORDER_INQUIRIES = 'reorderInquiries';
    public const PERMISSION_CHANGE_OWNER = 'changeOwner';
    public const PERMISSION_ARCHIVE = 'archive';
    public const PERMISSION_CLONE = 'clone';

    public const VISIBILITY_PRIVATE = 'private';
    public const VISIBILITY_EVERYONE = 'everyone';
    public const VISIBILITY_GROUPS = 'groups';
    public const VISIBILITY_USERS = 'users';
    public const VISIBILITY_PARTICIPANTS = 'participants';

    private const ALLOWED_PARTICIPATION_BY_VISIBILITY = [
    self::VISIBILITY_PRIVATE => [
        Participation::POLICY_NONE,
    ],
    self::VISIBILITY_GROUPS => [
        Participation::POLICY_GROUPS,
    ],
    self::VISIBILITY_USERS => [
        Participation::POLICY_USERS,
    ],
    self::VISIBILITY_PARTICIPANTS => [
        Participation::POLICY_NONE,
        Participation::POLICY_EVERYONE,
        Participation::POLICY_USERS,
        Participation::POLICY_GROUPS,
        Participation::POLICY_LOTTERY,
    ],
    self::VISIBILITY_EVERYONE => [
        Participation::POLICY_NONE,
        Participation::POLICY_EVERYONE,
        Participation::POLICY_USERS,
        Participation::POLICY_GROUPS,
        Participation::POLICY_LOTTERY,
    ],
    ];

    protected UserSession $userSession;
    protected IGroupManager $groupManager;

    // ── Schema columns ────────────────────────────────────────────────
    public $id = null;
    protected ?int $parentId = null;
    protected int $created = 0;
    protected int $deleted = 0;
    protected string $title = '';
    protected string $owner = '';
    protected string $type = 'default';
    protected string $visibility = self::VISIBILITY_EVERYONE;
    /** @var string[] */
    protected ?array $visibilityGroups = [];
    /** @var string[] */
    protected ?array $visibilityUsers = [];
    protected string $groupStatus = self::STATUS_ACTIVE;
    protected ?string $description = null;
    protected ?string $titleExt = null;
    protected int $order = 0;
    protected ?int $expire = null;
    protected ?array $metadata = null;
    protected ?int $coverId = null;
    protected ?bool $protected = false;
    protected ?string $supportResult = null;
    protected ?string $supportEngine = null;

    // ── Joined / injected data ───────────────────────────────────────
    protected ?string $inquiryIds = '';
    protected array $miscFields = [];
    protected array $childs = [];
    protected bool $isShared = false;
    private ?int $participationLevel = null;
    protected ?Participation $participationPolicy = null;
    protected LoggerInterface $logger;

    public function __construct()
    {
        $this->addType('parentId', 'integer');
        $this->addType('created', 'integer');
        $this->addType('deleted', 'integer');
        $this->addType('title', 'string');
        $this->addType('owner', 'string');
        $this->addType('type', 'string');
        $this->addType('visibility', 'string');
        $this->addType('visibilityGroups', 'json');
        $this->addType('visibilityUsers', 'json');
        $this->addType('groupStatus', 'string');
        $this->addType('description', 'string');
        $this->addType('titleExt', 'string');
        $this->addType('order', 'integer');
        $this->addType('expire', 'integer');
        $this->addType('metadata', 'json');
        $this->addType('coverId', 'integer');
        $this->addType('protected', 'boolean');
        $this->addType('supportResult', 'string');
        $this->addType('supportEngine', 'string');
        $this->addType('inquiryIds', 'string');
        $this->addType('miscFields', 'json');
        $this->addType('childs', 'json');

        $this->userSession = Container::queryClass(UserSession::class);
        $this->groupManager = Container::queryClass(IGroupManager::class);
        $this->logger = Container::queryClass(LoggerInterface::class);
    }

    public function add(InquiryGroup $inquiryGroup): InquiryGroup
    {
        $userId = $this->userSession->getCurrentUserId();
        if ($userId === '') {
            throw new ForbiddenException('Must be logged in to create an inquiry group');
        }

        $isAdmin = $this->userSession->isAdmin();
        $isGroupEditor = false;
        try {
            $isGroupEditor = (bool) $this->userSession->isGroupEditor();
        } catch (\Throwable $e) {
            $isGroupEditor = false;
        }

        if (!$isAdmin && !$isGroupEditor) {
            throw new ForbiddenException(
                'Only admin or group editor may create an inquiry group'
            );
        }

        $inquiryGroup->setCreated(time());
        $inquiryGroup->setOwner($userId);
        return $this->insert($inquiryGroup);
    }

    // ── Visibility ────────────────────────────────────────────────────

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function setVisibility(string $visibility): void
    {
        $allowed = [
            self::VISIBILITY_PRIVATE,
            self::VISIBILITY_EVERYONE,
            self::VISIBILITY_GROUPS,
            self::VISIBILITY_USERS,
            self::VISIBILITY_PARTICIPANTS,
        ];
        $this->visibility = in_array($visibility, $allowed, true)
            ? $visibility
            : self::VISIBILITY_PRIVATE;
    }
    /**
     * @return string[]
     */
    public function getVisibilityGroups(): array
    {
        return $this->visibilityGroups ?? [];
    }

    public function setVisibilityGroups(?array $visibilityGroups): void
    {
        $this->visibilityGroups = $visibilityGroups ?? [];
    }

    /**
     * @return string[]
     */
    public function getVisibilityUsers(): array
    {
        return $this->visibilityUsers ?? [];
    }

    public function setVisibilityUsers(?array $visibilityUsers): void
    {
        $this->visibilityUsers = $visibilityUsers ?? [];
    }

    // ── Support ───────────────────────────────────────────────────────

    public function getSupportResult(): ?array
    {
        if ($this->supportResult === null || $this->supportResult === '') {
            return null;
        }
        $decoded = json_decode($this->supportResult, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function setSupportResult(?array $value): void
    {
        $this->supportResult = $value === null ? null : json_encode($value);
    }

    public function getSupportEngine(): array
    {
        if ($this->supportEngine === null || $this->supportEngine === '') {
            return [];
        }
        $decoded = json_decode($this->supportEngine, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function setSupportEngine(?array $value): void
    {
        $this->supportEngine = $value === null ? null : json_encode($value);
    }

    // ── Inquiry IDs ───────────────────────────────────────────────────

    public function getIsShared(): bool
    {
        return $this->isShared;
    }

    public function setIsShared(bool $value): void
    {
        $this->isShared = $value;
    }

    /**
     * @return int[]
     */
    public function getInquiryIds(): array
    {
        if (!$this->inquiryIds) {
            return [];
        }
        return array_map('intval', explode(self::CONCAT_SEPARATOR, $this->inquiryIds));
    }

    public function setInquiryIds(array $inquiryIds): void
    {
        $this->inquiryIds = implode(self::CONCAT_SEPARATOR, array_map('intval', $inquiryIds));
    }

    public function hasInquiry(int $inquiryId): bool
    {
        return in_array($inquiryId, $this->getInquiryIds(), true);
    }

    // ── Children ──────────────────────────────────────────────────────

    public function getChilds(): array
    {
        return $this->childs;
    }

    public function setChilds(array $childs): void
    {
        $this->childs = $childs;
    }

    // ── Misc fields ───────────────────────────────────────────────────

    public function getMiscArray(): array
    {
        return $this->miscFields;
    }

    /** Alias of {@see getMiscArray()} for callers that prefer the plural form. */
    public function getMiscFields(): array
    {
        return $this->miscFields;
    }

    /**
     * Accepts either:
     *   - a list of ['key' => ..., 'value' => ...] entries, or
     *   - a plain key => value map.
     */
    public function setMiscFields(array $misc): void
    {
        foreach ($misc as $key => $value) {
            if (is_array($value) && isset($value['key'])) {
                $fieldKey = (string) $value['key'];
                $this->miscFields[$fieldKey] = $value['value'] ?? null;
                continue;
            }
            $this->miscFields[(string) $key] = $value;
        }
    }

    public function initializeMiscFields(array $fieldsDefinition): void
    {
        foreach ($fieldsDefinition as $field) {
            $key = $field['key'] ?? null;
            if ($key !== null) {
                $this->miscFields[(string) $key] = $field['default'] ?? null;
            }
        }
    }

    public function getMiscField(string $key): mixed
    {
        return $this->miscFields[$key] ?? null;
    }

    public function setMiscField(string $key, mixed $value): void
    {
        $this->miscFields[$key] = $value;
    }

    // ── Slug ──────────────────────────────────────────────────────────

    public function getSlug(): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9\s]/', '', $this->getTitle() ?: 'group');
        if ($slug === '' || $slug === null) {
            $slug = 'group';
        }
        return strtolower(str_replace(' ', '-', $slug)) . '-' . $this->getId();
    }

    // ── Role ──────────────────────────────────────────────────────────

    public function getUserRole(): string
    {
        $currentUserId = $this->userSession->getCurrentUserId();

        if ($currentUserId === '') {
            return self::ROLE_NONE;
        }

        if ($this->getOwner() === $currentUserId) {
            return self::ROLE_OWNER;
        }

        if ($this->userSession->isAdmin()) {
            return self::ROLE_ADMIN;
        }

        if ($this->isGroupEditor()) {
            return self::ROLE_ADMIN; // group editor is a delegated admin for this entity
        }

        return self::ROLE_NONE;
    }

    private function isGroupEditor(): bool
    {
        try {
            return (bool) $this->userSession->isGroupEditor();
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ── Frontend objects ──────────────────────────────────────────────

    public function getConfigurationArray(): array
    {
        return [
            'visibility' => $this->getVisibility(),
            'visibilityGroups' => $this->getVisibilityGroups(),
            'visibilityUsers' => $this->getVisibilityUsers(),
            'expire' => $this->getExpire(),
            'supportEngine' => $this->getSupportEngine(),
            'description' => $this->getDescription(),
        'protected' => (bool) $this->getProtected(),
            'titleExt' => $this->getTitleExt(),
        ];
    }

    public function getStatusArray(): array
    {
        return [
            'groupStatus' => $this->getGroupStatus(),
            'created' => $this->getCreated(),
            'deleted' => $this->getDeleted(),
            'supportResult' => $this->getSupportResult(),
        ];
    }

    private function getIsInvolved(): bool
    {
        return (
            $this->getIsInquiryGroupOwner()
            || $this->getIsParticipant()
            || $this->getIsShared()
        );
    }

    public function getIsInquiryGroupOwner(): bool
    {
        return ($this->getUserRole() === self::ROLE_OWNER);
    }

    /**
     * Core logic: resolve whether the current user may participate,
     * taking both visibility defaults and the configured policy into account.
     *
     * Rules enforced:
     *   private      + none                                            → none (owner excepted)
     *   groups       + groups                                          → same group IDs
     *   users        + users                                           → same user IDs
     *   participants + none | everyone | users | groups | lottery      → audience = policy
     *   everyone     + none | everyone | users | groups | lottery      → open view, policy restricts participation
     */
    private function evaluateCanParticipate(): bool
    {
        $userId = $this->userSession->getCurrentUserId();
        $visibility = $this->getVisibility();
        $policyType = $this->participationPolicy?->getPolicyType();

        if ($this->getIsInquiryGroupOwner()) {
            return true;
        }
        if ($policyType === null) {
            return match ($visibility) {
                self::VISIBILITY_PRIVATE => false,
                self::VISIBILITY_GROUPS => $this->userIsInGroups($userId, $this->getVisibilityGroups()),
                self::VISIBILITY_USERS => in_array($userId, $this->getVisibilityUsers(), true),
                // No policy row: fall back to the resolved participation level
                // (populated from participation relations / shares by the mapper).
                self::VISIBILITY_PARTICIPANTS => $this->getParticipationLevel() > 0,
                self::VISIBILITY_EVERYONE => false,
                default => false,
            };
        }

        switch ($policyType) {
            case Participation::POLICY_EVERYONE:
                return $this->matchesVisibilityAudience($userId);

            case Participation::POLICY_USERS:
            case Participation::POLICY_GROUPS:
            case Participation::POLICY_LOTTERY:
                return $this->getParticipationLevel() > 0;

            default:
                return false;
        }
    }

    public function getParticipationPolicy(): ?Participation
    {
        return $this->participationPolicy;
    }

    /**
     * Set the participation policy after validating that it is compatible
     * with the current visibility. Throws ForbiddenException on illegal
     * combinations (e.g. private + everyone, groups + everyone, users + groups).
     */
    public function setParticipationPolicy(?Participation $policy, bool $evaluate = true): void
    {
        $this->participationPolicy = $policy;

        if ($policy !== null && $evaluate) {
            $allowed = self::ALLOWED_PARTICIPATION_BY_VISIBILITY[$this->getVisibility()] ?? [];

            if (!in_array($policy->getPolicyType(), $allowed, true)) {
                $fallbackType = $allowed[0] ?? Participation::POLICY_NONE;

                if ($policy->getPolicyType() !== $fallbackType) {
                    $coerced = new Participation();
                    $coerced->setTargetType($policy->getTargetType());
                    $coerced->setTargetId($policy->getTargetId());
                    $coerced->setPolicyType($fallbackType);

                    $config = $policy->getPolicyConfig() ?? [];
                    if ($fallbackType === Participation::POLICY_NONE) {
                        $config = [];
                    }
                    $coerced->setPolicyConfig($config);

                    $policy = $coerced;
                }
            }
        }

        $this->participationPolicy = $policy;
    }

    public function getParticipationLevel(): int
    {
        $sessionShare = $this->userSession->getShare();
        $tokenLevel = ($sessionShare && $sessionShare->getId())
            ? (int) $sessionShare->getParticipationLevel()
            : 0;

        return (($this->participationLevel ?? 0) | $tokenLevel)
            & (ParticipationLevel::VOTE | ParticipationLevel::CREATE);
    }

    private function getIsParticipant(): bool
    {
        return $this->isCurrentUserParticipant();
    }

    private function getIsPersonallyInvited(): bool
    {
        return in_array(
            $this->getUserRole(),
            [
                self::ROLE_ADMIN,
                self::ROLE_USER,
                self::ROLE_EXTERNAL,
                self::ROLE_EMAIL,
                self::ROLE_CONTACT,
            ]
        );
    }

    private function getIsInvitedViaGroupShare(): bool
    {
        return false; // group has no groupShares join yet
    }

    private function getAllowVisibilityInquiry(): bool
    {
        if (defined('OC_CONSOLE')) {
            return true;
        }

        if ($this->getDeleted()) {
            return false;
        }

        $isLoggedIn = $this->userSession->getIsLoggedIn();

        // Privileged bypass: owner, admin, group editor.
        if ($isLoggedIn && (
            $this->getOwner() === $this->userSession->getCurrentUserId()
            || $this->userSession->isAdmin()
            || $this->isGroupEditor()
        )) {
            return true;
        }

        $user = $this->userSession->getCurrentUser();

        return match ($this->getVisibility()) {
            self::VISIBILITY_PRIVATE      => $this->getIsShared(),
            self::VISIBILITY_GROUPS       => $this->userIsInGroups($user->getId(), $this->getVisibilityGroups()),
            self::VISIBILITY_USERS        => in_array($user->getId(), $this->getVisibilityUsers(), true),
            self::VISIBILITY_PARTICIPANTS => $this->evaluateCanParticipate(),
            self::VISIBILITY_EVERYONE     => $isLoggedIn,
            default                       => false,
        };
    }

    private function matchesVisibilityAudience(string $userId): bool
    {
        return match ($this->getVisibility()) {
            self::VISIBILITY_PRIVATE => false,
            self::VISIBILITY_GROUPS => $this->userIsInGroups($userId, $this->getVisibilityGroups()),
            self::VISIBILITY_USERS => in_array($userId, $this->getVisibilityUsers(), true),
            default => true,
        };
    }

    private function getPrivilegeFlags(): array
    {
        $isLoggedIn = $this->userSession->getIsLoggedIn();
        $isOwner    = $isLoggedIn && $this->getOwner() === $this->userSession->getCurrentUserId();
        $isAdmin    = $isLoggedIn && $this->userSession->isAdmin();
        $isGroupEditor = $isLoggedIn && $this->isGroupEditor();
        $isPrivileged  = $isOwner || $isAdmin || $isGroupEditor;

        return [
            'isLoggedIn' => $isLoggedIn,
            'isOwner' => $isOwner,
            'isAdmin' => $isAdmin,
            'isGroupEditor' => $isGroupEditor,
            'isPrivileged' => $isPrivileged,
        ];
    }

    // Status helpers
    public function canParticipate(int $action = ParticipationLevel::CREATE): bool
    {
        // InquiryGroup only supports VOTE and CREATE participation bits.
        $action &= (ParticipationLevel::VOTE | ParticipationLevel::CREATE);
        if ($action === 0) {
            return false;
        }

        if ($this->getIsInquiryGroupOwner()) {
            return true;
        }
        if (!$this->getAllowVisibilityInquiry()) {
            return false;
        }
        return ($this->getParticipationLevel() & $action) !== 0;
    }

    private function userIsInGroups(string $userId, array $groupIds): bool
    {
        try {
            $user = $this->userSession->getCurrentUser();
            $userGroups = $user->getGroups();
            return !empty(array_intersect($groupIds, $userGroups));
        } catch (\Exception $e) {
            return false;
        }
    }

    private function isCurrentUserParticipant(): bool
    {
        return $this->evaluateCanParticipate();
    }

    public function setParticipationLevel(int $level): void
    {
        $this->participationLevel = $level;
    }

    public function getCurrentUserStatus(): array
    {
        $flags = $this->getPrivilegeFlags();
        $isParticipant = $flags['isLoggedIn'] ? $this->safeIsParticipant() : false;

        return [
            'isOwner' => $flags['isOwner'],
            'isLoggedIn' => $flags['isLoggedIn'],
            'userId' => $this->userSession->getCurrentUserId(),
            'userRole' => $this->getUserRole(),
            'canEdit' => $flags['isPrivileged'],
            'isProtected' => $this->getProtected(),
            'isGroupEditor' => $flags['isGroupEditor'],
            'isShared' => $this->getIsShared(),
            'participationLevel' => $this->getParticipationLevel(),
            'shareToken' => $this->userSession->getShare()?->getToken() ?? '',
            'isParticipant' => $isParticipant,
        ];
    }

    public function getPermissionsArray(): array
    {
        $flags = $this->getPrivilegeFlags();
        $isProtected = $this->getProtected();

        $isParticipant = $flags['isLoggedIn']
            ? $this->safeIsParticipant()
            : false;

        $canModifyGroup = $flags['isPrivileged'];

        $canAddInquiries = $flags['isPrivileged']
            || ($flags['isLoggedIn']
                && $this->getAllowVisibilityInquiry()
                && $this->canParticipate(ParticipationLevel::CREATE)
                && !$isProtected);

        return [
            self::PERMISSION_VIEW => $this->getAllowVisibilityInquiry(),
            self::PERMISSION_EDIT => $canModifyGroup,
            self::PERMISSION_DELETE => $canModifyGroup,
            self::PERMISSION_ADD_INQUIRIES => $canAddInquiries,
            self::PERMISSION_REORDER_INQUIRIES => $canModifyGroup,
            self::PERMISSION_CHANGE_OWNER => $canModifyGroup,
            self::PERMISSION_ARCHIVE => $canModifyGroup,
            // Clone: any logged-in user (unchanged). Decide explicitly:
            //   - privileged-only? → $flags['isPrivileged']
            //   - current behavior → $flags['isLoggedIn']
            self::PERMISSION_CLONE => $flags['isLoggedIn'],
        ];
    }

    private function safeIsParticipant(): bool
    {
        try {
            return $this->isCurrentUserParticipant();
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ── JSON ──────────────────────────────────────────────────────────

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->getId(),
            'parentId' => $this->getParentId(),
            'created' => $this->getCreated(),
            'deleted' => $this->getDeleted(),
            'description' => $this->getDescription(),
            'owner' => $this->getOwner(),
            'type' => $this->getType(),
            'title' => $this->getTitle(),
            'titleExt' => $this->getTitleExt(),
            'order' => $this->getOrder(),
            'expire' => $this->getExpire(),
            'metadata' => $this->getMetadata(),
            'coverId' => $this->getCoverId(),
            'inquiryIds' => $this->getInquiryIds(),
            'childs' => $this->getChilds(),
            'slug' => $this->getSlug(),
            'miscFields' => $this->getMiscArray(),
            'configuration' => $this->getConfigurationArray(),
            'status' => $this->getStatusArray(),
            'permissions' => $this->getPermissionsArray(),
            'currentUserStatus' => $this->getCurrentUserStatus(),
        ];
    }

    // ── Permissions ───────────────────────────────────────────────────

    public function getIsAllowed(string $permission): bool
    {
        return match ($permission) {
            self::PERMISSION_VIEW => $this->getAllowVisibilityInquiry(),
            self::PERMISSION_EDIT,
            self::PERMISSION_DELETE,
            self::PERMISSION_REORDER_INQUIRIES,
            self::PERMISSION_CHANGE_OWNER,
            self::PERMISSION_ARCHIVE => $this->getPrivilegeFlags()['isPrivileged'],
            self::PERMISSION_ADD_INQUIRIES => $this->getAllowAddInquiries(),
            self::PERMISSION_CLONE => $this->userSession->getIsLoggedIn(),
            default => false,
        };
    }

    private function getAllowAddInquiries(): bool
    {
        $flags = $this->getPrivilegeFlags();
        if ($flags['isPrivileged']) {
            return true;
        }
        if (!$flags['isLoggedIn']) {
            return false;
        }
        if ($this->getProtected()) {
            return false;
        }
        return $this->getAllowVisibilityInquiry()
            && $this->canParticipate(ParticipationLevel::CREATE);
    }

    public function request(string $permission): bool
    {
        if (!$this->getIsAllowed($permission)) {
            throw new ForbiddenException('Permission denied: ' . $permission);
        }
        return true;
    }

    // ── Legacy aliases ────────────────────────────────────────────────

    public function getUserId(): string
    {
        return $this->getOwner();
    }

    public function setUserId(string $userId): void
    {
        $this->setOwner($userId);
    }

    public function getName(): string
    {
        return $this->getTitle();
    }

    public function setName(string $name): void
    {
        $this->setTitle($name);
    }
}
