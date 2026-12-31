<?php

/**
 * OpenRegister QualityAuditActions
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

use DateTimeImmutable;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Service\Quality\QualityAuditRefusedException;
use OCA\OpenRegister\Service\Quality\QualityAuditServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * The quality audit actions done as the acting user: save a declaration, run an audit now.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
final class QualityAuditActions {
	/**
	 * Constructor.
	 *
	 * @param QualityAuditServiceInterface $service     The audits.
	 * @param IUserSession                 $userSession The acting user.
	 */
	public function __construct(
		private readonly QualityAuditServiceInterface $service,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Save a declaration.
	 *
	 * @param array<string, mixed> $input    The submitted declaration.
	 * @param QualityAudit|null    $existing The audit being changed, or null for a new one (answered 201, else 200).
	 *
	 * @return JSONResponse The audit, or 400 with the faults.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function save(array $input, ?QualityAudit $existing): JSONResponse {
		try {
			$audit = $this->service->save(
				input: $input,
				existing: $existing,
				actor: $this->userSession->getUser()?->getUID()
			);
		} catch (QualityAuditRefusedException $exception) {
			return new JSONResponse(data: ['error' => $exception->getMessage(), 'faults' => $exception->faults()], statusCode: 400);
		}

		return new JSONResponse(data: $audit->jsonSerialize(), statusCode: self::savedStatus(existing: $existing));
	}//end save()

	/**
	 * The status of a saved declaration: 201 for a new audit, else 200.
	 *
	 * @param QualityAudit|null $existing The audit being changed, or null for a new one.
	 *
	 * @return int The HTTP status.
	 */
	private static function savedStatus(?QualityAudit $existing): int {
		if ($existing === null) {
			return 201;
		}

		return 200;
	}//end savedStatus()

	/**
	 * Run an audit now, as the acting user.
	 *
	 * @param QualityAudit $audit The audit to run.
	 *
	 * @return JSONResponse 201 with the kept run.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-run-is-kept-with-its-failures-and-the-tolerance-it-was-judged-against-req-rcn-004
	 */
	public function runNow(QualityAudit $audit): JSONResponse {
		$run = $this->service->run(
			audit: $audit,
			startedBy: (string)$this->userSession->getUser()?->getUID(),
			now: new DateTimeImmutable()
		);

		return new JSONResponse(data: $run->jsonSerialize(), statusCode: 201);
	}//end runNow()
}//end class
