<?php

/**
 * OpenRegister Anonymiser Entity Types Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Passes OpenAnonymiser's list of supported entity types through to apps.
 *
 * Admin-only (no `#[NoAdminRequired]`): an app lists the types on its admin
 * settings page, and each call reaches out to the anonymisation backend.
 *
 * @spec openspec/specs/app-connections/spec.md
 */
class AnonymiserEntityTypesController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request  The request.
	 * @param EntityRecognitionHandler $handler  Reaches OpenAnonymiser over the configured transport.
	 */
	public function __construct(
		IRequest $request,
		private readonly EntityRecognitionHandler $handler,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The entity types the configured OpenAnonymiser can report, in OpenRegister's names.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse `{entityTypes: string[]}`, or 503 when OpenAnonymiser gives no list.
	 *
	 * @psalm-return JSONResponse<200|503, array, array<never, never>>
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function index(): JSONResponse {
		try {
			$types = $this->handler->listOpenAnonymiserEntityTypes();
		} catch (Exception $e) {
			$types = null;
		}

		if ($types === null) {
			return new JSONResponse(
				data: ['error' => 'OpenAnonymiser did not list its entity types.'],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return new JSONResponse(data: ['entityTypes' => $types]);
	}//end index()
}//end class
