<?php

/**
 * OpenRegister relations timeline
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

/**
 * Flattens an object's grouped relations into one timeline, newest first.
 *
 * @spec openspec/changes/retrofit-2026-05-24-data-integrity-relations/tasks.md#task-3
 */
final class RelationsTimeline {
	/**
	 * Map of relation group keys (as returned by the relations aggregation) to
	 * the singular per-item type label used in timeline view.
	 *
	 * Replaces a naive `rtrim($type, 's')` singularisation that silently
	 * mangled any type whose singular form happens to end in 's' (e.g. an
	 * `addresses`/`address` pair, or a singular key like `deck` that would
	 * be untouched today but is one rename away from becoming `decks`).
	 *
	 * @var array<string, string>
	 */
	private const TIMELINE_TYPE_MAP = [
		'notes' => 'note',
		'tasks' => 'task',
		'emails' => 'email',
		'events' => 'event',
		'contacts' => 'contact',
		'deck' => 'deck',
	];

	/**
	 * Build a timeline view from grouped relations.
	 *
	 * @param array $relations Grouped relations.
	 *
	 * @return array Flat sorted timeline items.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-data-integrity-relations/tasks.md#task-3
	 */
	public function build(array $relations): array {
		$timeline = [];

		foreach ($relations as $type => $data) {
			if (isset($data['results']) === false) {
				continue;
			}

			$singularType = (self::TIMELINE_TYPE_MAP[$type] ?? $type);
			foreach ($data['results'] as $item) {
				$item['type'] = $singularType;
				$item['_sortDate'] = self::sortDate(item: $item);
				$timeline[] = $item;
			}
		}

		return self::newestFirst(timeline: $timeline);
	}//end build()

	/**
	 * The date a timeline item sorts on, whichever field its type carries it in.
	 *
	 * @param array<string, mixed> $item The item.
	 *
	 * @return mixed The date, or null when it carries none.
	 */
	private static function sortDate(array $item): mixed {
		$rawDate = ($item['date'] ?? $item['linkedAt'] ?? null);
		$rawDate = ($rawDate ?? $item['createdAt'] ?? $item['dtstart'] ?? null);

		return ($rawDate ?? $item['created'] ?? null);
	}//end sortDate()

	/**
	 * Timeline items sorted by date descending, without their sort key.
	 *
	 * @param array<int, array<string, mixed>> $timeline The items, each with `_sortDate`.
	 *
	 * @return array<int, array<string, mixed>> The sorted items.
	 */
	private static function newestFirst(array $timeline): array {
		usort(
			$timeline,
			static function (array $a, array $b): int {
				return strcmp($b['_sortDate'] ?? '', $a['_sortDate'] ?? '');
			}
		);

		foreach ($timeline as $index => $item) {
			unset($item['_sortDate']);
			$timeline[$index] = $item;
		}

		return $timeline;
	}//end newestFirst()
}//end class
