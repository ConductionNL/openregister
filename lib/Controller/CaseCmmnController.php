<?php

/**
 * A case plan as a CMMN 1.1 download (`GET /api/cases/{objectUuid}/cmmn`).
 *
 * A separate controller because CaseController's constructor is already a
 * services bundle at its limit. Export only: CMMN is never read back and is
 * never an execution semantic (decision-table-dmn-interchange, REQ-DMNX-003).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Case\CasePlanServiceInterface;
use OCA\OpenRegister\Service\Case\Interchange\CmmnExport;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The CMMN export of a case plan.
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */
class CaseCmmnController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request     The request.
	 * @param CasePlanServiceInterface $plans       Reads the plan with the caller's own rights.
	 * @param IUserSession             $userSession Who is asking.
	 * @param CmmnExport               $export      Writes a plan as CMMN 1.1.
	 */
	public function __construct(
		IRequest $request,
		private readonly CasePlanServiceInterface $plans,
		private readonly IUserSession $userSession,
		private readonly CmmnExport $export,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The plan on an object as a `.cmmn` file.
	 *
	 * The plan is read exactly as `GET /api/cases/{objectUuid}` reads it, so a
	 * plan the caller cannot see answers 404 and one they may not read 403.
	 * An object without a plan answers 404.
	 *
	 * @param string $objectUuid The anchoring object.
	 *
	 * @return DataDownloadResponse|JSONResponse The download, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded in the service: `CasePlanService::getPlan()`
	 * applies CasePlanAuthorizationService to the caller, as the plan read does.
	 *
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
	 */
	#[NoAdminRequired]
	public function exportCmmn(string $objectUuid): DataDownloadResponse|JSONResponse {
		try {
			$plan = $this->plans->getPlan(objectUuid: $objectUuid, uid: $this->userSession->getUser()?->getUID());
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'Not found'], Http::STATUS_NOT_FOUND);
		} catch (CaseAccessDeniedException $denied) {
			return new JSONResponse(['error' => $denied->getMessage()], Http::STATUS_FORBIDDEN);
		}

		if ((array)($plan['items'] ?? []) === []) {
			return new JSONResponse(['error' => 'This object has no case plan.'], Http::STATUS_NOT_FOUND);
		}

		$name = (string)preg_replace('/[^A-Za-z0-9._-]+/', '-', $objectUuid);

		return new DataDownloadResponse($this->export->export(plan: $plan), 'case-' . $name . '.cmmn', 'application/xml');
	}//end exportCmmn()
}//end class
