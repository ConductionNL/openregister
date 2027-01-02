<?php

/**
 * OpenRegister audit offset pages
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

use OCA\OpenRegister\Service\LogServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The offset-paged audit list of one category, and the paging block both audit lists answer with.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditOffsetPages {
	use AuditPagingTrait;

	/**
	 * The log service.
	 *
	 * @var LogServiceInterface
	 */
	private readonly LogServiceInterface $logService;

	/**
	 * Masks explicit-reveal values; null when not wired.
	 *
	 * @var ExplicitRevealTrailMaskerInterface|null
	 */
	private readonly ?ExplicitRevealTrailMaskerInterface $revealMasker;

	/**
	 * Reads the list parameters from the request.
	 *
	 * @var AuditListParamsInterface
	 */
	private readonly AuditListParamsInterface $listParams;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services   The audit-trail controller services.
	 * @param AuditListParamsInterface     $listParams The list parameter reader.
	 */
	public function __construct(AuditTrailControllerServices $services, AuditListParamsInterface $listParams) {
		$this->logService = $services->log->logService;
		$this->revealMasker = $services->readers->revealMasker;
		$this->listParams = $listParams;
	}//end __construct()

	/**
	 * One page of the audit list of a category, the way the list always answered.
	 *
	 * @param string $category The category to list.
	 *
	 * @return JSONResponse The page, or 400 for a refused scope.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	public function offsetPage(string $category): JSONResponse {
		$params = $this->listParams->extractRequestParameters();
		try {
			$params['filters'] = $this->listParams->listScope(filters: $params['filters']);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
		$params['filters']['category'] = $category;

		// An explicit-reveal value reads masked for an administrator too (property-explicit-reveal).
		$logs = $this->logService->getAllLogs($params);
		if ($this->revealMasker !== null) {
			$logs = $this->revealMasker->mask(entries: $logs);
		}

		$total = $this->logService->countAllLogs($params['filters']);

		return new JSONResponse(data: ['results' => $logs] + self::paging(total: $total, params: $params));
	}//end offsetPage()
}//end class
