<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Service\InquiryGroupMiscService;
use OCA\Agora\Service\InquiryGroupService;
use OCA\Agora\Service\InquiryService;
use OCA\Agora\Service\ParticipationService;
use OCA\Agora\Service\SupportEngineService;
use OCA\Agora\Service\SupportResultService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * @psalm-api
 */
class InquiryGroupController extends BaseController
{
    public function __construct(
        string $appName,
        IRequest $request,
        private InquiryService $inquiryService,
        private InquiryGroupService $inquiryGroupService,
        private InquiryGroupMiscService $inquiryGroupMiscService,
        private SupportResultService $supportResultService,
        private SupportEngineService $supportEngineService,
        private ParticipationService $participationService,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Get list of inquirygroups
     *
     * psalm-return JSONResponse<array{inquiryGroups: array<int, InquiryGroup>}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/inquirygroups')]
    public function list(): JSONResponse
    {
        return $this->response(
            function () {
                return [
                    'inquiryGroups' => $this->inquiryGroupService->listInquiryGroups(true, true),
                ];
            }
        );
    }

    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/{inquiryId}/updatemiscfield')]
    public function updateMiscField(int $inquiryId): JSONResponse
    {
        $data = $this->request->getParams();

        if (!isset($data['key']) || empty(trim($data['key']))) {
            $this->logger->error('Missing or empty key in misc field update', ['data' => $data]);
            return new JSONResponse([
                'error' => 'Key cannot be null or empty for misc field update'
            ], Http::STATUS_BAD_REQUEST);
        }

        try {
            $result = $this->inquiryGroupMiscService->setValue($inquiryId, $data['key'], $data['value'] ?? null);

            return new JSONResponse([
                'success' => true,
                'misc' => $result
            ]);
        } catch (\Exception $e) {
            $this->logger->error('Error updating misc field: ' . $e->getMessage(), [
                'inquiryId' => $inquiryId,
                'key' => $data['key'],
                'value' => $data['value'] ?? null
            ]);

            return new JSONResponse([
                'error' => $e->getMessage()
            ], Http::STATUS_BAD_REQUEST);
        }
    }

    /**
     * Get a single inquirygroup by ID
     *
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/inquirygroup/{inquiryGroupId}')]
    public function get(int $inquiryGroupId): JSONResponse
    {
        $inquiryGroup = $this->inquiryGroupService->get($inquiryGroupId, true, true);
        $supportEngine = $this->supportEngineService->getEnginesByInquiryGroup($inquiryGroupId);
        $supportResult = $this->supportResultService->getResultsByInquiryGroup($inquiryGroupId);
        $participation = $this->participationService->getPoliciesWithRelations('inquiry_group', $inquiryGroupId);

        return $this->response(
            fn () => [
                    'inquiryGroup' => $inquiryGroup,
                    'supportEngine' => $supportResult,
                    'supportResult' => $supportEngine,
                    'participation' => $participation,
                ]
        );
    }

    /**
     * Create a new inquirygroup
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/inquirygroup/new')]
    public function addGroup(): JSONResponse
    {
        try {
            $rawData = $this->request->getParams();
            $data = $rawData;

            if (empty($data['title'])) {
                throw new \InvalidArgumentException('Title is required');
            }

            return $this->response(
                fn () => [
                    'inquiryGroup' => $this->inquiryGroupService->createGroup(
                        $data['title'],
                        $data['type'] ?? 'default',
                        $data['parentId'] ?? null,
                        $data['protected'] ?? false,
                        $data['groupStatus'] ?? 'draft',
                        $data['titleExt'] ?? '',
                        $data['description'] ?? ''
                    ),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(
                ['error' => 'VALIDATION_ERROR', 'message' => $e->getMessage()],
                Http::STATUS_BAD_REQUEST
            );
        } catch (\Exception $e) {
            $this->logger->critical(
                'Server error',
                [
                    'exception' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]
            );
            return new JSONResponse(
                ['error' => 'SERVER_ERROR', 'message' => 'An unexpected error occurred'],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Update an inquirygroup
     *
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/update/{inquiryGroupId}')]
    public function updateGroup(int $inquiryGroupId): JSONResponse
    {
        try {
            // Read the raw JSON body first — this is the most reliable source.
            $rawBody = file_get_contents('php://input');
            $body = [];
            if (is_string($rawBody) && $rawBody !== '') {
                $decodedBody = json_decode($rawBody, true);
                if (is_array($decodedBody)) {
                    $body = $decodedBody;
                }
            }

            // Fall back to / merge with getParams() for form-encoded requests.
            $params = $this->request->getParams();
            // Unwrap Nextcloud's {app, data} envelope if present.
            if (isset($params['data']) && is_string($params['data'])) {
                $inner = json_decode($params['data'], true);
                if (is_array($inner)) {
                    $params = array_merge($params, $inner);
                }
                unset($params['data']);
            }
            // Unwrap a nested string "configuration" param if present.
            if (isset($params['configuration']) && is_string($params['configuration'])) {
                $innerConfig = json_decode($params['configuration'], true);
                if (is_array($innerConfig)) {
                    $params['configuration'] = $innerConfig;
                }
            }

            // Prefer the raw body's values; fall back to params.
            $data = array_merge($params, $body);

            // Normalize configuration one more time.
            $config = $data['configuration'] ?? [];
            if (is_string($config)) {
                $config = json_decode($config, true) ?? [];
            }
            if (!is_array($config)) {
                $config = [];
            }

            $this->logger->error('UPDATE GROUP', [
                'rawBody' => $rawBody,
                'params' => $params,
                'body' => $body,
                'data' => $data,
                'config' => $config,
            ]);

            $visibilityGroups = isset($config['visibilityGroups']) && is_array($config['visibilityGroups'])
                ? $config['visibilityGroups']
                : null;
            $visibilityUsers = isset($config['visibilityUsers']) && is_array($config['visibilityUsers'])
                ? $config['visibilityUsers']
                : null;

            $protected = array_key_exists('protected', $config)
                ? filter_var($config['protected'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                : null;

            return $this->response(
                fn () => [
                    'inquiryGroup' => $this->inquiryGroupService->updateGroup(
                        inquiryGroupId: $inquiryGroupId,
                        title: $data['title'] ?? null,
                        titleExt: $data['titleExt'] ?? null,
                        description: $data['description'] ?? null,
                        type: $data['type'] ?? null,
                        parentId: $data['parentId'] ?? null,
                        protected: $protected,
                        groupStatus: $data['groupStatus'] ?? null,
                        expire: $data['expire'] ?? null,
                        miscFields: $data['miscFields'] ?? null,
                        visibility: $config['visibility'] ?? null,
                        visibilityGroups: $visibilityGroups,
                        visibilityUsers: $visibilityUsers,
                    ),
                ],
            );
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(
                ['error' => 'VALIDATION_ERROR', 'message' => $e->getMessage()],
                Http::STATUS_BAD_REQUEST
            );
        } catch (\Exception $e) {
            $this->logger->critical(
                'Server error updating inquiry group',
                [
                    'exception' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]
            );
            return new JSONResponse(
                ['error' => 'SERVER_ERROR', 'message' => 'An unexpected error occurred'],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Delete an inquirygroup
     *
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{success: bool}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/inquirygroup/delete/{inquiryGroupId}')]
    public function deleteGroup(int $inquiryGroupId): JSONResponse
    {
        return $this->response(
            fn () => [
                'success' => $this->inquiryGroupService->deleteGroup($inquiryGroupId),
            ]
        );
    }

    /**
     * Create a new inquirygroup with its title and add a inquiry to it
     *
     * @param int    $inquiryId        Inquiry id to add to the new inquirygroup
     * @param string $inquiryGroupName Name of the new inquirygroup
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup, inquiry: Inquiry}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/inquirygroup/new/inquiry/{inquiryId}')]
    public function add(int $inquiryId, string $inquiryGroupName = ''): JSONResponse
    {
        return $this->response(
            fn () => [
                'inquiryGroup' => $this->inquiryGroupService->addInquiryToInquiryGroup($inquiryId, null, $inquiryGroupName),
                'inquiry' => $this->inquiryService->get($inquiryId),
            ]
        );
    }

    /**
     * Add inquiry to inquirygroup
     *
     * @param int $inquiryId      Inquiry id
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup, inquiry: Inquiry}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/{inquiryGroupId}/inquiry/{inquiryId}')]
    public function addInquiry(int $inquiryId, int $inquiryGroupId): JSONResponse
    {
        return $this->response(
            fn () => [
                'inquiryGroup' => $this->inquiryGroupService->addInquiryToInquiryGroup($inquiryId, $inquiryGroupId, null),
                'inquiry' => $this->inquiryService->get($inquiryId),
            ]
        );
    }

    /**
     * Update Inquirygroup details
     *
     * @param int    $inquiryGroupId Inquiry group id
     * @param string $name           Group name
     * @param string $titleExt       Extended title
     * @param string $description    Description
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/{inquiryGroupId}/update')]
    public function update(
        int $inquiryGroupId,
        string $name,
        string $titleExt,
        ?string $description,
    ): JSONResponse {
        return $this->response(
            fn () => [
                'inquiryGroup' => $this->inquiryGroupService->updateInquiryGroup($inquiryGroupId, $name, $titleExt, $description),
            ]
        );
    }

    /**
     * Remove inquiry from inquirygroup
     *
     * @param int $inquiryId      Inquiry id
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup | null, inquiry: Inquiry}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/inquirygroup/{inquiryGroupId}/inquiry/{inquiryId}')]
    public function removeInquiry(int $inquiryId, int $inquiryGroupId): JSONResponse
    {
        return $this->response(
            fn () => [
                'inquiryGroup' => $this->inquiryGroupService->removeInquiryFromInquiryGroup($inquiryId, $inquiryGroupId),
                'inquiry' => $this->inquiryService->get($inquiryId),
            ]
        );
    }

    /**
     * Reorder inquiries in a group
     *
     * @param int   $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/{inquiryGroupId}/reorder')]
    public function reorderInquiries(int $inquiryGroupId): JSONResponse
    {
        try {
            $rawData = $this->request->getParams();
            $data = $rawData;

            if (!isset($data['inquiryIds']) || !is_array($data['inquiryIds'])) {
                throw new \InvalidArgumentException('inquiryIds array is required');
            }

            return $this->response(
                fn () => [
                    'inquiryGroup' => $this->inquiryGroupService->reorderInquiries($inquiryGroupId, $data['inquiryIds']),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(
                ['error' => 'VALIDATION_ERROR', 'message' => $e->getMessage()],
                Http::STATUS_BAD_REQUEST
            );
        }
    }

    /**
     * Change owner of an inquiry group
     *
     * @param int    $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquirygroup/{inquiryGroupId}/change-owner')]
    public function changeOwner(int $inquiryGroupId): JSONResponse
    {
        try {
            $rawData = $this->request->getParams();
            $data = $rawData;

            if (empty($data['newOwnerId'])) {
                throw new \InvalidArgumentException('newOwnerId is required');
            }

            return $this->response(
                fn () => [
                    'inquiryGroup' => $this->inquiryGroupService->changeOwner($inquiryGroupId, $data['newOwnerId']),
                ]
            );
        } catch (\InvalidArgumentException $e) {
            return new JSONResponse(
                ['error' => 'VALIDATION_ERROR', 'message' => $e->getMessage()],
                Http::STATUS_BAD_REQUEST
            );
        }
    }

    /**
     * Clone an inquiry group
     *
     * @param int $inquiryGroupId Inquiry group id
     *
     * psalm-return JSONResponse<array{inquiryGroup: InquiryGroup}>
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/inquirygroup/{inquiryGroupId}/clone')]
    public function cloneGroup(int $inquiryGroupId): JSONResponse
    {
        return $this->response(
            fn () => [
                'inquiryGroup' => $this->inquiryGroupService->cloneGroup($inquiryGroupId),
            ]
        );
    }
}
