<?php

/**
 * OpenRegister Schema Import — IncludedProperties.
 *
 * Which upstream properties a schema takes: the names chosen at import plus the ones an update adds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

/**
 * The include list of a provider-imported schema, applied to a fresh mapping.
 *
 * An empty include list takes every property.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class IncludedProperties {

	/**
	 * The names taken; empty takes all.
	 *
	 * @var list<string>
	 */
	public readonly array $names;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 * @param ReimportRequest      $request      The request, for addProperties.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function __construct(array $importSource, ReimportRequest $request) {
		$include = array_values(array_filter((array) ($importSource['include'] ?? []), 'is_string'));
		if ($include !== []) {
			$include = array_values(array_unique(array_merge($include, $request->addProperties)));
		}

		$this->names = $include;
	}//end __construct()

	/**
	 * The properties the schema takes from a fresh mapping.
	 *
	 * @param array<string, mixed> $properties The fresh mapping's properties.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function taken(array $properties): array {
		if ($this->names === []) {
			return $properties;
		}

		return array_intersect_key($properties, array_flip($this->names));
	}//end taken()

	/**
	 * The upstream property names left out.
	 *
	 * @param array<string, mixed> $properties The fresh mapping's properties.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function excluded(array $properties): array {
		return array_values(array_map('strval', array_keys(array_diff_key($properties, $this->taken(properties: $properties)))));
	}//end excluded()

}//end class
