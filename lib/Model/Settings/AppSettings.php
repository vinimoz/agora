<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Model\Settings;

use JsonSerializable;
use OCA\Agora\AppConstants;
use OCA\Agora\Model\Group\Group;
use OCA\Agora\Service\CategoryService;
use OCA\Agora\Service\HomeConfigService;
use OCA\Agora\Service\InquiryFamilyService;
use OCA\Agora\Service\InquiryGroupTypeService;
use OCA\Agora\Service\InquiryOptionTypeService;
use OCA\Agora\Service\InquiryStatusService;
use OCA\Agora\Service\InquiryTypeService;
use OCA\Agora\Service\LocationService;
use OCA\Agora\Service\OptionFamilyService;
use OCA\Agora\UserSession;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

class AppSettings implements JsonSerializable
{
    private const NO_GROUPCHECK = '';

    // Existing settings constants
    public const SETTING_ALLOW_PUBLIC_SHARES = 'allowPublicShares';
    public const SETTING_ALLOW_PUBLIC_SHARES_GROUPS = 'publicSharesGroups';

    public const SETTING_ALLOW_ALL_ACCESS = 'allowAllAccess';
    public const SETTING_ALLOW_ALL_ACCESS_GROUPS = 'allAccessGroups';

    public const SETTING_ALLOW_INQUIRY_CREATION = 'allowInquiryCreation';
    public const SETTING_ALLOW_INQUIRY_CREATION_GROUPS = 'inquiryCreationGroups';

    public const SETTING_ALLOW_INQUIRY_DOWNLOAD = 'allowInquiryDownload';
    public const SETTING_ALLOW_INQUIRY_DOWNLOAD_GROUPS = 'inquiryDownloadGroups';

    public const SETTING_SHOW_MAIL_ADDRESSES = 'showMailAddresses';
    public const SETTING_SHOW_MAIL_ADDRESSES_GROUPS = 'showMailAddressesGroups';

    public const SETTING_UNRESTRICTED_INQUIRY_OWNER = 'unrestrictedOwner';
    public const SETTING_UNRESTRICTED_INQUIRY_OWNER_GROUPS = 'unrestrictedOwnerGroups';

    public const SETTING_USE_SITE_LEGAL = 'useSiteLegalTerms';
    public const SETTING_LEGAL_TERMS_IN_EMAIL = 'legalTermsInEmail';
    public const SETTING_DISCLAIMER = 'disclaimer';
    public const SETTING_PRIVACY_URL = 'privacyUrl';
    public const SETTING_IMPRINT_URL = 'imprintUrl';

    public const SETTING_SHOW_LOGIN = 'showLogin';
    public const SETTING_USE_ACTIVITY = 'useActivity';
    public const SETTING_LOAD_INQUIRIES_IN_NAVIGATION = 'navigationInquiriesInList';

    public const SETTING_AUTO_ARCHIVE = 'autoArchive';
    public const SETTING_AUTO_ARCHIVE_DEFAULT = false;
    public const SETTING_AUTO_ARCHIVE_OFFSET_DAYS = 'autoArchiveOffset';
    public const SETTING_AUTO_ARCHIVE_OFFSET_DAYS_DEFAULT = 30;

    public const SETTING_AUTO_DELETE = 'autoDelete';
    public const SETTING_AUTO_DELETE_DEFAULT = false;
    public const SETTING_AUTO_DELETE_OFFSET_DAYS = 'autoDeleteOffset';
    public const SETTING_AUTO_DELETE_OFFSET_DAYS_DEFAULT = 30;

    public const SETTING_AUTO_EXPIRE = 'autoExpire';
    public const SETTING_AUTO_EXPIRE_DEFAULT = false;
    public const SETTING_AUTO_EXPIRE_OFFSET_DAYS = 'autoExpireOffset';
    public const SETTING_AUTO_EXPIRE_OFFSET_DAYS_DEFAULT = 180;

    public const SETTING_UPDATE_TYPE = 'updateType';
    public const SETTING_UPDATE_TYPE_LONG_INQUIRYING = 'longInquirying';
    public const SETTING_UPDATE_TYPE_NO_INQUIRYING = 'noInquirying';
    public const SETTING_UPDATE_TYPE_PERIODIC_INQUIRYING = 'periodicInquirying';
    public const SETTING_UPDATE_TYPE_DEFAULT = self::SETTING_UPDATE_TYPE_NO_INQUIRYING;

    // New settings constants
    public const SETTING_USE_COLLABORATION = 'useCollaboration';
    public const SETTING_USE_COLLABORATION_DEFAULT = true;

    //Moderation
    public const SETTING_USE_MODERATION = 'useModeration';
    public const SETTING_USE_MODERATION_DEFAULT = true;

