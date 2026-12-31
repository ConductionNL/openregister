<?php

/**
 * Refuses an `x-openregister-processing` declaration that would silently do nothing
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Checks `logReads` and the legal basis of the catalogue entries of a processing annotation.
 *
 * `logReads` is read as `=== true`, so the string "yes" quietly switches read logging off,
 * and a legal basis outside the Art. 6 vocabulary is dropped by the catalogue seeder.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class ProcessingAnnotationValidator {

	/**
	 * The Art. 6 legal bases.
	 *
	 * Core may not reach into Compliance, so this repeats self::LEGAL_BASES;
	 * ProcessingAnnotationValidatorTest fails when the two differ.
	 *
	 * @var array<int, string>
	 */
	public const LEGAL_BASES = [
		'consent',
		'contract',
		'legal_obligation',
		'vital_interests',
		'public_task',
		'legitimate_interest',
	];

	/**
	 * The faults of an annotation block.
	 *
	 * @param array<array-key, mixed> $block The annotation block.
	 *
	 * @return array<int, string> The reasons, none when the block is fine.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function faults(array $block): array {
		$messages = [];
		if (array_key_exists('logReads', $block) === true && is_bool($block['logReads']) === false) {
			$messages[] = 'logReads must be true or false.';
		}

		$entries = ['annotation' => $block];
		foreach ((array)($block['activities'] ?? []) as $index => $entry) {
			$entries['activities[' . $index . ']'] = $entry;
		}

		foreach ($entries as $path => $entry) {
			$messages = array_merge($messages, $this->legalBasisFaults(entry: $entry, path: (string)$path));
		}

		return $messages;
	}//end faults()

	/**
	 * The faults of the legal basis fields of one entry.
	 *
	 * @param mixed  $entry The block or catalogue entry.
	 * @param string $path  Where the entry sits in the annotation.
	 *
	 * @return array<int, string> The reasons.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	private function legalBasisFaults(mixed $entry, string $path): array {
		if (is_array($entry) === false) {
			return [];
		}

		$messages = [];
		foreach (['rechtsgrond', 'legalBasis'] as $field) {
			if ($this->acceptedBasis(basis: ($entry[$field] ?? null)) === false) {
				$messages[] = $path . '.' . $field . ' must be one of ' . implode(', ', self::LEGAL_BASES) . '.';
			}
		}

		return $messages;
	}//end legalBasisFaults()

	/**
	 * Whether a declared legal basis is absent or one of the vocabulary.
	 *
	 * @param mixed $basis The declared value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	private function acceptedBasis(mixed $basis): bool {
		return $basis === null
			|| $basis === ''
			|| in_array(needle: $this->normalised(basis: $basis), haystack: self::LEGAL_BASES, strict: true) === true;
	}//end acceptedBasis()

	/**
	 * A legal basis as the vocabulary writes it: lower case, with underscores for hyphens.
	 *
	 * @param mixed $basis The declared value.
	 *
	 * @return mixed The normalised string, or the value as it was when it is not a string.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	private function normalised(mixed $basis): mixed {
		if (is_string($basis) === true) {
			return str_replace('-', '_', strtolower($basis));
		}

		return $basis;
	}//end normalised()
}//end class
