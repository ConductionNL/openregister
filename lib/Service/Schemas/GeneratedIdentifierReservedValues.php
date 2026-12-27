<?php

/**
 * GeneratedIdentifierReservedValues: the `reserved` list of a generated identifier.
 *
 * Reads and checks the reserved entries of an `x-openregister-generated`
 * block, and answers whether a value is reserved. An entry written between
 * slashes (`/-0666$/`) is a pattern; any other entry is one exact value.
 * Split out of GeneratedIdentifierDeclaration, which keeps the list it reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Reading and matching reserved generated-identifier values.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class GeneratedIdentifierReservedValues {

	/**
	 * The reserved entries of an annotation, refused when they are not a list of non-empty strings or a pattern does not compile.
	 *
	 * @param array<string, mixed> $raw  The annotation block.
	 * @param string               $path The property's path, for the error message.
	 *
	 * @throws GeneratedIdentifierException When the list or one of its entries is malformed.
	 *
	 * @return array<int, string> The reserved entries, empty when none are declared.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public static function of(array $raw, string $path): array {
		$reserved = ($raw['reserved'] ?? []);
		if (is_array($reserved) === false || array_is_list($reserved) === false) {
			$message = sprintf('%s.reserved at \'%s\' must be a list of values or /patterns/.', GeneratedIdentifierDeclaration::ANNOTATION, $path);
			throw new GeneratedIdentifierException($message, path: $path);
		}

		foreach ($reserved as $entry) {
			self::assertEntry(entry: $entry, path: $path);
		}

		return $reserved;
	}//end of()

	/**
	 * Whether no sequence may issue this value: it is reserved exactly, or matches a reserved pattern.
	 *
	 * @param array<int, string> $reserved The reserved entries, as {@see self::of()} read them.
	 * @param string             $value    The candidate value.
	 *
	 * @return bool True when the value is reserved.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public static function contains(array $reserved, string $value): bool {
		foreach ($reserved as $entry) {
			if (self::isPattern(entry: $entry) === true && preg_match($entry, $value) === 1) {
				return true;
			}

			if ($entry === $value) {
				return true;
			}
		}

		return false;
	}//end contains()

	/**
	 * Refuse one reserved entry that is empty, not a string, or a pattern that does not compile.
	 *
	 * @param mixed  $entry The entry.
	 * @param string $path  The property's path, for the error message.
	 *
	 * @throws GeneratedIdentifierException When the entry is refused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) An invalid pattern answers false; @ silences its warning.
	 */
	private static function assertEntry(mixed $entry, string $path): void {
		if (is_string($entry) === false || $entry === '') {
			$message = '%s.reserved at \'%s\' holds an entry that is not a non-empty string.';
			throw new GeneratedIdentifierException(sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $path), path: $path);
		}

		// The @ keeps a broken pattern from raising a warning; its false return is the refusal.
		if (self::isPattern(entry: $entry) === true && @preg_match($entry, '') === false) {
			$message = '%s.reserved at \'%s\' holds \'%s\', which is not a valid pattern.';
			throw new GeneratedIdentifierException(sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $path, $entry), path: $path);
		}
	}//end assertEntry()

	/**
	 * Whether a reserved entry is a pattern: written between slashes, at least three characters.
	 *
	 * @param string $entry The entry.
	 *
	 * @return bool True for a pattern.
	 */
	private static function isPattern(string $entry): bool {
		return strlen($entry) >= 3 && str_starts_with($entry, '/') === true && str_ends_with($entry, '/') === true;
	}//end isPattern()
}//end class
