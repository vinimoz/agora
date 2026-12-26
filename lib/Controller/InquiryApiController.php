<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Db\InquiryTypeMapper;
use OCA\Agora\Dto\InquiryDto;
use OCA\Agora\Model\Settings\AppSettings;
use OCA\Agora\Service\AttachmentService;
use OCA\Agora\Service\CommentService;
use OCA\Agora\Service\InquiryGroupService;
use OCA\Agora\Service\InquiryLinkService;
use OCA\Agora\Service\InquiryMiscService;
use OCA\Agora\Service\InquiryService;
use OCA\Agora\Service\MailService;
use OCA\Agora\Service\OptionService;
use OCA\Agora\Service\ParticipationService;
use OCA\Agora\Service\ShareService;
use OCA\Agora\Service\SubscriptionService;
use OCA\Agora\Service\SupportEngineService;
use OCA\Agora\Service\SupportResultService;
use OCA\Agora\Service\SupportService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * @psalm-api
 */
class InquiryApiController extends BaseApiV2Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private CommentService $commentService,
        private InquiryService $inquiryService,
        private InquiryMiscService $inquiryMiscService,
        private InquiryGroupService $inquiryGroupService,
        private InquiryLinkService $inquiryLinkService,
        private OptionService $optionService,
        private ShareService $shareService,
        private SubscriptionService $subscriptionService,
        private AttachmentService $attachmentService,
        private MailService $mailService,
        private ParticipationService $participationService,
        private SupportEngineService $supportEngineService,
        private SupportResultService $supportResultService,
        private SupportService $supportService,
        private AppSettings $appSettings,
        private InquiryTypeMapper $inquiryTypeMapper,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiries', requirements: ['apiVersion' => '(v2)'])]
    public function listInquiries(): DataResponse
    {
        return $this->response(fn () => [
            'inquiries' => $this->inquiryService->listInquiries(),
            'permissions' => [
                'inquiryCreationAllowed' => $this->appSettings->getInquiryCreationAllowed(),
            ],
            'inquiryGroups' => $this->inquiryGroupService->listInquiryGroups(),
        ]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}/childs', requirements: ['apiVersion' => '(v2)'])]
    public function getChildInquiryIds(int $inquiryId): DataResponse
    {
        return $this->response(fn () => [
            'childs' => $this->inquiryService->getChildsInquiryIds($inquiryId),
        ]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}', requirements: ['apiVersion' => '(v2)'])]
    public function getFull(int $inquiryId): DataResponse
    {
        return $this->response(fn () => $this->getFullInquiry($inquiryId));
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}/basic', requirements: ['apiVersion' => '(v2)'])]
    public function get(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['inquiry' => $this->inquiryService->get($inquiryId)]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry', requirements: ['apiVersion' => '(v2)'])]
    public function add(): DataResponse
    {
        try {
            $rawData = $this->request->getParams();
            $data = $rawData;

            if (empty($data['title'])) {
                throw new \InvalidArgumentException('Title is required');
            }

            $dto = new InquiryDto(
                (string) $data['title'],
                (string) $data['type'],
                isset($data['family']) ? (string) $data['family'] : '',
                isset($data['visibility']) ? (string) $data['visibility'] : '',
                isset($data['ownedGroup']) ? (string) $data['ownedGroup'] : '',
                isset($data['description']) ? (string) $data['description'] : '',
                isset($data['parentId']) ? (int) $data['parentId'] : null,
                isset($data['locationId']) ? (int) $data['locationId'] : 0,
                isset($data['categoryId']) ? (int) $data['categoryId'] : 0,
                isset($data['miscFields']) && is_array($data['miscFields']) ? $data['miscFields'] : [],
                isset($data['visibilityGroups']) && is_array($data['visibilityGroups']) ? $data['visibilityGroups'] : [],
            );

            $inquiry = $this->inquiryService->createFromDto($dto);

            return new DataResponse(
                ['inquiry' => $inquiry->jsonSerialize()],
                Http::STATUS_CREATED
            );
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(
                ['error' => 'VALIDATION_ERROR', 'message' => $e->getMessage()],
                Http::STATUS_BAD_REQUEST
            );
        } catch (\Exception $e) {
            $this->logger->critical('Server error', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new DataResponse(
                ['error' => 'SERVER_ERROR', 'message' => 'An unexpected error occurred'],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}', requirements: ['apiVersion' => '(v2)'])]
    public function update(int $inquiryId): DataResponse
    {
        try {
            $rawData = $this->request->getParams();
            $data = $rawData;

            if (empty($data['title'])) {
                throw new \InvalidArgumentException('Title is required');
            }

            $dto = new InquiryDto(
                (string) $data['title'],
                (string) $data['type'],
                isset($data['family']) ? (string) $data['family'] : '',
                isset($data['visibility']) ? (string) $data['visibility'] : '',
                isset($data['ownedGroup']) ? (string) $data['ownedGroup'] : '',
                isset($data['description']) ? (string) $data['description'] : '',
                isset($data['parentId']) ? (int) $data['parentId'] : 0,
                isset($data['locationId']) ? (int) $data['locationId'] : 0,
                isset($data['categoryId']) ? (int) $data['categoryId'] : 0,
                isset($data['miscFields']) && is_array($data['miscFields']) ? $data['miscFields'] : [],
            );

            $updatedInquiry = $this->inquiryService->updatePartial($inquiryId, $dto);

            return new DataResponse(
                ['inquiry' => $updatedInquiry->jsonSerialize()],
                Http::STATUS_OK
            );
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        } catch (DoesNotExistException $e) {
            return new DataResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
        } catch (\Exception $e) {
            return new DataResponse(
                ['error' => 'Internal server error in update'],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/miscfield', requirements: ['apiVersion' => '(v2)'])]
    public function updateMiscField(int $inquiryId): DataResponse
    {
        $data = $this->request->getParams();

        if (!isset($data['key']) || empty(trim((string) $data['key']))) {
            $this->logger->error('Missing or empty key in misc field update', ['data' => $data]);
            return new DataResponse(
                ['error' => 'Key cannot be null or empty for misc field update'],
                Http::STATUS_BAD_REQUEST
            );
        }

        try {
            $result = $this->inquiryMiscService->setValue($inquiryId, $data['key'], $data['value'] ?? null);

            return new DataResponse(['success' => true, 'misc' => $result]);
        } catch (\Exception $e) {
            $this->logger->error('Error updating misc field: ' . $e->getMessage(), [
                'inquiryId' => $inquiryId,
                'key' => $data['key'],
                'value' => $data['value'] ?? null,
            ]);

            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/config', requirements: ['apiVersion' => '(v2)'])]
    public function updateConfiguration(int $inquiryId): DataResponse
    {
        $rawData = $this->request->getParams();

        return $this->response(
            fn () => [
                'inquiry' => $this->inquiryService->updateConfig($inquiryId, $rawData['inquiryConfiguration']),
            ]
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/status/{status}', requirements: ['apiVersion' => '(v2)'])]
    public function updateInquiryStatus(int $inquiryId, string $status): DataResponse
    {
        return $this->response(
            fn () => ['inquiry' => $this->inquiryService->setInquiryStatus($inquiryId, $status)]
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/submit', requirements: ['apiVersion' => '(v2)'])]
    public function submitInquiry(int $inquiryId): DataResponse
    {
        $rawData = $this->request->getParams();

        try {
            return $this->response(
                fn () => ['inquiry' => $this->inquiryService->applyAction($inquiryId, $rawData['action'] ?? '')]
            );
        } catch (\InvalidArgumentException $e) {
            return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
        }
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry/{inquiryId}/confirmation', requirements: ['apiVersion' => '(v2)'])]
    public function sendConfirmation(int $inquiryId): DataResponse
    {
        return $this->response(
            fn () => ['confirmations' => $this->mailService->sendConfirmations($inquiryId)]
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/archive/toggle', requirements: ['apiVersion' => '(v2)'])]
    public function toggleArchive(int $inquiryId): DataResponse
    {
        return $this->response(
            fn () => ['inquiry' => $this->inquiryService->toggleArchiveRecursive($inquiryId)]
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/close', requirements: ['apiVersion' => '(v2)'])]
    public function close(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['inquiry' => $this->inquiryService->close($inquiryId)]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/reopen', requirements: ['apiVersion' => '(v2)'])]
    public function reopen(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['inquiry' => $this->inquiryService->reopen($inquiryId)]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1.0/inquiry/{inquiryId}', requirements: ['apiVersion' => '(v2)'])]
    public function delete(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['inquiry' => $this->inquiryService->delete($inquiryId)]);
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry/{inquiryId}/clone', requirements: ['apiVersion' => '(v2)'])]
    public function clone(int $inquiryId): DataResponse
    {
        $rawData = $this->request->getParams();
        return $this->response(
            fn () => ['inquiry' => $this->inquiryService->clone($inquiryId, $rawData['type'] ?? null)],
            Http::STATUS_CREATED
        );
    }

    #[CORS]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/transfer/{sourceUserId}/{targetUserId}', requirements: ['apiVersion' => '(v2)'])]
    public function transferInquiries(string $sourceUserId, string $targetUserId): DataResponse
    {
        return $this->response(
            fn () => $this->inquiryService->transferInquiries($sourceUserId, $targetUserId)
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/inquiry/{inquiryId}/changeowner/{targetUserId}', requirements: ['apiVersion' => '(v2)'])]
    public function changeOwner(int $inquiryId, string $targetUserId): DataResponse
    {
        return $this->response(
            fn () => $this->inquiryService->transferInquiry($inquiryId, $targetUserId)
        );
    }

    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}/addresses', requirements: ['apiVersion' => '(v2)'])]
    public function getParticipantsEmailAddresses(int $inquiryId): DataResponse
    {
        return $this->response(
            fn () => $this->inquiryService->getParticipantsEmailAddresses($inquiryId)
        );
    }

    private function getFullInquiry(int $inquiryId, bool $withTimings = false): array
    {
        $timerMicro['start'] = microtime(true);
        $inquiry = $this->inquiryService->get($inquiryId, true);
        $inquiry->setMiscFields($this->inquiryMiscService->findByInquiryId($inquiryId));
        $timerMicro['inquiry'] = microtime(true);

        $options = $this->optionService->listByTargetId($inquiryId);
        $timerMicro['options'] = microtime(true);

        $comments = $this->commentService->list($inquiryId);
        $timerMicro['comments'] = microtime(true);

        $shares = $this->shareService->list($inquiryId);
        $timerMicro['shares'] = microtime(true);

        $subscribed = $this->subscriptionService->get($inquiryId);
        $timerMicro['subscribed'] = microtime(true);

        $attachments = $this->attachmentService->getAll($inquiryId, 0);
        $timerMicro['attachments'] = microtime(true);

        $inquiryLink = $this->inquiryLinkService->findByInquiryId($inquiryId);
        $timerMicro['inquiryLink'] = microtime(true);

        $supportEngine = $this->supportEngineService->getEnginesByInquiry($inquiryId);
        $timerMicro['supportEngine'] = microtime(true);

        $supportResult = $this->supportResultService->getResultsByInquiry($inquiryId);
        $timerMicro['supportResult'] = microtime(true);

        $supports = $this->supportService->getSupportsByInquiry($inquiryId);
        $timerMicro['supports'] = microtime(true);

        $participations = $this->participationService->getPoliciesWithRelations('inquiry', $inquiryId);
        $timerMicro['participations'] = microtime(true);

        $dto = $this->inquiryService->toReadDto($inquiry);
        $dto->shares = $shares;
        $dto->isShared = count($shares) > 0;
        $dto->participationPolicies = $participations;

        $result = [
            'inquiry'               => $inquiry,
            'options'               => $options,
            'comments'              => $comments,
            'effectivePermissions'  => $dto->effectivePermissions,
            'participationPolicies' => $dto->participationPolicies,
            'isShared'              => $dto->isShared,
            'shares'                => $shares,
            'subscribed'            => $subscribed,
            'attachments'           => $attachments,
            'inquiryLink'           => $inquiryLink,
            'supportEngine'         => $supportEngine,
            'supportResult'         => $supportResult,
            'supports'              => $supports,
        ];

        if ($withTimings) {
            $this->logger->debug('getFull timings', ['app' => 'agora', 'diffMicro' => [
                'total' => microtime(true) - $timerMicro['start'],
            ]]);
        }

        return $result;
    }
}
