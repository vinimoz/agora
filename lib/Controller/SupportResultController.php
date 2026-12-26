<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Service\SupportEngineService;
use OCA\Agora\Service\SupportResultService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class SupportResultController extends BaseController
{
    public function __construct(
        string $appName,
        IRequest $request,
        private SupportResultService $supportResultService,
        private SupportEngineService $supportEngineService,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Get results for a support engine
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/support/engine/{engineId}/results')]
    public function getResults(int $engineId): JSONResponse
    {
        return $this->response(fn () => [
            'results' => $this->supportResultService->getResultsByEngine($engineId),
        ]);
    }

    /**
     * Calculate/refresh results for an engine
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/support/engine/{engineId}/calculate')]
    public function calculate(int $engineId): JSONResponse
    {
        return $this->response(function () use ($engineId): array {
            $this->supportEngineService->requestEditEngine($engineId);
            return ['results' => $this->supportResultService->calculateResults($engineId)];
        });
    }

    /**
     * Get results for a specific target
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/support/results/{targetType}/{targetId}')]
    public function getByTarget(string $targetType, int $targetId): JSONResponse
    {
        $engineId = $this->request->getParam('engineId', 0);
        return $this->response(fn () => [
            'results' => $this->supportResultService->getResultsByTarget($targetType, $targetId, (int) $engineId),
        ]);
    }
}
