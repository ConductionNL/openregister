<?php

/**
 * OpenRegister audit object log pages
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

use OCA\OpenRegister\Kernel\Contracts\Core\ExplicitRevealTrailMaskerInterface;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Pages the audit log of one object for an administrator, and reads the paging parameters a reader's page needs.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class AuditObjectLogPages {

	/**
	 * The request.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Masks explicit-reveal values; null when not wired.
	 *
	 * @var ExplicitRevealTrailMaskerInterface
	 */
	private readonly ?ExplicitRevealTrailMaskerInterface $revealMasker;

	/**
	 * Constructor.
	 *
	 * @param AuditTrailControllerServices $services The audit-trail controller services.
	 * @param IRequest                     $request  The request to read.
	 */
	public function __construct(AuditTrailControllerServices $services, IRequest $request) {
		$this->request = $request;
		$this->revealMasker = $services->readers->revealMasker;
	}//end __construct()

	/**
	 * One page of an object's audit log, masked for explicit-reveal values.
	 *
	 * @param string                    $id            The object ID or UUID.
	 * @param ObjectOperationsInterface $objectService The object service.
	 *
	 * @return JSONResponse The page.
	 */
	public function logsPage(string $id, ObjectOperationsInterface $objectService): JSONResponse {
		$config = $this->listingConfig();
		$query = $config['query'];
		$logs = $objectService->getLogs(uuid: $id, filters: $query->filters);

		// An explicit-reveal value reads masked for an administrator too.
		if ($this->revealMasker !== null) {
			$logs = $this->revealMasker->mask(entries: $logs);
		}

		$window = new ResultWindow(total: count($logs), limit: $query->limit, offset: $query->offset, page: $config['page']);
		$paginated = $window->over(results: $logs);

		return new JSONResponse(data: array_merge($paginated, $this->pageLinks(page: (int)$paginated['page'], pages: (int)$paginated['pages'])));
	}//end logsPage()

	/**
	 * The `next` link while a later page exists and the `prev` link past the first, on this request's URI.
	 *
	 * @param int $page  The current page.
	 * @param int $pages The number of pages.
	 *
	 * @return array{next?: string, prev?: string} The links that apply.
	 */
	private function pageLinks(int $page, int $pages): array {
		$targets = [];
		if ($page < $pages) {
			$targets['next'] = ($page + 1);
		}

		if ($page > 1) {
			$targets['prev'] = ($page - 1);
		}

		$uri = $this->request->getRequestUri();

		return array_map(
			static fn (int $target): string => self::linkToPage(uri: $uri, target: $target),
			$targets
		);
	}//end pageLinks()

	/**
	 * The URI with its `page` (or `_page`) parameter set to the target page, appended when absent.
	 *
	 * @param string $uri    The request URI.
	 * @param int    $target The page to link to.
	 *
	 * @return string The link.
	 */
	private static function linkToPage(string $uri, int $target): string {
		$count  = 0;
		$linked = (string)preg_replace('/([?&]_?page=)[^&]*/', '${1}'.$target, $uri, -1, $count);
		if ($count > 0) {
			return $linked;
		}

		$separator = '?';
		if (str_contains($linked, '?') === true) {
			$separator = '&';
		}

		return $linked.$separator.'page='.$target;
	}//end linkToPage()

	/**
	 * The paging, filters, order and search of this request, as the object API reads them.
	 *
	 * @return array{query: ListQuery, page: int|null, search: string|null} The request's listing.
	 */
	public function listingConfig(): array {
		$params = $this->request->getParams();

		unset($params['id']);
		unset($params['_route']);

		$listing = ['query' => ListQuery::fromParams(params: $params), 'page' => null, 'search' => null];
		if (($params['page'] ?? $params['_page'] ?? null) !== null) {
			$listing['page'] = (int)($params['page'] ?? $params['_page']);
		}

		if (($params['_search'] ?? null) !== null) {
			$listing['search'] = (string)$params['_search'];
		}

		return $listing;
	}//end listingConfig()

	/**
	 * The paging, filter, sort and search parameters of a reader's history page, from the listing config.
	 *
	 * @return array{limit: mixed, offset: mixed, page: mixed, filters: mixed, sort: mixed, search: mixed}
	 */
	public function readerPageParams(): array {
		$config = $this->listingConfig();
		$query  = $config['query'];

		return [
			'limit' => $query->limit,
			'offset' => $query->offset,
			'page' => $config['page'],
			'filters' => $query->filters,
			'sort' => $query->sort,
			'search' => $config['search'],
		];
	}//end readerPageParams()
}//end class
