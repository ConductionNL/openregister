<?php

/**
 * OpenRegister ObjectTransientFields
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\ObjectEntity;

/**
 * Merges the transient, render-layer-populated `@self` fields into an object array.
 *
 * None of these fields are persisted on the entity; RenderObject sets them at
 * read time. Each is set by the render layer and left null otherwise, and a
 * null one is omitted rather than written as null, because "not rendered" and
 * "rendered as nothing" are different claims to a client.
 *
 * - relevance: only when a search ran with _fuzzy=true.
 * - urn: RenderObject populates it via UrnService::buildForObject, so a raw
 *   entity that never went through the renderer has none.
 * - translationCompleteness: absent when the schema has no translatable
 *   properties, or the object has not been rendered.
 * - _retention: the effective archival retention decision.
 * - _clocks: both retention clocks, each naming its rule, never flattened
 *   into one date.
 * - registry: the registry subscription state, absent for an object that
 *   never requested one (`registry-subscriptions`, finding B22).
 * - fieldRules: what the object's lifecycle state hides, freezes and demands
 *   for this reader, absent when the schema declares none.
 * - key: the identity values joined in declared order, absent when the schema
 *   declares no identity (`modelling-composite-identity`).
 * - confidentiality: the resolved tier, ground, releaseAt and released, absent
 *   when the schema declares no confidentiality annotation
 *   (`confidentiality-classification-primitive`).
 * - watching, watcherCount: the reader's own follow state and the size of the
 *   audience (`object-watchers`).
 * - unread: whether the reader has seen this object since it last changed
 *   (`object-read-state`). Absent for an anonymous read.
 * - watchNotify: whether the reader's follow notifies them, present only when
 *   they follow (`merge-follow-and-favourites`).
 * - favourite: DEPRECATED, `watching` under its old name for one release, so
 *   a client that still reads the star keeps working.
 * - viewedAt: when the reader last opened this object, on a `_recent=true`
 *   page only (`read-history-on-audit-trail`).
 * - parentHidden: true on a `_roots=true` page for an object whose parent the
 *   reader may not read (`records-tree-view`).
 *
 * This is a map rather than a chain of ifs because the chain grew one branch
 * per feature and ran past the complexity budget.
 *
 * @spec exclude an object plumbing moved out of the entity, not a capability of its own
 */
final class ObjectTransientFields {

	/**
	 * Merge the set transient fields and the tab badges into the object array.
	 *
	 * @param array<string, mixed>     $objectArray  The array built so far.
	 * @param array<string, mixed>     $fields       Transient field values keyed by their name in @self, null when not rendered.
	 * @param array<string, int>|null $unreadCounts The tab badge counts, null or empty when there is nothing to badge.
	 *
	 * @return array<string, mixed> The array with every set transient field merged in.
	 */
	public function merge(array $objectArray, array $fields, ?array $unreadCounts): array {
		return $this->withUnreadCounts(objectArray: $this->withFields(objectArray: $objectArray, fields: $fields), unreadCounts: $unreadCounts);
	}//end merge()

	/**
	 * The array with every transient field that is set.
	 *
	 * @param array<string, mixed> $objectArray The array built so far.
	 * @param array<string, mixed> $fields      Transient field values, null when not rendered.
	 *
	 * @return array<string, mixed> The array with the set fields merged in.
	 */
	private function withFields(array $objectArray, array $fields): array {
		foreach ($fields as $key => $value) {
			if ($value !== null) {
				$objectArray[$key] = $value;
			}
		}

		return $objectArray;
	}//end withFields()

	/**
	 * The array with the tab badges as one map, omitted when there is nothing to badge.
	 *
	 * An empty map and "no badges here" are the same claim.
	 *
	 * @param array<string, mixed>    $objectArray  The array built so far.
	 * @param array<string, int>|null $unreadCounts The tab badge counts.
	 *
	 * @return array<string, mixed> The array, with `unreadCounts` when there is something to show.
	 */
	private function withUnreadCounts(array $objectArray, ?array $unreadCounts): array {
		if ($unreadCounts !== null && $unreadCounts !== []) {
			$objectArray['unreadCounts'] = $unreadCounts;
		}

		return $objectArray;
	}//end withUnreadCounts()
}//end class
