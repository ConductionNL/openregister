<?php

/**
 * OpenRegister Schema Import — finds the local definition a JSON pointer names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

/**
 * Looks up #/$defs/X, #/definitions/X and #/components/schemas/X in a document.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class RefPointer {

	/**
	 * The JSON pointer prefixes of local definitions, with the path each one walks.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const PREFIXES = [
		'#/$defs/' => ['$defs'],
		'#/definitions/' => ['definitions'],
		'#/components/schemas/' => ['components', 'schemas'],
	];

	/**
	 * The definition a local reference names, or null.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param string               $ref      The local reference.
	 *
	 * @return array<string, mixed>|null The definition.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	public function find(array $document, string $ref): ?array {
		foreach (self::PREFIXES as $prefix => $path) {
			if (str_starts_with($ref, $prefix) === true) {
				$found = $this->walk(document: $document, path: $path)[rawurldecode(substr($ref, strlen($prefix)))] ?? null;
				return $this->asDefinition(found: $found);
			}
		}

		return null;
	}//end find()

	/**
	 * Walk a key path into the document.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param array<int, string>   $path     The keys.
	 *
	 * @return array<string, mixed> The map at the end of the path, empty when absent.
	 */
	private function walk(array $document, array $path): array {
		$scope = $document;
		foreach ($path as $key) {
			$scope = (array) ($scope[$key] ?? []);
		}

		return $scope;
	}//end walk()

	/**
	 * A found value as a definition, or null when it is not a map.
	 *
	 * @param mixed $found The value.
	 *
	 * @return array<string, mixed>|null The definition.
	 */
	private function asDefinition(mixed $found): ?array {
		if (is_array($found) === true) {
			return $found;
		}

		return null;
	}//end asDefinition()

}//end class
