<?php

/**
 * The JSON the timeline endpoints answer with for a list of entries.
 *
 * Split out of TimelineEntriesController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Notifications\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Serialises timeline entries into the list response.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class TimelineEntriesJson {

	/**
	 * The list response: the serialised entries, their count, then the list's metadata.
	 *
	 * @param iterable<TimelineEntry> $entries The entries.
	 * @param array<string, mixed>    $meta    The `visibility` and `canManage` of the list.
	 *
	 * @return JSONResponse The entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function listed(iterable $entries, array $meta): JSONResponse {
		$results = $this->serialised(entries: $entries);

		return new JSONResponse(['results' => $results, 'total' => count($results)] + $meta);
	}//end listed()

	/**
	 * The entries as their JSON shape, in order.
	 *
	 * @param iterable<TimelineEntry> $entries The entries.
	 *
	 * @return array<int, mixed> The serialised entries.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-unified-interaction-timeline-api
	 */
	public function serialised(iterable $entries): array {
		$results = [];
		foreach ($entries as $entry) {
			$results[] = $entry->jsonSerialize();
		}

		return $results;
	}//end serialised()

}//end class
