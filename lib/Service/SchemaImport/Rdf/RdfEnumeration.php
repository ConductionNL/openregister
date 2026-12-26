<?php

/**
 * OpenRegister Schema Import — lists the members of a schema.org enumeration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Rdf;
use EasyRdf\Resource;

/**
 * A class that descends from `schema:Enumeration` (http or https, through rdfs:subClassOf,
 * at most ten levels up) is an enumeration; its members are the subjects typed with it.
 * A property whose range is such a class becomes a string with `enum` of the member IRIs.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
 */
class RdfEnumeration {

	/**
	 * The enumeration roots.
	 *
	 * @var array<int, string>
	 */
	private const ROOTS = ['http://schema.org/Enumeration', 'https://schema.org/Enumeration'];

	/**
	 * The member IRIs of an enumeration class, sorted, or null when the class is not one.
	 *
	 * @param Resource $class The range class.
	 *
	 * @return array<int, string>|null The members.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	public function members(Resource $class): ?array {
		if ($this->descendsFromEnumeration(class: $class) === false) {
			return null;
		}

		$members = [];
		foreach ($class->getGraph()->allOfType((string) $class->getUri()) as $member) {
			if ($member->isBNode() === false) {
				$members[] = (string) $member->getUri();
			}
		}

		sort($members);
		return $members;
	}//end members()

	/**
	 * Whether a class reaches schema:Enumeration through rdfs:subClassOf (breadth first, ten levels).
	 *
	 * @param Resource $class The class.
	 *
	 * @return bool True for an enumeration.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
	 */
	private function descendsFromEnumeration(Resource $class): bool {
		$level = [$class];
		for ($depth = 0; $depth < 10 && $level !== []; $depth++) {
			$next = [];
			foreach ($level as $node) {
				$parents = $node->allResources('rdfs:subClassOf');
				if (array_intersect(array_map('strval', $parents), self::ROOTS) !== []) {
					return true;
				}

				$next = array_merge($next, $parents);
			}

			$level = $next;
		}

		return false;
	}//end descendsFromEnumeration()

}//end class
