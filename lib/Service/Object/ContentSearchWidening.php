<?php

/**
 * OpenRegister ContentSearchWidening
 *
 * One request to widen a metadata page with chunk-body-text matches.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The search query, the metadata page it produced and the caller's organisation.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ContentSearchWidening {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>    $query         The original search query (`_search` and register/schema scope).
	 * @param MetadataArmPage         $page          The page the metadata arm served.
	 * @param string|null             $activeOrgUuid The caller's active organisation, forwarded to the overlap probe.
	 * @param array<int, string>|null $ids           The ids or uuids the search is restricted to (a selection or a
	 *                                               history predicate), or null for no restriction.
	 * @param array<int, array<int, string>> $termGroups The search term as the dictionary expanded it, one
	 *                                               group of alternatives per word (#4038); empty when it
	 *                                               was not expanded.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly array $query,
		public readonly MetadataArmPage $page,
		public readonly ?string $activeOrgUuid=null,
		public readonly ?array $ids=null,
		public readonly array $termGroups=[],
	) {
	}//end __construct()

	/**
	 * The `_search` term, or null when the query carries none or an empty one.
	 *
	 * @return string|null The search term.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function searchTerm(): ?string {
		$term = ($this->query['_search'] ?? null);
		if (is_string($term) === false || trim($term) === '') {
			return null;
		}

		return $term;
	}//end searchTerm()

	/**
	 * Whether an object may be answered under the id restriction: always without one.
	 *
	 * @param ObjectEntity $object The chunk owner.
	 *
	 * @return bool True when the restriction names its uuid or id, or there is none.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function allowsId(ObjectEntity $object): bool {
		if ($this->ids === null) {
			return true;
		}

		$names = array_map('strval', $this->ids);

		return in_array((string)$object->getUuid(), $names, true) === true
			|| in_array((string)$object->getId(), $names, true) === true;
	}//end allowsId()
}//end class
