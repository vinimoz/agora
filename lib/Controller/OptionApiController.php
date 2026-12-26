<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Service\OptionService;
use OCA\Agora\Service\SupportService;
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
class OptionApiController extends BaseApiV2Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private OptionService $optionService,
        private SupportService $supportService,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Get all options of given inquiry
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}/options', requirements: ['apiVersion' => '(v2)'])]
    public function list(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['options' => $this->optionService->listByTargetId($inquiryId)]);
    }

    /**
     * Add a new option
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry/{inquiryId}/option', requirements: ['apiVersion' => '(v2)'])]
    public function add(int $inquiryId): DataResponse
    {
        $rawData = $this->request->getParams();
        return $this->response(
            fn () => [
                'option'  => $this->optionService->create($rawData),
                'options' => $this->optionService->listByTargetId($inquiryId),
                'supports' => $this->supportService->getSupportsByInquiry($inquiryId),
            ],
            Http::STATUS_CREATED
        );
    }

    /**
     * Add multiple new options
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry/{inquiryId}/options', requirements: ['apiVersion' => '(v2)'])]
    public function addBulk(int $inquiryId, string $text = ''): DataResponse
    {
        return $this->response(
            fn () => ['options' => $this->optionService->addBulk($inquiryId, $text)],
            Http::STATUS_CREATED
        );
    }

    /**
     * Update option
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/option/{optionId}', requirements: ['apiVersion' => '(v2)'])]
    public function update(int $optionId): DataResponse
    {
        $rawData = $this->request->getParams();
        return $this->response(
            fn () => ['option' => $this->optionService->updatePartial($optionId, $rawData)]
        );
    }

    /**
     * Delete option
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1.0/option/{optionId}', requirements: ['apiVersion' => '(v2)'])]
    public function delete(int $optionId): DataResponse
    {
        return $this->response(fn () => ['option' => $this->optionService->delete($optionId)]);
    }

    /**
     * Restore option
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/option/{optionId}/restore', requirements: ['apiVersion' => '(v2)'])]
    public function restore(int $optionId): DataResponse
    {
        return $this->response(fn () => ['option' => $this->optionService->toggleArchive($optionId)]);
    }

    /**
     * Switch option confirmation
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/option/{optionId}/confirm', requirements: ['apiVersion' => '(v2)'])]
    public function confirm(int $optionId): DataResponse
    {
        // No equivalent in OptionController; keep service call but verify method exists.
        return $this->response(fn () => ['option' => $this->optionService->confirm($optionId)]);
    }

    /**
     * Set order position for option
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'PUT', url: '/api/v1.0/option/{optionId}/order/{order}', requirements: ['apiVersion' => '(v2)'])]
    public function setOrder(int $optionId, int $order): DataResponse
    {
        return $this->response(fn () => ['option' => $this->optionService->setOrder($optionId, $order)]);
    }
}
