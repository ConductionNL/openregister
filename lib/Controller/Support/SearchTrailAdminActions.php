<?php

/**
 * OpenRegister search trail admin actions
 *
 * The administrator-only actions on the search trails: the export of the
 * filtered trails, and deleting one, several or all of them with the worded
 * outcome. Split out of SearchTrailController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Exports and deletes search trails for an administrator.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
final class SearchTrailAdminActions {
	/**
	 * Request keys that shape the export file, never a column filter.
	 */
	private const EXPORT_KEYS = ['format', 'includeMetadata'];

	/**
	 * Constructor.
	 *
	 * @param SearchTrailServiceInterface $service The search trail service, for the export.
	 * @param SearchTrailRowsInterface    $rows    The search trail rows, for the deletions.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SearchTrailServiceInterface $service,
		private readonly SearchTrailRowsInterface $rows,
	) {
	}//end __construct()

	/**
	 * The export of the filtered search trails in the requested format (CSV by default).
	 *
	 * @param array<string, mixed> $params          The request parameters (filters, search, from, to).
	 * @param mixed                $format          The requested format, as sent.
	 * @param mixed                $includeMetadata Whether to include the metadata columns, as sent.
	 *
	 * @return array<string, mixed> The success flag and the export file.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function exportPayload(array $params, mixed $format, mixed $includeMetadata): array {
		$includeMetadata = filter_var($includeMetadata, FILTER_VALIDATE_BOOLEAN);

		$searchTrails = $this->service->getSearchTrails(config: $this->exportQuery(params: $params));
		$file       = new SearchTrailExportFile();
		$exportData = $file->rows(trails: $searchTrails['results'], includeMetadata: $includeMetadata);

		return ['success' => true, 'data' => $file->of(exportData: $exportData, format: $format)];
	}//end exportPayload()

	/**
	 * The search-trail query of an export: the filters, search and period of the request, unpaged.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The service configuration.
	 */
	private function exportQuery(array $params): array {
		return [
			'filters' => array_diff_key($params['filters'], array_flip(self::EXPORT_KEYS)),
			'search' => $params['search'],
			'from' => $params['from'],
			'to' => $params['to'],
			'limit' => null,
			'offset' => null,
		];
	}//end exportQuery()

	/**
	 * Delete the search trail.
	 *
	 * @param int $id The search trail ID.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 *
	 * @throws DoesNotExistException When the search trail does not exist.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function deletionOutcome(int $id): array {
		$this->rows->delete($this->rows->find($id));

		return ['success' => true, 'message' => 'Search trail deleted'];
	}//end deletionOutcome()

	/**
	 * Delete each named search trail; one that does not exist counts as failed.
	 *
	 * @param array<mixed> $ids The search trail IDs.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function multipleDeletionOutcome(array $ids): array {
		$deleted = 0;
		$failed  = 0;
		foreach ($ids as $id) {
			if ($this->deletedOne(id: $id) === true) {
				$deleted++;
				continue;
			}

			$failed++;
		}

		$message = sprintf('%d search trail(s) deleted, %d failed', $deleted, $failed);
		return ['success' => true, 'results' => ['deleted' => $deleted, 'failed' => $failed, 'message' => $message], 'message' => $message];
	}//end multipleDeletionOutcome()

	/**
	 * Delete one named search trail.
	 *
	 * @param mixed $id The search trail ID as sent.
	 *
	 * @return bool False when the ID is not numeric or names no search trail.
	 */
	private function deletedOne(mixed $id): bool {
		if (is_numeric($id) === false) {
			return false;
		}

		try {
			$this->rows->delete($this->rows->find((int)$id));
			return true;
		} catch (DoesNotExistException $e) {
			return false;
		}
	}//end deletedOne()

	/**
	 * The clear-all outcome.
	 *
	 * @param bool $cleared Whether the mapper cleared any search trails.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function clearAllOutcome(bool $cleared): array {
		if ($cleared === true) {
			return [
				'success' => true,
				'message' => 'All search trails cleared successfully',
				'deleted' => 'All expired search trails have been deleted',
			];
		}

		return ['success' => true, 'message' => 'No expired search trails found to clear', 'deleted' => 0];
	}//end clearAllOutcome()
}//end class
