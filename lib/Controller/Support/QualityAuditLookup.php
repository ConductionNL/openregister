<?php

/**
 * OpenRegister QualityAuditLookup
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

use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Finds the quality audit or run an id names, for an administrator only.
 *
 * Answers with the entity, or with the response the controller returns
 * instead: 403 for a caller who is not an administrator, 404 for an id that
 * names nothing.
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */
final class QualityAuditLookup {
	/**
	 * Constructor.
	 *
	 * @param AdministratorOnlyGate $gate      Refuses a caller who is not an administrator.
	 * @param QualityAuditStores    $stores    The audit and run stores.
	 * @param string                $forbidden The 403 message naming what is admin-only.
	 */
	public function __construct(
		private readonly AdministratorOnlyGate $gate,
		private readonly QualityAuditStores $stores,
		private readonly string $forbidden,
	) {
	}//end __construct()

	/**
	 * The audit an id names, for an administrator.
	 *
	 * @param int $id The audit id.
	 *
	 * @return QualityAudit|JSONResponse The audit, or the refusal.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md
	 */
	public function audit(int $id): QualityAudit|JSONResponse {
		$refusal = $this->gate->refusal(forbidden: $this->forbidden);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->stores->audits->find(id: $id);
		} catch (DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Quality audit not found'], statusCode: 404);
		}
	}//end audit()

	/**
	 * The run an id names, for an administrator.
	 *
	 * @param int $id The run id.
	 *
	 * @return QualityAuditRun|JSONResponse The run, or the refusal.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md
	 */
	public function run(int $id): QualityAuditRun|JSONResponse {
		$refusal = $this->gate->refusal(forbidden: $this->forbidden);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->stores->runs->find(id: $id);
		} catch (DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Quality audit run not found'], statusCode: 404);
		}
	}//end run()
}//end class
