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
	public static function faults(array $block): array {
		$messages = [];
		if (array_key_exists('logReads', $block) === true && is_bool($block['logReads']) === false) {
			$messages[] = 'logReads must be true or false.';
		}

		$entries = ['annotation' => $block];
		if (is_array($block['activities'] ?? null) === true) {
			foreach ($block['activities'] as $index => $entry) {
				$entries['activities[' . $index . ']'] = $entry;
			}
		}

		foreach ($entries as $path => $entry) {
			foreach (['rechtsgrond', 'legalBasis'] as $field) {
				$basis = null;
				if (is_array($entry) === true) {
					$basis = ($entry[$field] ?? null);
				}

				if ($basis === null || $basis === '') {
					continue;
				}

				if (is_string($basis) === true) {
					$basis = str_replace('-', '_', strtolower($basis));
				}

				if (in_array(needle: $basis, haystack: self::LEGAL_BASES, strict: true) === false) {
					$messages[] = $path . '.' . $field . ' must be one of ' . implode(', ', self::LEGAL_BASES) . '.';
				}
			}
		}

		return $messages;
	}//end faults()
}//end class
