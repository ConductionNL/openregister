<?php

/**
 * The author-time checks of a repeating journey write's targets: `targetBy` and `targets`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * Judges where the items of a repeating write go: the `targetBy` item field
 * that picks a target, every target having a register and a schema, and every
 * value the list can hold having a target. Kept apart from
 * {@see JourneyRepeatingWriteCheck}, which judges `forEach` and `bundle` and
 * asks this class for the rest; the finding codes stay that class's constants.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final class JourneyWriteTargetFindings {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations, for findings an author reads.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Every problem with a write's `targetBy` and `targets`: a missing item field, a target without a
	 * register or schema, and a value the list can hold that has no target.
	 *
	 * @param array<string, mixed>  $write The write.
	 * @param JourneyListField|null $list  The list it repeats over, when that is one.
	 *
	 * @return list<array<string, string>> The findings.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function findings(array $write, ?JourneyListField $list): array {
		return array_merge(
			$this->targetByMissingFindings(write: $write),
			$this->invalidTargetFindings(write: $write),
			$this->missingTargetFindings(write: $write, list: $list)
		);
	}//end findings()

	/**
	 * A repeating write's targets: each value of its `targetBy` field to `{register, schema, typeValue}`.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return array<string, array<string, mixed>> Value => target; empty for a write with one destination.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function targetsOf(array $write): array {
		$targets = ($write['targets'] ?? null);
		if (is_array($targets) === false || $targets === [] || array_is_list($targets) === true) {
			return [];
		}

		return $this->targetMap(targets: $targets);
	}//end targetsOf()

	/**
	 * The targets keyed by their value as text, a target that is no array read as none.
	 *
	 * @param array<mixed> $targets The targets, keyed by value.
	 *
	 * @return array<string, array<mixed>> The targets.
	 */
	private function targetMap(array $targets): array {
		$out = [];
		foreach ($targets as $value => $target) {
			$out[(string)$value] = [];
			if (is_array($target) === true) {
				$out[(string)$value] = $target;
			}
		}

		return $out;
	}//end targetMap()

	/**
	 * `targets` without the `targetBy` item field that picks one.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function targetByMissingFindings(array $write): array {
		if (array_key_exists('targets', $write) === false || trim((string)($write['targetBy'] ?? '')) !== '') {
			return [];
		}

		return [
			$this->finding(
				code: JourneyRepeatingWriteCheck::TARGET_BY_MISSING,
				message: $this->l10n->t('Name the item field that picks the target, usually the product.')
			),
		];
	}//end targetByMissingFindings()

	/**
	 * A target without a register or a schema, named by its value.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function invalidTargetFindings(array $write): array {
		$findings = [];
		foreach ($this->targetsOf(write: $write) as $value => $target) {
			if (trim((string)($target['register'] ?? '')) === '' || trim((string)($target['schema'] ?? '')) === '') {
				$findings[] = $this->finding(
					code: JourneyRepeatingWriteCheck::TARGET_INVALID,
					message: $this->l10n->t('%s: the target needs a register and a schema.', [$value]),
					product: $value
				);
			}
		}

		return $findings;
	}//end invalidTargetFindings()

	/**
	 * A value the list can hold for the `targetBy` field that has no target, named by the value.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyListField|null $list The list it repeats over, when that is one.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function missingTargetFindings(array $write, ?JourneyListField $list): array {
		$targetBy = trim((string)($write['targetBy'] ?? ''));
		if ($list === null || $targetBy === '' || array_key_exists('targets', $write) === false) {
			return [];
		}

		$targets  = $this->targetsOf(write: $write);
		$findings = [];
		foreach ($list->valuesOf(itemField: $targetBy) as $value) {
			if (array_key_exists($value, $targets) === false) {
				$findings[] = $this->missingTargetFinding(value: $value, targetBy: $targetBy);
			}
		}

		return $findings;
	}//end missingTargetFindings()

	/**
	 * The finding of one value the list can hold that has no target.
	 *
	 * @param string $value    The value.
	 * @param string $targetBy The item field it is a value of.
	 *
	 * @return array<string, string> The finding.
	 */
	private function missingTargetFinding(string $value, string $targetBy): array {
		return $this->finding(
			code: JourneyRepeatingWriteCheck::TARGET_MISSING,
			message: $this->l10n->t('%1$s can be chosen for %2$s, but the write has no target for it.', [$value, $targetBy]),
			product: $value
		);
	}//end missingTargetFinding()

	/**
	 * One finding.
	 *
	 * @param string      $code    The code.
	 * @param string      $message What the author reads.
	 * @param string|null $product The target value it is about, when it is about one.
	 *
	 * @return array<string, string> The finding: code, message and product when given.
	 */
	private function finding(string $code, string $message, ?string $product=null): array {
		$finding = ['code' => $code, 'message' => $message];
		if ($product !== null) {
			$finding['product'] = $product;
		}

		return $finding;
	}//end finding()
}//end class
