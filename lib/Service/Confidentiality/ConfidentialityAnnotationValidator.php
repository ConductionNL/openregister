<?php

/**
 * ConfidentialityAnnotationValidator: finds what is wrong with a confidentiality block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Confidentiality;

use OCA\OpenRegister\Db\Schema;

/**
 * Finds the faults in an `x-openregister-confidentiality` block.
 *
 * A block with faults is not ignored: ConfidentialityRule treats it as fail
 * closed, so every object carrying a tier is hidden until the block is fixed.
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
 */
final class ConfidentialityAnnotationValidator {

	/**
	 * The schema configuration key holding the block.
	 */
	public const ANNOTATION = Schema::CONFIDENTIALITY_ANNOTATION;

	/**
	 * The property entries a block must name; the ground and release entries are optional.
	 *
	 * @var list<string>
	 */
	private const REQUIRED_PROPERTY_KEYS = ['tierProperty'];

	/**
	 * The faults in a block, empty when it can be honoured.
	 *
	 * @param mixed                $block      The block as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
	 */
	public function validate(mixed $block, array $properties): array {
		if (is_array($block) === false) {
			return ['must be an object with tiers, tierProperty and clearance'];
		}

		$fields = new ConfidentialityFields(block: $block, properties: $properties);
		$errors = array_merge(
			$this->tierErrors(tiers: ($block['tiers'] ?? null)),
			$this->propertyErrors(fields: $fields, key: 'tierProperty')
		);
		if ($errors !== []) {
			return $errors;
		}

		return array_merge(
			$this->clearanceErrors(block: $block),
			$this->propertyErrors(fields: $fields, key: 'groundProperty'),
			$this->releaseErrors(fields: $fields)
		);
	}//end validate()

	/**
	 * A non-empty list of distinct, non-empty string tiers.
	 *
	 * @param mixed $tiers The `tiers` entry.
	 *
	 * @return array<int, string>
	 */
	private function tierErrors(mixed $tiers): array {
		if ($this->isTierList(tiers: $tiers) === false) {
			return ['tiers must list at least one tier, least restrictive first'];
		}

		return array_values(array_unique($this->tierEntryErrors(tiers: $tiers)));
	}//end tierErrors()

	/**
	 * The error of every tier in the list, in order.
	 *
	 * @param array<int, mixed> $tiers The tiers as written.
	 *
	 * @return array<int, string> One message per invalid tier.
	 */
	private function tierEntryErrors(array $tiers): array {
		$errors = [];
		$seen   = [];
		foreach ($tiers as $tier) {
			$error = $this->tierEntryError(tier: $tier, seen: $seen);
			if ($error !== null) {
				$errors[] = $error;
			}

			if (is_string($tier) === true) {
				$seen[$tier] = true;
			}
		}

		return $errors;
	}//end tierEntryErrors()

	/**
	 * Whether the `tiers` entry is a non-empty list.
	 *
	 * @param mixed $tiers The `tiers` entry.
	 *
	 * @return bool True for a non-empty list.
	 */
	private function isTierList(mixed $tiers): bool {
		return is_array($tiers) === true && $tiers !== [] && array_is_list($tiers) === true;
	}//end isTierList()

	/**
	 * The error of one tier: a non-empty string not named before.
	 *
	 * @param mixed               $tier The tier as written.
	 * @param array<string, bool> $seen The tiers named before it.
	 *
	 * @return string|null Null when the tier is valid.
	 */
	private function tierEntryError(mixed $tier, array $seen): ?string {
		if (is_string($tier) === false || trim($tier) === '') {
			return 'tiers must be non-empty strings';
		}

		if (isset($seen[$tier]) === true) {
			return 'tiers names "' . $tier . '" twice';
		}

		return null;
	}//end tierEntryError()

	/**
	 * A property name the schema declares. An entry outside REQUIRED_PROPERTY_KEYS may be left out.
	 *
	 * @param ConfidentialityFields $fields The block and the schema's properties.
	 * @param string                $key    The entry that names the property, also used in the message.
	 *
	 * @return array<int, string>
	 */
	private function propertyErrors(ConfidentialityFields $fields, string $key): array {
		$property = $fields->entry(key: $key);
		if ($property === null && in_array($key, self::REQUIRED_PROPERTY_KEYS, true) === false) {
			return [];
		}

		if ($this->isPropertyName(property: $property) === false) {
			return [$key . ' must name a property'];
		}

		if (array_key_exists($property, $fields->properties) === false) {
			return [$key . ' "' . $property . '" is not a property of this schema'];
		}

		return [];
	}//end propertyErrors()

