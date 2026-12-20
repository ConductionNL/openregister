<?php

/**
 * OpenRegister DSAR case gate
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControlInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * Who may act on a DSAR case: the 401, 403 and 404 the case API refuses with.
 *
 * @spec openspec/specs/dsar-case-api/spec.md
 */
final class DsarCaseGate {
	/**
	 * Build the gate.
	 *
	 * @param CaseObjectAccessorInterface $accessor      Loads a case under the caller's object RBAC.
	 * @param CaseAccessControlInterface  $accessControl The case-level access check.
	 * @param IUserSession                $userSession   The caller's session.
	 */
	public function __construct(
		private readonly CaseObjectAccessorInterface $accessor,
		private readonly CaseAccessControlInterface $accessControl,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The 404 for a case that is absent or that the caller may not see — indistinguishable (no oracle).
	 *
	 * @return JSONResponse 404
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function notFoundOrDenied(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not found or not authorised.'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFoundOrDenied()

	/**
	 * Reject anonymous callers before any case is read or written.
	 *
	 * @return JSONResponse|null A 401 response when unauthenticated, else null.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function requireAuthenticated(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Authentication required.'],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return null;
	}//end requireAuthenticated()

	/**
	 * Per-object RBAC + case-level access guard shared by every acting method.
	 *
	 * Loads the case under the caller's object RBAC (null when absent OR
	 * unauthorised — no enumeration oracle) and then applies the case-level
	 * access-control check (handler-scopes-own + officer-override, fail closed).
	 * Returns a response to short-circuit on denial, or null to proceed.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null Denial response, or null when the caller may act.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function guardCase(string $caseUuid): ?JSONResponse {
		return ($this->requireAuthenticated() ?? $this->caseAccessRefusal(caseUuid: $caseUuid));
	}//end guardCase()

	/**
	 * Case-scope a download: the token is bound to this case AND the caller
	 * must pass the case-level access control. Either failing answers the same
	 * 404, so a download reveals nothing about a case the caller may not see.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null The 401 or 404, or null when the caller may download.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	public function guardDownload(string $caseUuid): ?JSONResponse {
		return ($this->requireAuthenticated() ?? $this->downloadScopeRefusal(caseUuid: $caseUuid));
	}//end guardDownload()

	/**
	 * The 404 for a download of a case the caller may not act on, or null when they may.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null The 404, or null when the caller may download.
	 */
	private function downloadScopeRefusal(string $caseUuid): ?JSONResponse {
		$case = $this->accessor->load(caseUuid: $caseUuid);
		if ($case === null || $this->accessControl->mayAct(case: $case->getObject()) === false) {
			return $this->notFoundOrDenied();
		}

		return null;
	}//end downloadScopeRefusal()

	/**
	 * The refusal for a case the caller may not act on, or null when they may.
	 *
	 * @param string $caseUuid The case uuid from the route.
	 *
	 * @return JSONResponse|null The 404 for an absent or unseen case, the 403 for one the caller may see but not act on, or null.
	 */
	private function caseAccessRefusal(string $caseUuid): ?JSONResponse {
		$case = $this->accessor->load(caseUuid: $caseUuid);
		if ($case === null) {
			// Absent OR object-RBAC-denied — indistinguishable (no oracle).
			return $this->notFoundOrDenied();
		}

		if ($this->accessControl->mayAct(case: $case->getObject()) === false) {
			return new JSONResponse(
				data: ['error' => 'You are not authorised to act on this case.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end caseAccessRefusal()
}//end class
