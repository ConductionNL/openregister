<?php

/**
 * FileVerbCheck: one question whether a file verb lets the caller through on an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;

/**
 * The object, the schema that carries its rule, and the file verb asked about.
 *
 * Built and read by ObjectFileAccess only.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileVerbCheck {

	/**
	 * Constructor.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 * @param string       $verb   The file verb.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly ObjectEntity $object,
		public readonly string $verb,
	) {
	}//end __construct()

	/**
	 * Whether the resolved or the declared authorization block names a file verb.
	 *
	 * A block opts its schema into the file-verb regime by naming one of the
	 * file verbs, directly or through its matrix.
	 *
	 * @param mixed $authorization The resolved authorization block.
	 * @param mixed $declared      The declared authorization block.
	 *
	 * @return bool True when either block names a file verb.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function namedIn(mixed $authorization, mixed $declared): bool {
		return self::blockNamesFileVerbs(block: $authorization) === true
			|| self::blockNamesFileVerbs(block: $declared) === true
			|| self::matrixNamesFileVerbs(block: $declared) === true;
	}//end namedIn()

	/**
	 * Whether an authorization block names a file verb as one of its actions.
	 *
	 * @param mixed $block The block.
	 *
	 * @return bool
	 */
	private static function blockNamesFileVerbs(mixed $block): bool {
		return is_array($block) === true
			&& array_intersect(ObjectFileAccessInterface::FILE_VERBS, array_keys($block)) !== [];
	}//end blockNamesFileVerbs()

	/**
	 * Whether a block's declared matrix opts into file verbs: an explicit
	 * `fileVerbs: true`, or any declared row (expired or not) naming one.
	 *
	 * @param mixed $block The declared block.
	 *
	 * @return bool
	 */
	private static function matrixNamesFileVerbs(mixed $block): bool {
		if (is_array($block) === false) {
			return false;
		}

		$matrix = ($block[ObjectAccessInterface::MATRIX_KEY] ?? null);
		if (is_array($matrix) === false) {
			return false;
		}

		$declared = self::fileVerbsDeclared(matrix: $matrix);
		if ($declared !== null) {
			return $declared;
		}

		return self::rowsNameFileVerbs(rows: ($matrix['rows'] ?? []));
	}//end matrixNamesFileVerbs()

	/**
	 * What the matrix itself declares about the file regime, or null to ask its rows.
	 *
	 * A provider's rows may carry file verbs, and a provider that fails
	 * answers nothing: a `rowsFrom` matrix is therefore in the file regime
	 * unless the schema opts out with `fileVerbs: false`. Any other value of
	 * `fileVerbs` (true, "true", 1: the validator refuses the non-booleans)
	 * opts in. Fail closed: a doubt is no file access.
	 *
	 * @param array<string, mixed> $matrix The declared matrix.
	 *
	 * @return bool|null True when in the regime; null when the rows decide.
	 */
	private static function fileVerbsDeclared(array $matrix): ?bool {
		if (array_key_exists(ObjectFileAccessInterface::MATRIX_FILE_VERBS, $matrix) === true) {
			if ($matrix[ObjectFileAccessInterface::MATRIX_FILE_VERBS] !== false) {
				return true;
			}

			return null;
		}

		if (is_string($matrix[ObjectAccessInterface::MATRIX_ROWS_FROM_KEY] ?? null) === true) {
			return true;
		}

		return null;
	}//end fileVerbsDeclared()

	/**
	 * Whether any declared row (expired or not) names a file verb.
	 *
	 * @param mixed $rows The declared rows.
	 *
	 * @return bool
	 */
	private static function rowsNameFileVerbs(mixed $rows): bool {
		if (is_array($rows) === false) {
			return false;
		}

		foreach ($rows as $row) {
			if (self::rowNamesFileVerbs(row: $row) === true) {
				return true;
			}
		}

		return false;
	}//end rowsNameFileVerbs()

	/**
	 * Whether one declared row names a file verb in its actions.
	 *
	 * @param mixed $row The declared row.
	 *
	 * @return bool
	 */
	private static function rowNamesFileVerbs(mixed $row): bool {
		$actions = [];
		if (is_array($row) === true) {
			$actions = ($row['actions'] ?? []);
		}

		return is_array($actions) === true && array_intersect(ObjectFileAccessInterface::FILE_VERBS, $actions) !== [];
	}//end rowNamesFileVerbs()
}//end class
