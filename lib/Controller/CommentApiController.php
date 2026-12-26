<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Service\CommentService;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\CORS;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;

/**
 * @psalm-api
 */
class CommentApiController extends BaseApiV2Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private CommentService $commentService,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Read all comments of an inquiry
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'GET', url: '/api/v1.0/inquiry/{inquiryId}/comments', requirements: ['apiVersion' => '(v2)'])]
    public function list(int $inquiryId): DataResponse
    {
        return $this->response(fn () => ['comments' => $this->commentService->list($inquiryId)]);
    }

    /**
     * Add comment
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/inquiry/{inquiryId}/comment', requirements: ['apiVersion' => '(v2)'])]
    public function add(
        int $inquiryId,
        string $message,
        int $optionId = 0,
        bool $confidential = false,
    ): DataResponse {
        return $this->response(
            fn () => ['comment' => $this->commentService->add($message, $inquiryId, $optionId, $confidential)],
            Http::STATUS_CREATED
        );
    }

    /**
     * Delete comment
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'DELETE', url: '/api/v1.0/comment/{commentId}', requirements: ['apiVersion' => '(v2)'])]
    public function delete(int $commentId): DataResponse
    {
        return $this->response(fn () => ['comment' => $this->commentService->delete($commentId)]);
    }

    /**
     * Restore comment
     */
    #[CORS]
    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[ApiRoute(verb: 'POST', url: '/api/v1.0/comment/{commentId}/restore', requirements: ['apiVersion' => '(v2)'])]
    public function restore(int $commentId): DataResponse
    {
        return $this->response(fn () => ['comment' => $this->commentService->delete($commentId, true)]);
    }
}
