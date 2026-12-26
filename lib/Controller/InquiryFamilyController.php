<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Agora\Controller;

use OCA\Agora\Service\InquiryFamilyService;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * @psalm-api
 */
class InquiryFamilyController extends BaseController
{
    public function __construct(
        string $appName,
        IRequest $request,
        private InquiryFamilyService $inquiryTypeFamilyService,
    ) {
        parent::__construct($appName, $request);
    }

    /**
     * Get all inquiry type families
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/inquiry-families')]
    public function list(): JSONResponse
    {
        return $this->response(
            fn () => [
                'families' => $this->inquiryTypeFamilyService->findAllSorted()
            ]
        );
    }

    /**
     * Search inquiry type families
     *
     * @param string $searchTerm Search term
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'GET', url: '/inquiry-families/search/{searchTerm}')]
    public function search(string $searchTerm): JSONResponse
    {
        return $this->response(
            fn () => [
                'families' => $this->inquiryTypeFamilyService->findBySearchTerm($searchTerm)
            ]
        );
    }

    /**
     * Create a new inquiry type family
     *
     * @param string      $inquiryType Inquiry type
     * @param string      $label       Family label
     * @param string|null $description Family description
     * @param string      $icon        Family icon
     * @param int|null    $sortOrder   Sort order
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/inquiry-family')]
    public function create(
        string $inquiryType,
        string $label,
        ?string $description = null,
        string $icon = '',
        ?int $sortOrder = null
    ): JSONResponse {
        return $this->response(
            fn () => [
                'family' => $this->inquiryTypeFamilyService->create(
                    $inquiryType,
                    $label,
                    $description,
                    $icon,
                    $sortOrder
                )
            ]
        );
    }

    /**
     * Update an inquiry type family
     *
     * @param int         $id          Family ID
     * @param string      $inquiryType Inquiry type
     * @param string      $label       Family label
     * @param string|null $description Family description
     * @param string      $icon        Family icon
     * @param int|null    $sortOrder   Sort order
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'PUT', url: '/inquiry-family/{id}')]
    public function update(
        int $id,
        string $inquiryType,
        string $label,
        ?string $description = null,
        string $icon = '',
        ?int $sortOrder = null
    ): JSONResponse {
        return $this->response(
            fn () => [
                'family' => $this->inquiryTypeFamilyService->update(
                    $id,
                    $inquiryType,
                    $label,
                    $description,
                    $icon,
                    $sortOrder
                )
            ]
        );
    }

    /**
     * Delete an inquiry type family
     *
     * @param int $id Family ID
     */
    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'DELETE', url: '/inquiry-family/{id}')]
    public function delete(int $id): JSONResponse
    {
        return $this->response(
            fn () => [
                'family' => $this->inquiryTypeFamilyService->delete($id)
            ]
        );
    }
}