	/**
	 * Whether a value can be a property name: a non-empty string.
	 *
	 * @param mixed $property The property name as written.
	 *
	 * @return bool True for a non-empty string.
	 */
	private function isPropertyName(mixed $property): bool {
		return is_string($property) === true && $property !== '';
	}//end isPropertyName()

	/**
	 * A clearance map whose keys are tiers and whose values are group names.
	 *
	 * @param array<string, mixed> $block The block, its tiers already valid.
	 *
	 * @return array<int, string>
	 */
	private function clearanceErrors(array $block): array {
		$tiers     = $block['tiers'];
		$clearance = ($block['clearance'] ?? null);
		if ($clearance === null || $clearance === []) {
			return $this->absentClearanceErrors(tiers: $tiers);
		}

		if (is_array($clearance) === false || array_is_list($clearance) === true) {
			return ['clearance must map tiers to group names'];
		}

		return $this->clearanceEntryErrors(clearance: $clearance, tiers: $tiers);
	}//end clearanceErrors()

	/**
	 * The errors of every clearance entry, in the order written.
	 *
	 * @param array<string, mixed> $clearance The clearance map.
	 * @param array<string>        $tiers     The schema's declared tiers.
	 *
	 * @return array<int, string>
	 */
	private function clearanceEntryErrors(array $clearance, array $tiers): array {
		$errors = [];
		foreach ($clearance as $tier => $group) {
			$error = ($this->unknownTierError(tier: (string)$tier, tiers: $tiers) ?? $this->groupError(tier: (string)$tier, group: $group));
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end clearanceEntryErrors()

	/**
	 * The error of a block without clearance: only a single tier needs no group.
	 *
	 * @param array<string> $tiers The schema's declared tiers.
	 *
	 * @return array<int, string>
	 */
	private function absentClearanceErrors(array $tiers): array {
		if (count($tiers) === 1) {
			return [];
		}

		return ['clearance must name the group required for at least one tier'];
	}//end absentClearanceErrors()

	/**
	 * The error of a clearance entry that names a tier the block does not declare.
	 *
	 * @param string        $tier  The tier the entry names.
	 * @param array<string> $tiers The schema's declared tiers.
	 *
	 * @return string|null Null when the tier is declared.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
	 */
	private function unknownTierError(string $tier, array $tiers): ?string {
		if (in_array($tier, $tiers, true) === false) {
			return 'clearance names tier "' . $tier . '", which is not one of tiers';
		}

		return null;
	}//end unknownTierError()

	/**
	 * The error of a clearance entry whose group is not a group name.
	 *
	 * @param string $tier  The tier the entry names.
	 * @param mixed  $group The group as written.
	 *
	 * @return string|null Null when the group is a non-empty string.
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-schemas-must-be-able-to-declare-a-confidentiality-classification-via-x-openregister-confidentiality
	 */
	private function groupError(string $tier, mixed $group): ?string {
		if (is_string($group) === false || trim($group) === '') {
			return 'clearance for tier "' . $tier . '" must be a group name';
		}

		return null;
	}//end groupError()

	/**
	 * A release property the schema declares with format date-time.
	 *
	 * @param ConfidentialityFields $fields The block and the schema's properties.
	 *
	 * @return array<int, string>
	 */
	private function releaseErrors(ConfidentialityFields $fields): array {
		$property = $fields->entry(key: 'releaseAtProperty');
		$errors   = $this->propertyErrors(fields: $fields, key: 'releaseAtProperty');
		if ($errors !== [] || $property === null) {
			return $errors;
		}

		$definition = $fields->properties[$property];
		if (is_array($definition) === false || ($definition['format'] ?? null) !== 'date-time') {
			return ['releaseAtProperty "' . $property . '" must be a property of format date-time'];
		}

		return [];
	}//end releaseErrors()
}//end class
