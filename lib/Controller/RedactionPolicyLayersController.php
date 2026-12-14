<?php

/**
 * OpenRegister RedactionPolicyLayersController
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Service\RedactionPolicy\PolicyLayers;
use OCP\AppFramework\Controller;
use OCA\OpenRegister\Kernel\Contracts\AdminSettingDelegation;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `GET /api/redaction-policy/layers`: the shipped base layer (the pattern set
 * with its version) and the organisation's layer. Administrators only.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
 */
class RedactionPolicyLayersController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string          $appName The app name.
	 * @param IRequest        $request The request.
	 * @param PolicyLayers    $layers  The layer report.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PolicyLayers $layers,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The two layers of the detection policy.
	 *
	 * @return JSONResponse 200 with the report, 503 when the policy cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-detection-rules-come-in-a-shipped-base-layer-and-an-organisation-layer-req-rpd-003
	 */
	#[AuthorizedAdminSetting(settings: AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function index(): JSONResponse {
		try {
			return new JSONResponse(data: $this->layers->report());
		} catch (Throwable $unreadable) {
			$this->logger->error('[RedactionPolicyLayers] The policy could not be read.', ['exception' => $unreadable]);

			return new JSONResponse(
				data: ['error' => 'policy_unreadable', 'message' => 'The redaction policy could not be read.'],
				statusCode: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}
	}//end index()
}//end class
