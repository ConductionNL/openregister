<?php

/**
 * OpenRegister DSAR case deadline controller.
 *
 * Extends a data-subject-request case's legal deadline once by two months
 * (GDPR art-12(3)). Same guard as every DSAR case action: authenticated, the
 * case loaded under object RBAC (absent and denied answer the same 404) and
 * gated by {@see CaseAccessControlInterface} before anything is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-handler-extends-a-cases-deadline-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DomainException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControlInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectDeadline;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * POST /api/gdpr/cases/{id}/extend.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-handler-extends-a-cases-deadline-once
 */
class DsarCaseDeadlineController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request       The request.
	 * @param CaseObjectAccessorInterface $accessor      RBAC-scoped case load and save.
	 * @param CaseAccessControlInterface  $accessControl Case-level access check (fail closed).
	 * @param IUserSession                $userSession   The caller.
	 */
	public function __construct(
		IRequest $request,
		private readonly CaseObjectAccessorInterface $accessor,
		private readonly CaseAccessControlInterface $accessControl,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * POST /api/gdpr/cases/{id}/extend — extend the legal deadline once (art-12(3)).
	 *
	 * Takes a `reason`; records `extendedUntil` = dueAt + two months and the
	 * reason on the case. A second extension is refused 409, a missing reason
	 * or due date 400.
	 *
	 * @param string $id The case uuid.
	 *
	 * @return JSONResponse The case's deadline fields, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-handler-extends-a-cases-deadline-once
	 *
	 * @no-admin-idor-exempt Guarded in-body: the case loads through the accessor under object RBAC (404 otherwise) and
	 *   accessControl->mayAct refuses 403 unless the caller may act on that case.
	 */
	public function extend(string $id): JSONResponse {
		$case = $this->actionableCase(id: $id);
		if ($case instanceof JSONResponse) {
			return $case;
		}

		$data = $this->extendAndSave(case: $case);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		return new JSONResponse(data: self::deadlineFields(data: $data));
	}//end extend()

	/**
	 * The deadline fields of the saved case data.
	 *
	 * @param array<string, mixed> $data The saved case data.
	 *
	 * @return array{dueAt: mixed, extendedUntil: mixed, extensionReason: mixed}
	 */
	private static function deadlineFields(array $data): array {
		return [
			'dueAt'           => $data['dueAt'],
			'extendedUntil'   => $data['extendedUntil'],
			'extensionReason' => $data['extensionReason'],
		];
	}//end deadlineFields()

	/**
	 * The case the signed-in caller may act on, or the refusal (401, 404 or 403).
	 *
	 * @param string $id The case uuid.
	 *
	 * @return ObjectEntity|JSONResponse The case, or the refusal.
	 */
	private function actionableCase(string $id): ObjectEntity|JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->refusal(message: 'Authentication required.', status: Http::STATUS_UNAUTHORIZED);
		}

		$case = $this->accessor->load(caseUuid: $id);
		if ($case === null) {
			// Absent OR object-RBAC-denied — indistinguishable (no oracle).
			return $this->refusal(message: 'Not found or not authorised.', status: Http::STATUS_NOT_FOUND);
		}

		if ($this->accessControl->mayAct(case: $case->getObject()) === false) {
			return $this->refusal(message: 'You are not authorised to act on this case.', status: Http::STATUS_FORBIDDEN);
		}

		return $case;
	}//end actionableCase()

	/**
	 * Extend the case's deadline with the request's reason and save it.
	 *
	 * @param ObjectEntity $case The case to extend.
	 *
	 * @return array<string, mixed>|JSONResponse The saved case data, or the refusal.
	 */
	private function extendAndSave(ObjectEntity $case): array|JSONResponse {
		$data = $this->extendedData(case: $case);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		try {
			$this->accessor->save(case: $case, data: $data);
		} catch (Throwable $e) {
			return $this->refusal(message: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		return $data;
	}//end extendAndSave()

	/**
	 * The case data with its deadline extended by the request's reason, or the refusal (409 or 400).
	 *
	 * @param ObjectEntity $case The case to extend.
	 *
	 * @return array<string, mixed>|JSONResponse The extended case data, or the refusal.
	 */
	private function extendedData(ObjectEntity $case): array|JSONResponse {
		try {
			return (new DataSubjectDeadline())->extendCase(
				case: $case->getObject(),
				reason: (string)($this->request->getParam(key: 'reason') ?? '')
			);
		} catch (DomainException $e) {
			return $this->refusal(message: $e->getMessage(), status: $e->getCode());
		}
	}//end extendedData()

	/**
	 * A refusal carrying the reason.
	 *
	 * @param string $message Why the request was refused.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private function refusal(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