    public const SETTING_OFFICIAL_BYPASS_MODERATION = 'officialBypassModeration';
    public const SETTING_OFFICIAL_BYPASS_MODERATION_DEFAULT = true;

    public const SETTING_DEFAULT_PRIVACY_URL = 'defaultPrivacyUrl';
    public const SETTING_DEFAULT_IMPRINT_URL = 'defaultImprintUrl';
    public const SETTING_FINAL_PRIVACY_URL = 'finalPrivacyUrl';
    public const SETTING_FINAL_IMPRINT_URL = 'finalImprintUrl';

    // Array settings
    public const SETTING_CATEGORY_TAB = 'categoryTab';
    public const SETTING_LOCATION_TAB = 'locationTab';
    public const SETTING_INQUIRY_TYPE = 'inquiryTypeTab';
    public const SETTING_INQUIRY_GROUP_TYPE = 'inquiryGroupTypeTab';
    public const SETTING_INQUIRY_OPTION_TYPE = 'inquiryOptionTypeTab';
    public const SETTING_INQUIRY_FAMILY = 'inquiryFamilyTab';
    public const SETTING_OPTION_FAMILY = 'optionFamilyTab';
    public const SETTING_INQUIRY_STATUS = 'inquiryStatusTab';
    public const SETTING_MODERATOR_RIGHTS = 'moderatorRights';
    public const SETTING_OFFICIAL_RIGHTS = 'officialRights';

    public const SETTING_INQUIRY_TYPE_RIGHTS = 'inquiryTypeRights';

    public const SETTING_HOME       = 'home';
    public const SETTING_ORGANIZATION_TYPE = 'organizationType';

    public function __construct(
        private IAppConfig $appConfig,
        private UserSession $userSession,
        private SystemSettings $systemSettings,
        protected LoggerInterface $logger,
        private ?CategoryService $categoryService,
        private ?LocationService $locationService,
        private ?InquiryStatusService $inquiryStatusService,
        private ?InquiryTypeService $inquiryTypeService,
        private ?InquiryGroupTypeService $inquiryGroupTypeService,
        private ?InquiryOptionTypeService $inquiryOptionTypeService,
        private ?InquiryFamilyService $inquiryFamilyService,
        private ?OptionFamilyService $optionFamilyService,
        private ?HomeConfigService $homeConfigService,
    ) {
    }

    /**
     * The organization type selected for this instance.
     *
     * Matches the `OrganizationType` union in experience.types.ts:
     * 'municipality' | 'university' | 'association' | 'cooperative' | 'company'.
     *
     * Defaults to 'municipality', which also matches the frontend's
     * HOME_DEFAULTS fallback, so a fresh install works before any admin
     * ever opens the settings page.
     */
    public function getOrganizationType(): string
    {
        return $this->getStringSetting(
            self::SETTING_ORGANIZATION_TYPE,
            'municipality'
        );
    }

    /**
     * Get all permissions as array
     */
    public function getPermissionsArray(): array
    {
        return [
            'allAccess' => $this->getAllAccessAllowed(),
            'addShares' => $this->systemSettings->getShareCreateAllowed(),
            'addSharesExternal' => $this->systemSettings->getShareCreateAllowed(),
            'changeForeignSupports' => $this->getIsUnrestrictedInquiryOwner(),
            'deanonymizeInquiry' => $this->getIsUnrestrictedInquiryOwner(),
            'inquiryCreation' => $this->getInquiryCreationAllowed(),
            'inquiryDownload' => $this->getInquiryDownloadAllowed(),
            'publicShares' => $this->getPublicSharesAllowed(),
            'seeMailAddresses' => $this->getAllowSeeMailAddresses(),
            'unrestrictedOwner' => $this->getIsUnrestrictedInquiryOwner(),
            'useModeration' => $this->getUseModeration(),
            'officialBypassModeration' => $this->getOfficialBypassModeration(),
        ];
    }

    /**
     * Resolve the effective home configuration for the current instance.
     *
     * Reads the org-type template from `agora_home_configs`, deep-merges
     * the instance override on top, and returns the result. Matches
     * exactly what the frontend's useHomeConfig.ts expects under
     * `session.appSettings.home`.
     *
     * Returns null when:
     *   - the HomeConfigService isn't available (unit-test edge case), or
     *   - the migration that seeds templates hasn't run yet, or
     *   - the DB query fails for any reason
     *
     * In those cases the frontend falls back to its bundled
     * HOME_TEMPLATES, so a null here is a safe no-op.
     */
    public function getHomeConfig(): ?array
    {
        if ($this->homeConfigService === null) {
            return null;
        }

        try {
            $resolved = $this->homeConfigService->resolveForOrganization(
                $this->getOrganizationType()
            );
            return $resolved === [] ? null : $resolved;

        } catch (\Throwable $e) {
            $this->logger->warning(
                'Failed to resolve home config',
                [
                    'organization_type' => $this->getOrganizationType(),
                    'exception' => $e->getMessage(),
                ]
            );
            return null;
        }
    }

