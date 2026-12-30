<?php

/**
 * DeletedListing — one page of the deleted-objects list, with tombstones when asked.
 *
 * Backs `GET /api/deleted`: the soft-deleted rows across every magic table (read-scoped for a
 * non-admin, write-only fields redacted, each with its deletion window), plus the destroyed
 * tombstones when `_includeDestroyed` is set, which needs a `deletedSince` bound.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The list half of the deleted controller.
 */
final class DeletedListing {
	/**
	 * Constructor.
	 *
	 * @param DeletedControllerServices $services The deleted controller services.
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeletedControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The deleted list's filters, or the refusal: a filter is applied or
	 * refused, never ignored (REQ-SYNC-002), since an ignored filter returns the
	 * whole bin, which reads as "everything was deleted"; and an unbounded scan
	 * of every destruction is not a sync read (REQ-SYNC-003).
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return DeletedFilter|JSONResponse The filter, or the refusal.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-the-deleted-list-filters-by-register-schema-and-deletion-time-req-sync-002
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	public function listFilter(bool $scoped): DeletedFilter|JSONResponse {
		$filter = (new DeletedListFilter(services: $this->services, request: $this->request))->deletedFilter(scoped: $scoped);
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		if (self::isUnboundedScan(includeDestroyed: $this->includeDestroyed(), filter: $filter) === true) {
			return self::unboundedScanRefusal();
		}

		return $filter;
	}//end listFilter()

	/**
	 * The deleted list's body: the bin rows of the page, the tombstones that
	 * follow them when asked for, and the page fields.
	 *
	 * Read-scoped for a non-administrator, as the object list is (openregister#4078).
	 *
	 * @param array<string, mixed> $params The page parameters.
	 * @param DeletedFilter        $filter The deleted list's filters.
	 *
	 * @return array<string, mixed> The response body, in response order.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	public function listing(array $params, DeletedFilter $filter): array {
		['results' => $results, 'total' => $total, 'facets' => $facets] = $this->trashPage(params: $params, filter: $filter);
		$coverage = [];
		if ($this->includeDestroyed() === true) {
			$destroyed = $this->destroyedListing(filter: $filter, page: ['scoped' => $this->scoped(), 'deletedTotal' => $total, 'params' => $params]);
			$results   = array_merge($results, $destroyed['results']);
			$total    += $destroyed['total'];
			$coverage  = ['destroyedCoverageFrom' => $destroyed['destroyedCoverageFrom']];
		}

		return ['results' => $results, 'total' => $total] + self::pagination(total: $total, params: $params) + $coverage + ['facets' => $facets];
	}//end listing()

	/**
	 * The rendered bin rows of one page and how many the filter matches.
	 *
	 * Objects live in per-register/schema magic tables, so there is no single
	 * table for searchObjectsPaginated() to query without a register/schema
	 * context; every magic table is scanned for soft-deleted rows directly, the
	 * page and its total in one walk.
	 *
	 * @param array<string, mixed> $params The page parameters.
	 * @param DeletedFilter        $filter The deleted list's filters.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, facets: array<string, mixed>} The page, and the
	 *         register and schema buckets of every object the filter matches.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	private function trashPage(array $params, DeletedFilter $filter): array {
		$scoped  = $this->scoped();
		$deleted = $this->services->store->objectEntityMapper->findDeletedPageAcrossAllMagicTables(
			page: new ListQuery(limit: ($params['limit'] ?? ListQuery::UNBOUNDED), offset: $params['offset']),
			access: ['rbac' => $scoped, 'multitenancy' => $scoped],
			filter: $filter
		);

		return [
			'results' => $this->renderedRows(objects: $deleted['objects'], scoped: $scoped),
			'total'   => $deleted['total'],
			'facets'  => ($deleted['facets'] ?? ['register' => [], 'schema' => [], 'deletedBy' => []]),
		];
	}//end trashPage()

	/**
	 * Whether the caller is read-scoped: anyone but an administrator.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	private function scoped(): bool {
		return $this->services->access->authorizer->isCurrentUserAdmin() === false;
	}//end scoped()

	/**
	 * Whether tombstones are asked for without a `deletedSince` bound: an
	 * unbounded scan of every destruction, which is not a sync read (REQ-SYNC-003).
	 *
	 * @param bool          $includeDestroyed Whether tombstones are asked for.
	 * @param DeletedFilter $filter           The deleted list's filters.
	 *
	 * @return bool True for the refused, unbounded request.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private static function isUnboundedScan(bool $includeDestroyed, DeletedFilter $filter): bool {
		return $includeDestroyed === true && $filter->deletedSince === null;
	}//end isUnboundedScan()

	/**
	 * The 400 that refuses tombstones asked for without a `deletedSince` bound.
	 *
	 * @return JSONResponse The refusal, naming the missing parameter.
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private static function unboundedScanRefusal(): JSONResponse {
		return new JSONResponse(
			data: ['error' => '_includeDestroyed needs deletedSince, an ISO 8601 date-time such as 2026-10-05T00:00:00+00:00', 'parameter' => 'deletedSince'],
			statusCode: 400
		);
	}//end unboundedScanRefusal()

	/**
	 * The bin rows of a page as they are rendered: through the same render
	 * boundary as a live row (no write-only or unreadable property leaves),
	 * each with its deletion window.
	 *
	 * @param array<array-key, mixed> $objects The page's deleted rows.
	 * @param bool                    $scoped  Whether the caller is read-scoped (not an administrator).
	 *
	 * @return array<int, array<string, mixed>> The rendered rows.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function renderedRows(array $objects, bool $scoped): array {
		$objects = array_values($objects);
		$this->services->access->renderObject->redactWriteOnlyFromRows(rows: $objects, _rbac: $scoped);

		return $this->withWindows(objects: $objects);
	}//end renderedRows()

	/**
	 * Attach the published recovery window to every row of a trash listing.
	 *
	 * A window that lives only as a `purgeDate` inside the deletion blob is
	 * one nobody reads. Each row is returned as its serialised form plus a
	 * `deletionWindow` naming the destroyable-from date, the days remaining
	 * and the rule that set the retention.
	 *
	 * @param array<int, ObjectEntity> $objects The soft-deleted rows.
	 *
	 * @return array<int, array<string, mixed>> The rows with their window.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function withWindows(array $objects): array {
		$rows = [];
		foreach ($objects as $object) {
			$row = $object->jsonSerialize();
			$window = $this->services->store->deletion->window->windowOf(
				query: new DeletionWindowQuery(object: $object, schema: $this->services->access->authorizer->resolveSchema(object: $object))
			);

			$row['deletionWindow'] = null;
			if ($window !== null) {
				$row['deletionWindow'] = $window->toArray();
			}

			$rows[] = $row;
		}

		return $rows;
	}//end withWindows()

	/**
	 * The page fields of the deleted list: page, pages, limit and offset.
	 *
	 * @param int|float            $total  Every row the listing matches.
	 * @param array<string, mixed> $params The page parameters.
	 *
	 * @return array{page: mixed, pages: int|float, limit: mixed, offset: mixed} The page fields, in response order.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function pagination(int|float $total, array $params): array {
		$pages = 1;
		if (($params['limit'] ?? null) !== null && ($params['limit'] > 0) === true) {
			$pages = ceil($total / $params['limit']);
		}

		return [
			'page' => $params['page'] ?? 1,
			'pages' => $pages,
			'limit' => $params['limit'],
			'offset' => $params['offset'],
		];
	}//end pagination()

	/**
	 * Whether the caller asked for tombstones of destroyed objects (`_includeDestroyed=true`).
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function includeDestroyed(): bool {
		$raw = $this->request->getParam('_includeDestroyed');

		return ($raw === true || $raw === 1 || (is_string($raw) === true && in_array(strtolower($raw), ['true', '1'], true) === true));
	}//end includeDestroyed()

	/**
	 * The tombstones of destroyed objects that follow the bin rows on this page.
	 *
	 * @param DeletedFilter                                                     $filter The deleted list's filters, with `deletedSince`.
	 * @param array{scoped: bool, deletedTotal: int, params: array<string, mixed>} $page   Whether the caller is read-scoped (not an
	 *                                                                                    administrator), how many bin rows the filter
	 *                                                                                    matches, and the page parameters.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, destroyedCoverageFrom: string|null}
	 *
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 */
	private function destroyedListing(DeletedFilter $filter, array $page): array {
		['scoped' => $scoped, 'deletedTotal' => $deletedTotal, 'params' => $params] = $page;
		$actor = $this->scopedActor(scoped: $scoped);
		$tombstones = $this->destroyedTombstones();

		$query = $tombstones->queryFor(filter: $filter, actor: $actor);
		if ($query === null) {
			return ['results' => [], 'total' => 0, 'destroyedCoverageFrom' => null];
		}

		return $tombstones->listing(
			query: $query,
			deletedTotal: $deletedTotal,
			limit: (int)($params['limit'] ?? 0),
			offset: (int)($params['offset'] ?? 0)
		);
	}//end destroyedListing()

	/**
	 * The actor a read-scoped tombstone listing is limited to, or null for an administrator.
	 *
	 * @param bool $scoped Whether the caller is read-scoped (not an administrator).
	 *
	 * @return string|null The caller's uid ('' without a user) when scoped, null otherwise.
	 */
	private function scopedActor(bool $scoped): ?string {
		if ($scoped === false) {
			return null;
		}

		return (string)$this->services->access->userSession->getUser()?->getUID();
	}//end scopedActor()

	/**
	 * The tombstone reader over the audit trail, read-scoped by the deleted-object authorizer.
	 *
	 * @return DestroyedTombstones The reader.
	 */
	private function destroyedTombstones(): DestroyedTombstones {
		return new DestroyedTombstones(
			auditTrailMapper: $this->services->store->auditTrailMapper,
			authorizer: $this->services->access->authorizer
		);
	}//end destroyedTombstones()
}//end class
