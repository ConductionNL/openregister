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

use Closure;
use OCA\OpenRegister\Db\QualityAudit;
use OCA\OpenRegister\Db\QualityAuditRun;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Quality\QualityAuditStores;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The quality audit or run an administrator's request names, and the page it
 * asks for: a refusal for anyone else, a 404 for an unknown id.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
 */
final class QualityAuditLookup {
	/**
	 * Why a non-administrator is refused.
	 *
	 * @var string
	 */
	public const ADMIN_ONLY = 'Only administrators may declare, run or read quality audits.';

	/**
	 * The largest page a request may ask for.
	 *
	 * @var int
	 */
	private const MAX_PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param Closure            $refusal Refuses a non-administrator with the reason given, or answers null.
	 * @param QualityAuditStores $stores  The audit and run lookups.
	 * @param IRequest           $request The request whose page parameters are read.
	 *
	 * @psalm-param Closure(string):(JSONResponse|null) $refusal
	 */
	public function __construct(
		private readonly Closure $refusal,
		private readonly QualityAuditStores $stores,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The audit, once the caller is an administrator.
	 *
	 * @param int $id The audit id.
	 *
	 * @return QualityAudit|JSONResponse The audit, or the refusal or 404.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function audit(int $id): QualityAudit|JSONResponse {
		$refusal = ($this->refusal)(self::ADMIN_ONLY);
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
	 * The audit run, once the caller is an administrator.
	 *
	 * @param int $id The run id.
	 *
	 * @return QualityAuditRun|JSONResponse The run, or the refusal or 404.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function run(int $id): QualityAuditRun|JSONResponse {
		$refusal = ($this->refusal)(self::ADMIN_ONLY);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->stores->runs->find(id: $id);
		} catch (DoesNotExistException) {
			return new JSONResponse(data: ['error' => 'Quality audit run not found'], statusCode: 404);
		}
	}//end run()

	/**
	 * The page the request asks for: `limit` (1..500, default 100) and `offset` (0 or more).
	 *
	 * @return ListQuery The page.
	 *
	 * @spec openspec/specs/data-quality-scoring/spec.md#requirement-a-quality-audit-declares-a-population-a-rule-set-and-a-tolerance-req-rcn-003
	 */
	public function page(): ListQuery {
		return new ListQuery(
			limit: max(1, min((int)$this->request->getParam('limit', 100), self::MAX_PAGE)),
			offset: max(0, (int)$this->request->getParam('offset', 0))
		);
	}//end page()
}//end class
