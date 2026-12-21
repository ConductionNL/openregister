<?php

/**
 * The reserved values and patterns of one generated-identifier declaration.
 *
 * Split off {@see GeneratedIdentifierDeclaration}: a reserved entry written
 * between slashes (`/-0666$/`) is a pattern, any other entry one exact value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Values no sequence may issue: refused at parse time when unusable, matched at issue time.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class ReservedIdentifiers {

	/**
	 * The reserved values and patterns.
	 *
	 * @var array<int, string>
	 */
	private readonly array $entries;

	/**
	 * Read the reserved entries of an annotation.
	 *
	 * @param mixed  $reserved The annotation's `reserved` value; an empty list when absent.
	 * @param string $path     The property path, for the refusal.
	 *
	 * @throws GeneratedIdentifierException When they are not a list of non-empty strings or a pattern does not compile.
	 */
	public function __construct(mixed $reserved, string $path) {
		if (is_array($reserved) === false || array_is_list($reserved) === false) {
			$message = '%s.reserved at \'%s\' must be a list of values or /patterns/.';
			throw new GeneratedIdentifierException(sprintf($message, GeneratedIdentifierDeclaration::ANNOTATION, $path), path: $path);
		}

		foreach ($reserved as $entry) {
			self::assertEntry(entry: $entry, path: $path);
		}

		$this->entries = $reserved;
	}//end __construct()

	/**
	 * Whether a value is reserved exactly, or matches a reserved pattern.
	 *
	 * @param string $value A rendered identifier.
	 *
	 * @return bool True when the value must be skipped.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function matches(string $value): bool {
		foreach ($this->entries as $entry) {
			if (self::isPattern(entry: $entry) === true && preg_match($entry, $value) === 1) {
				return true;
			}

			if ($entry === $value) {
				return true;
			}
		}

		return false;
	}//end matches()

	/**
	 * Refuse one reserved entry that is empty, not a string, or a pattern that does not compile.
	 *
	 * @param mixed  $entry The entry.
	 * @param string $path  The property path.
	 *
	 * @return void
	 *
	 * @throws GeneratedIdentifierException When the entry is unusable.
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
	 * @return bool
	 */
	private static function isPattern(string $entry): bool {
		return strlen($entry) >= 3 && str_starts_with($entry, '/') === true && str_ends_with($entry, '/') === true;
	}//end isPattern()
}//end class