    // Public App settings ( need to be fixed adpated ?)
    public function getAppSettings(): array
    {
        $appSettingsArray = [
            'finalPrivacyUrl' => '',
            'finalImprintUrl' => '',
            'useLogin' => true,
            'useSiteLegalTerms' => true,
            'useActivity' => false,
            'useCollaboration' => true,
            'useModeration' => true,
            'officialBypassModeration' => true,
            'navigationInquiriesInList' => false,
            'updateType' => $this->getUpdateType(),
            'categoryTab' =>  $this->categoryService?->findAll() ?? [],
            'locationTab' =>  $this->locationService?->findAll() ?? [],
            'inquiryTypeTab' =>  $this->inquiryTypeService?->findAll() ?? [],
            'inquiryGroupTypeTab' =>  $this->inquiryGroupTypeService?->findAll() ?? [],
            'inquiryOptionTypeTab' =>  $this->inquiryOptionTypeService?->findAll() ?? [],
            'inquiryFamilyTab' =>  $this->inquiryFamilyService?->findAll() ?? [],
            'optionFamilyTab' =>  $this->optionFamilyService?->findAll() ?? [],
            'inquiryStatusTab' =>  $this->inquiryStatusService?->findAll() ?? [],
            'inquiryTypeRights' => $this->getInquiryTypeRights(),
            'organizationType' => $this->getOrganizationType(),
            'home' => $this->getHomeConfig(),
        ];

        if ($this->userSession->getIsLoggedIn()) {
            return array_merge($appSettingsArray, $this->getInternalAppSettings());
        }

        return array_merge($appSettingsArray, $this->getPublicAppSettings());
    }

    /**
     * Return the inquiry-type tab configuration, i.e. the rows from
     * `agora_inquiry_types` (the `inquiryTypeTab` frontend calls it by).
     *
     * Mirrors `getAppSettings()['inquiryTypeTab']` but is callable directly
     * from server-side permission code without going through the serialized
     * app-settings array.
     *
     * Returns an associative array keyed by `inquiry_type` for O(1) lookup.
     * Empty array when the service is unavailable or the table is empty.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getInquiryTypeTab(): array
    {
        $rows = $this->inquiryTypeService?->findAll() ?? [];

        // The service returns entity objects (InquiryType) that implement
        // JsonSerializable; normalise to plain arrays keyed by inquiry_type
        // so both PHP-side callers and the frontend see the same shape.
        $indexed = [];
        foreach ($rows as $row) {
            $data = is_array($row) ? $row : (array) $row->jsonSerialize();

            $typeKey = $data['inquiry_type']
                ?? ($data['inquiryType'] ?? null);

            if ($typeKey === null || $typeKey === '') {
                continue;
            }
            $indexed[(string) $typeKey] = $data;
        }

        return $indexed;

    }

    /**
     * Does the inquiry-option-type template permit comments?
     *
     * Option comments are NOT gated by the inquiry's participation COMMENT bit
     * (participation is inquiry-scope). Options inherit only the template gate.
     */
    public function optionTypeAllowsComment(string $optionType): bool
    {
        if ($optionType === '') {
            return false;
        }

        $rows = $this->inquiryOptionTypeService?->findAll() ?? [];
        foreach ($rows as $row) {
            $data = is_array($row) ? $row : (array) $row->jsonSerialize();
            $typeKey = $data['option_type'] ?? ($data['optionType'] ?? null);
            if ((string) $typeKey !== $optionType) {
                continue;
            }
            if (!array_key_exists('allow_comment', $data)) {
                return false;
            }
            $allow = $data['allow_comment'];
            return $allow !== null && (int) $allow !== 0;
        }
        return false;
    }

    /**
     * Does the inquiry-type template permit comments?
     *
     * Resolution order — mirrors the frontend `templateAllowsComment()`:
     *   1. `inquiryTypeRights[type].commentInquiry` — explicit boolean.
     *      `false` / `null` → disabled.
     *   2. `inquiryTypeTab[type].allow_comment` — numeric toggle.
     *      `null` / `0` → disabled, anything else → enabled.
     *   3. No template info at all → disabled (safe default).
     *
     * NOTE: this is the *template* gate only. The per-inquiry `allowComment`
     * column (0/1/null) and the participation COMMENT bit are layered on top
     * by `Inquiry::getAllowCommenting()`.
     */
    public function inquiryTypeAllowsComment(string $inquiryType): bool
    {
        if ($inquiryType === '') {
            return false;
        }

        // 1. inquiryTypeRights — the authoritative per-type rights map.
        $rights = $this->getInquiryTypeRights();
        if (isset($rights[$inquiryType]) && is_array($rights[$inquiryType])) {
            $entry = $rights[$inquiryType];
            if (array_key_exists('commentInquiry', $entry)) {
                $v = $entry['commentInquiry'];
                // false / null → disabled; true → enabled
                return $v !== false && $v !== null;
            }
        }

        // 2. inquiryTypeTab — the DB row, `allow_comment` column.
        $tab = $this->getInquiryTypeTab()[$inquiryType] ?? null;
        if (is_array($tab) && array_key_exists('allow_comment', $tab)) {
            $allow = $tab['allow_comment'];
            // Matches frontend: allow_comment !== null && allow_comment !== 0
            return $allow !== null && (int) $allow !== 0;
        }

        // 3. No template data → deny.
        return false;
    }

