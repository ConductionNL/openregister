<?php

/**
 * OpenRegister search trail deletions
 *
 * The delete side of SearchTrailController: one search trail, a list of them,
 * or every expired one, each with the outcome the endpoint answers.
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
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Deletes search trails through the mapper and words the outcome.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
 */
final class SearchTrailDeletions {
	/**
	 * Constructor.
	 *
	 * @param SearchTrailRowsInterface $searchTrailMapper The mapper the deletions go through.
	 */
	public function __construct(
		private readonly SearchTrailRowsInterface $searchTrailMapper,
	) {
	}//end __construct()
	/**
	 * Delete the search trail.
	 *
	 * @param int $id The search trail ID.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 *
	 * @throws DoesNotExistException When the search trail does not exist.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function deletionOutcome(int $id): array {
		$this->searchTrailMapper->delete($this->searchTrailMapper->find($id));

		return ['success' => true, 'message' => 'Search trail deleted'];
	}//end deletionOutcome()

	/**
	 * Delete each named search trail; one that does not exist counts as failed.
	 *
	 * @param array<mixed> $ids The search trail IDs.
	 *
	 * @return array<string, mixed> The deletion outcome.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
	 */
	public function multipleDeletionOutcome(array $ids): array {
		$deleted = 0;
		foreach ($ids as $id) {
			$deleted += (int) $this->deletedOne(id: $id);
		}

		$failed  = count($ids) - $deleted;
		$message = sprintf('%d search trail(s) deleted, %d failed', $deleted, $failed);
		return ['success' => true, 'results' => ['deleted' => $deleted, 'failed' => $failed, 'message' => $message], 'message' => $message];
	}//end multipleDeletionOutcome()

	/**
	 * Deletes one search trail of a list.
	 *
	 * @param mixed $id The id as the request named it; not numeric counts as failed.
	 *
	 * @return bool Whether it was deleted; a missing search trail is not.
	 */
	private function deletedOne(mixed $id): bool {
		if (is_numeric($id) === false) {
			return false;
		}

		try {
			$this->searchTrailMapper->delete($this->searchTrailMapper->find((int)$id));
		} catch (DoesNotExistException $e) {
			return false;
		}

		return true;
	}//end deletedOne()

	/**
	 * The clear-all outcome.
	 *
	 * @param bool $cleared Whether the mapper cleared any search trails.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-search-trail-analytics-and-audit-api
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
