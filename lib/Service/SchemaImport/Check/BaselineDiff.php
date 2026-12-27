<?php

/**
 * OpenRegister Schema Import — BaselineDiff.
 *
 * Whether a fresh mapping differs from the properties a schema was imported with.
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
 * Compares a fresh mapping with importSource.baseline, limited to the properties the user included.
 * Key order does not count; a property definition that changed in any value does.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
final class BaselineDiff {

	/**
	 * Whether the fresh properties differ from the baseline.
	 *
	 * @param array<string, mixed> $fresh        The freshly mapped properties.
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 *
	 * @return bool True when an update is available.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function differs(array $fresh, array $importSource): bool {
		$include  = array_flip(array_map('strval', (array) ($importSource['include'] ?? [])));
		$baseline = (array) ($importSource['baseline'] ?? []);
		if ($include !== []) {
			$fresh    = array_intersect_key($fresh, $include);
			$baseline = array_intersect_key($baseline, $include);
		}

		return $this->canonical(value: $fresh) !== $this->canonical(value: $baseline);
	}//end differs()

	/**
	 * The value with every map sorted by key, lists left in order.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The canonical value.
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		$value = array_map(fn (mixed $item): mixed => $this->canonical(value: $item), $value);
		if (array_is_list($value) === false) {
			ksort($value);
		}

		return $value;
	}//end canonical()

}//end class