    public function setOrganizationType(string $type): void
    {
        $allowed = ['municipality', 'university', 'association', 'cooperative', 'company'];
        if (!in_array($type, $allowed, true)) {
            throw new \InvalidArgumentException("Invalid organization type: {$type}");
        }
        $this->setStringSetting(self::SETTING_ORGANIZATION_TYPE, $type);
    }

    public function getModeratorRights(): array
    {
        return $this->getArraySetting(
            self::SETTING_MODERATOR_RIGHTS,
            [
                'modifyInquiry' => true,
                'deleteInquiry' => true,
                'transferInquiry' => true,
                'archiveInquiry' => true,
            ]
        );
    }

    public function getOfficialRights(): array
    {
        return $this->getArraySetting(
            self::SETTING_OFFICIAL_RIGHTS,
            [
                'modifyInquiry' => true,
                'deleteInquiry' => false,
                'archiveInquiry' => true,
                'transferInquiry' => false,
                'changeInquiryStatus' => false
            ]
        );
    }
    /**
     * Get inquiry type rights
     */
    public function getInquiryTypeRights(): array
    {
        return $this->getArraySetting(
            self::SETTING_INQUIRY_TYPE_RIGHTS,
            [
                'proposal' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => true,
                    'useResourceInquiry' => true,
                    'editorType' => 'wysiwyg',
                ],
                'debate' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => true,
                    'useResourceInquiry' => true,
                    'editorType' => 'textarea',
                ],
                'petition' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => true,
                    'useResourceInquiry' => true,
                    'editorType' => 'wysiwyg',
                ],
                'project' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => true,
                    'useResourceInquiry' => true,
                    'editorType' => 'wysiwyg',
                ],
                'grievance' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => true,
                    'useResourceInquiry' => true,
                    'editorType' => 'wysiwyg',
                ],
                'suggestion' => [
                    'supportInquiry' => true,
                    'supportFeature' => 'binary',
                    'commentInquiry' => false,
                    'useResourceInquiry' => false,
                    'editorType' => 'textarea',
                ],
                'official' => [
                    'supportInquiry' => false,
                    'supportFeature' => 'binary',
                    'commentInquiry' => false,
                    'useResourceInquiry' => false,
                    'editorType' => 'textarea',
                ],
            ]
        );
    }

    /**
     * Set inquiry type rights
     */
    public function setInquiryTypeRights(array $rights): void
    {
        $this->setArraySetting(self::SETTING_INQUIRY_TYPE_RIGHTS, $rights);
    }

    public function setModeratorRights(array $rights): void
    {
        $this->setArraySetting(self::SETTING_MODERATOR_RIGHTS, $rights);
    }

    public function setOfficialRights(array $rights): void
    {
        $this->setArraySetting(self::SETTING_OFFICIAL_RIGHTS, $rights);
    }

    /**
     * Get public app settings
     */
    private function getPublicAppSettings(): array
    {
        return [
            'finalPrivacyUrl' => $this->getFinalPrivacyUrl(),
            'finalImprintUrl' => $this->getFinalImprintUrl(),
            'useLogin' => $this->getShowLogin(),
        ];
    }

    /**
     * Get internal app settings
     */
    public function getInternalAppSettings(): array
    {

        return [
            'useActivity' => $this->getUseActivity(),
            'useCollaboration' => $this->getUseCollaboration(),
            'useModeration' => $this->getUseModeration(),
            'officialBypassModeration' => $this->getOfficialBypassModeration(),
            'navigationInquiriesInList' => $this->getLoadInquiriesInNavigation(),
            // Array settings for internal use only
            'categoryTab' =>  $this->categoryService?->findAll() ?? [],
            'locationTab' =>  $this->locationService?->findAll() ?? [],
            'inquiryTypeTab' =>  $this->inquiryTypeService?->findAll() ?? [],
            'inquiryGroupTypeTab' =>  $this->inquiryGroupTypeService?->findAll() ?? [],
            'inquiryOptionTypeTab' =>  $this->inquiryOptionTypeService?->findAll() ?? [],
            'inquiryFamilyTab' =>  $this->inquiryFamilyService?->findAll() ?? [],
            'optionFamilyTab' =>  $this->optionFamilyService?->findAll() ?? [],
            'inquiryStatusTab' =>  $this->inquiryStatusService?->findAll() ?? [],
            'inquiryTypeRights' => $this->getInquiryTypeRights(),
            'moderatorRights' => $this->getModeratorRights(),
            'officialRights' => $this->getOfficialRights(),
        ];
    }
    private function checkSettingType(string $key, int $expectedType, string $app = AppConstants::APP_ID): bool
    {
        try {
            $actualType = $this->appConfig->getValueType($app, $key);
            if ($actualType === $expectedType || $actualType === IAppConfig::VALUE_MIXED) {
                return true;
            }
        } catch (\Exception $e) {
            $this->logger->debug(
                'Could not get setting type',
                [
                    'app' => $app,
                    'key' => $key,
                    'expectedType' => $expectedType,
                    'actualType' => null,
                    'exception' => $e->getMessage()
                ]
            );
        }
        return false;
    }

    // Getters
    // generic Setters

    /**
     * Get the value of a boolean setting
     */
    public function getBooleanSetting(string $key, string $groupKey = self::NO_GROUPCHECK, bool $default = true, string $app = AppConstants::APP_ID): bool
    {
        // key missing or invalid, return default
        if (!$this->checkSettingType($key, IAppConfig::VALUE_BOOL, $app)) {
            return $default;
        }

        // no group check or user is not logged in, just return the boolean setting value
        if ($groupKey === self::NO_GROUPCHECK || !$this->userSession->getIsLoggedIn()) {
            return $this->appConfig->getValueBool($app, $key, $default);
        }

        // user is logged in and group check is required
        return $this->appConfig->getValueBool($app, $key, $default) || $this->isMember($this->getGroupSetting($groupKey));
    }

    /**
     * Set a boolean setting
     */
    public function setBooleanSetting(string $key, bool $value): void
    {
        $this->appConfig->setValueBool(AppConstants::APP_ID, $key, $value);
    }

    /**
     * Get the value of an group (array) setting
     */
    public function getGroupSetting(string $key, array $default = [], string $app = AppConstants::APP_ID): array
    {
        if (!$this->checkSettingType($key, IAppConfig::VALUE_ARRAY, $app)) {
            return $default;
        }
        return $this->appConfig->getValueArray($app, $key, $default);
    }

    /**
     * Set an array setting
     */
    public function setGroupSetting(string $key, array $value): void
    {
        $this->appConfig->setValueArray(AppConstants::APP_ID, $key, $value);
    }

    /**
     * Get the value of an integer setting
     */
    private function getIntegerSetting(string $key, int $default = 0, string $app = AppConstants::APP_ID): int
    {
        if (!$this->checkSettingType($key, IAppConfig::VALUE_INT, $app)) {
            return $default;
        }
        return $this->appConfig->getValueInt($app, $key, $default);
    }

    /**
     * Set a integer setting
     */
    public function setIntegerSetting(string $key, int $value): void
    {
        $this->appConfig->setValueInt(AppConstants::APP_ID, $key, $value);
    }

    /**
     * Get the value of a string setting
     */
    private function getStringSetting(string $key, string $default = '', string $app = AppConstants::APP_ID): string
    {
        if (!$this->checkSettingType($key, IAppConfig::VALUE_STRING, $app)) {
            return $default;
        }
        return $this->appConfig->getValueString($app, $key, $default);
    }

    /**
     * Set a string setting
     */
    public function setStringSetting(string $key, string $value): void
    {
        $this->appConfig->setValueString(AppConstants::APP_ID, $key, $value);
    }

    /**
     * Get array setting
     */
    public function getArraySetting(string $key, array $default = [], string $app = AppConstants::APP_ID): array
    {
        if (!$this->checkSettingType($key, IAppConfig::VALUE_ARRAY, $app)) {
            return $default;
        }

        $value = $this->appConfig->getValueArray($app, $key, []);
        if (empty($value)) {
            return $default;
        }

        return $value;
    }

    /**
     * Set array setting
     */
    public function setArraySetting(string $key, array $value): void
    {
        $this->appConfig->setValueArray(AppConstants::APP_ID, $key, $value);
    }

    // Checks
    /**
     * Inquiry creation permission is controlled by app settings
     */
    public function getInquiryCreationAllowed(): bool
    {
        return $this->getBooleanSetting(self::SETTING_ALLOW_INQUIRY_CREATION, self::SETTING_ALLOW_INQUIRY_CREATION_GROUPS);
    }

    /**
     * Inquiry creation permission is controlled by app settings
     */
    public function getIsUnrestrictedInquiryOwner(): bool
    {
        return $this->getBooleanSetting(self::SETTING_UNRESTRICTED_INQUIRY_OWNER, self::SETTING_UNRESTRICTED_INQUIRY_OWNER_GROUPS);
    }

    /**
     * Permission to see emailaddresses is controlled by app settings
     */
    public function getAllowSeeMailAddresses(): bool
    {
        return $this->getBooleanSetting(self::SETTING_SHOW_MAIL_ADDRESSES, self::SETTING_SHOW_MAIL_ADDRESSES_GROUPS);
    }

    /**
     * Permission to download emailaddresses is controlled by app settings
     */
    public function getInquiryDownloadAllowed(): bool
    {
        return $this->getBooleanSetting(self::SETTING_ALLOW_INQUIRY_DOWNLOAD, self::SETTING_ALLOW_INQUIRY_DOWNLOAD_GROUPS);
    }

    /**
     * Permission to share inquiries with all internal users is controlled by app settings (open inquiry)
     */
    public function getAllAccessAllowed(): bool
    {
        return $this->getBooleanSetting(self::SETTING_ALLOW_ALL_ACCESS, self::SETTING_ALLOW_ALL_ACCESS_GROUPS);
    }

    /**
     * Permission to create public shares is controlled by app settings
     */
    public function getPublicSharesAllowed(): bool
    {
        return $this->getBooleanSetting(self::SETTING_ALLOW_PUBLIC_SHARES, self::SETTING_ALLOW_PUBLIC_SHARES_GROUPS);
    }

    /**
     * Get moderation feature
     */
    public function getUseModeration(): bool
    {
        return $this->getBooleanSetting(self::SETTING_USE_MODERATION, default: self::SETTING_USE_MODERATION_DEFAULT);
    }

    /**
     * Official bypass moderaton
     */
    public function getOfficialBypassModeration(): bool
    {
        return $this->getBooleanSetting(self::SETTING_OFFICIAL_BYPASS_MODERATION, default: self::SETTING_OFFICIAL_BYPASS_MODERATION_DEFAULT);
    }

    /**
     * Get whether to use collaboration features
     */
    public function getUseCollaboration(): bool
    {
        return $this->getBooleanSetting(self::SETTING_USE_COLLABORATION, default: self::SETTING_USE_COLLABORATION_DEFAULT);
    }

    /**
     * Get privacy url
     * Returns the final privacy url to use
     * Use URL from the app settings if set, otherwise use the default from the theming app
     */
    public function getFinalPrivacyUrl(): string
    {
        $privacyUrl = $this->getStringSetting(self::SETTING_PRIVACY_URL);
        if ($privacyUrl && !$this->getBooleanSetting(self::SETTING_USE_SITE_LEGAL)) {
            return $privacyUrl;
        }

        return $this->getStringSetting(key: 'privacyUrl', app: 'theming');
    }

    /**
     * Get imprint url
     * Returns the imprint url from the app settings if set,
     * otherwise the default from theming
     */
    public function getFinalImprintUrl(): string
    {
        $imprintUrl = $this->getStringSetting(self::SETTING_IMPRINT_URL);
        if ($imprintUrl && !$this->getBooleanSetting(self::SETTING_USE_SITE_LEGAL)) {
            return $imprintUrl;
        }

        return $this->getStringSetting(key: 'imprintUrl', app: 'theming');
    }

    /**
     * Get default privacy URL from theming
     */
    public function getDefaultPrivacyUrl(): string
    {
        return $this->getStringSetting(key: 'privacyUrl', app: 'theming');
    }

    /**
     * Get default imprint URL from theming
     */
    public function getDefaultImprintUrl(): string
    {
        return $this->getStringSetting(key: 'imprintUrl', app: 'theming');
    }

    /**
     * Get wether link to the imprint and privacy terms should be used in email footers
     */
    public function getUseLegalTermsInEmail(): bool
    {
        return $this->getBooleanSetting(self::SETTING_LEGAL_TERMS_IN_EMAIL);
    }

    /**
     * Get the disclaimer text
     */
    public function getDisclaimer(): string
    {
        return $this->appConfig->getValueString(AppConstants::APP_ID, self::SETTING_DISCLAIMER);
    }

    /**
     * Get the auto archive offset in days
     */
    public function getAutoExpireOffsetDays(): int
    {
        return $this->getIntegerSetting(self::SETTING_AUTO_EXPIRE_OFFSET_DAYS, self::SETTING_AUTO_EXPIRE_OFFSET_DAYS_DEFAULT);
    }

    /**
     * Get the auto archive offset in days
     */
    public function getAutoArchiveOffsetDays(): int
    {
        return $this->getIntegerSetting(self::SETTING_AUTO_ARCHIVE_OFFSET_DAYS, self::SETTING_AUTO_ARCHIVE_OFFSET_DAYS_DEFAULT);
    }

    /**
     * Get the auto delete offset in days
     */
    public function getAutoDeleteOffsetDays(): int
    {
        return $this->getIntegerSetting(self::SETTING_AUTO_DELETE_OFFSET_DAYS, self::SETTING_AUTO_DELETE_OFFSET_DAYS_DEFAULT);
    }

    /**
     * Get the auto archive setting enabled or disabled
     */
    public function getAutoArchiveEnabled(): bool
    {
        return $this->getBooleanSetting(self::SETTING_AUTO_ARCHIVE, default: self::SETTING_AUTO_ARCHIVE_DEFAULT);
    }

    /**
     * Get the auto delete setting enabled or disabled
     */
    public function getAutoDeleteEnabled(): bool
    {
        return $this->getBooleanSetting(self::SETTING_AUTO_DELETE, default: self::SETTING_AUTO_DELETE_DEFAULT);
    }

    /**
     * Get the auto expire setting enabled or disabled
     */
    public function getAutoExpireEnabled(): bool
    {
        return $this->getBooleanSetting(self::SETTING_AUTO_EXPIRE, default: self::SETTING_AUTO_EXPIRE_DEFAULT);
    }

    /**
    /**
     * Get the update type for frontend inquirying of new data
     * returning one of the following:
     * - longInquirying
     * - noInquirying
     * - periodicInquirying
     */
    public function getUpdateType(): string
    {
        return $this->appConfig->getValueString(AppConstants::APP_ID, self::SETTING_UPDATE_TYPE, self::SETTING_UPDATE_TYPE_DEFAULT);
    }

    /**
     * Get wether to show login button in the public register dialog
     */
    public function getShowLogin(): bool
    {
        return $this->getBooleanSetting(self::SETTING_SHOW_LOGIN);
    }

    /**
     * Get wether to use Activity app or not
     */
    public function getUseActivity(): bool
    {
        return $this->getBooleanSetting(self::SETTING_USE_ACTIVITY);
    }

    /**
     * Get wether to show inquiries in the navigation
     */
    public function getLoadInquiriesInNavigation(): bool
    {
        return $this->getBooleanSetting(self::SETTING_LOAD_INQUIRIES_IN_NAVIGATION);
    }

    /**
     * Get the group objects for the given settingsGroup
     *
     * @param        string $settingsGroup
     * @return       Group[]
     * @psalm-return array<Group>
     */
    private function getGroupObjects(string $settingsGroup): array
    {
        $groups = [];
        $groupIds = $this->getGroupSetting($settingsGroup);

        foreach ($groupIds as $group) {
            $groups[] = new Group($group);
        }

        return $groups;
    }

    /**
     * @return array
     *
     * @psalm-suppress PossiblyUnusedMethod
     */
    public function jsonSerialize(): array
    {
        return [
            // Existing settings
            self::SETTING_ALLOW_PUBLIC_SHARES => $this->getBooleanSetting(self::SETTING_ALLOW_PUBLIC_SHARES),
            self::SETTING_ALLOW_PUBLIC_SHARES_GROUPS => $this->getGroupObjects(self::SETTING_ALLOW_PUBLIC_SHARES_GROUPS),

            self::SETTING_ALLOW_ALL_ACCESS => $this->getBooleanSetting(self::SETTING_ALLOW_ALL_ACCESS),
            self::SETTING_ALLOW_ALL_ACCESS_GROUPS => $this->getGroupObjects(self::SETTING_ALLOW_ALL_ACCESS_GROUPS),

            self::SETTING_ALLOW_INQUIRY_CREATION => $this->getBooleanSetting(self::SETTING_ALLOW_INQUIRY_CREATION),
            self::SETTING_ALLOW_INQUIRY_CREATION_GROUPS => $this->getGroupObjects(self::SETTING_ALLOW_INQUIRY_CREATION_GROUPS),

            self::SETTING_ALLOW_INQUIRY_DOWNLOAD => $this->getBooleanSetting(self::SETTING_ALLOW_INQUIRY_DOWNLOAD),
            self::SETTING_ALLOW_INQUIRY_DOWNLOAD_GROUPS => $this->getGroupObjects(self::SETTING_ALLOW_INQUIRY_DOWNLOAD_GROUPS),

            self::SETTING_UNRESTRICTED_INQUIRY_OWNER => $this->getBooleanSetting(self::SETTING_UNRESTRICTED_INQUIRY_OWNER),
            self::SETTING_UNRESTRICTED_INQUIRY_OWNER_GROUPS => $this->getGroupObjects(self::SETTING_UNRESTRICTED_INQUIRY_OWNER_GROUPS),

            self::SETTING_SHOW_MAIL_ADDRESSES => $this->getBooleanSetting(self::SETTING_SHOW_MAIL_ADDRESSES),
            self::SETTING_SHOW_MAIL_ADDRESSES_GROUPS => $this->getGroupObjects(self::SETTING_SHOW_MAIL_ADDRESSES_GROUPS),

            self::SETTING_AUTO_ARCHIVE => $this->getBooleanSetting(self::SETTING_AUTO_ARCHIVE, default: self::SETTING_AUTO_ARCHIVE_DEFAULT),
            self::SETTING_AUTO_ARCHIVE_OFFSET_DAYS => $this->getAutoArchiveOffsetDays(),

            self::SETTING_AUTO_EXPIRE => $this->getBooleanSetting(self::SETTING_AUTO_EXPIRE, default: self::SETTING_AUTO_EXPIRE_DEFAULT),
            self::SETTING_AUTO_EXPIRE_OFFSET_DAYS => $this->getAutoExpireOffsetDays(),

            self::SETTING_AUTO_DELETE => $this->getBooleanSetting(self::SETTING_AUTO_DELETE, default: self::SETTING_AUTO_DELETE_DEFAULT),
            self::SETTING_AUTO_DELETE_OFFSET_DAYS => $this->getAutoDeleteOffsetDays(),

            self::SETTING_USE_SITE_LEGAL => $this->getBooleanSetting(self::SETTING_USE_SITE_LEGAL),
            self::SETTING_LEGAL_TERMS_IN_EMAIL => $this->getBooleanSetting(self::SETTING_LEGAL_TERMS_IN_EMAIL),
            self::SETTING_DISCLAIMER => $this->appConfig->getValueString(AppConstants::APP_ID, self::SETTING_DISCLAIMER),
            self::SETTING_IMPRINT_URL => $this->appConfig->getValueString(AppConstants::APP_ID, self::SETTING_IMPRINT_URL),
            self::SETTING_PRIVACY_URL => $this->appConfig->getValueString(AppConstants::APP_ID, self::SETTING_PRIVACY_URL),
            self::SETTING_UPDATE_TYPE => $this->getUpdateType(),

            self::SETTING_USE_ACTIVITY => $this->getBooleanSetting(self::SETTING_USE_ACTIVITY),
            self::SETTING_LOAD_INQUIRIES_IN_NAVIGATION => $this->getBooleanSetting(self::SETTING_LOAD_INQUIRIES_IN_NAVIGATION),
            self::SETTING_SHOW_LOGIN => $this->getBooleanSetting(self::SETTING_SHOW_LOGIN),

            // New settings
            self::SETTING_USE_COLLABORATION => $this->getBooleanSetting(self::SETTING_USE_COLLABORATION, default: self::SETTING_USE_COLLABORATION_DEFAULT),

            'finalPrivacyUrl' => $this->getFinalPrivacyUrl(),
            'finalImprintUrl' => $this->getFinalImprintUrl(),
            'defaultPrivacyUrl' => $this->getDefaultPrivacyUrl(),
            'defaultImprintUrl' => $this->getDefaultImprintUrl(),

            // Array settings (only for internal users)
            self::SETTING_CATEGORY_TAB => $this->categoryService?->findAll() ?? [],
            self::SETTING_LOCATION_TAB => $this->locationService?->findAll() ?? [],
            self::SETTING_INQUIRY_STATUS => $this->inquiryStatusService?->findAll() ?? [],
            self::SETTING_INQUIRY_TYPE => $this->inquiryTypeService?->findAll() ?? [],
            self::SETTING_INQUIRY_GROUP_TYPE => $this->inquiryGroupTypeService?->findAll() ?? [],
            self::SETTING_INQUIRY_OPTION_TYPE => $this->inquiryOptionTypeService?->findAll() ?? [],
            self::SETTING_INQUIRY_FAMILY => $this->inquiryFamilyService?->findAll() ?? [],
            self::SETTING_OPTION_FAMILY => $this->optionFamilyService?->findAll() ?? [],
            self::SETTING_INQUIRY_TYPE_RIGHTS => $this->getInquiryTypeRights(),
            self::SETTING_MODERATOR_RIGHTS => $this->getModeratorRights(),
            self::SETTING_OFFICIAL_RIGHTS => $this->getOfficialRights(),
            self::SETTING_ORGANIZATION_TYPE => $this->getOrganizationType(),
            self::SETTING_HOME => $this->getHomeConfig(),
        ];
    }

    private function isMember(array $groups): bool
    {
        $user = $this->userSession?->getCurrentUser();
        if ($user === null) {
            return false;
        }
        foreach ($groups as $GID) {
            if ($user->getIsInGroup($GID)) {
                return true;
            }
        }
        return false;
    }
}
