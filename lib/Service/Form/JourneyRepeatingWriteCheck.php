<?php

/**
 * The author-time checks of a repeating journey write: `forEach`, `targetBy`, `targets` and `bundle`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCP\IL10N;

/**
 * Judges the shape of a `writes[]` entry that repeats per list item.
 *
 * A write MAY carry `forEach`, a list answer in scope at its step; the run
 * commits it once per item. With `targetBy` (an item field, usually `product`)
 * and `targets` (each value of that field to `{register, schema, typeValue}`)
 * each item goes to its own value's destination. One non-repeating write MAY
 * be the `bundle` the items hang under. The rules and their codes are the ones
 * buildiq's journey designer applies before it saves (buildiq
 * `JourneyWritesCheck`, forms-multi-product-request), so a journey the designer
 * accepts is not refused here for its shape, and one written by hand is judged
 * the same way. Whether each target schema has the mapped properties is the
 * destination validator's, asked per target by JourneyAuthoringValidator.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
 */
final class JourneyRepeatingWriteCheck {

	/**
	 * `forEach` is not a non-empty name.
	 */
	public const FOREACH_INVALID = 'write-foreach-invalid';

	/**
	 * `forEach` names no list answer in scope at the step.
	 */
	public const FOREACH_NOT_A_LIST = 'write-foreach-not-a-list';

	/**
	 * `targets` or `targetBy` on a write that does not repeat.
	 */
	public const TARGETS_WITHOUT_FOREACH = 'write-targets-without-foreach';

	/**
	 * `targets` without the item field that picks one.
	 */
	public const TARGET_BY_MISSING = 'write-target-by-missing';

	/**
	 * A target without a register and a schema.
	 */
	public const TARGET_INVALID = 'write-target-invalid';

	/**
	 * A value the list can hold has no target.
	 */
	public const TARGET_MISSING = 'write-target-missing';

	/**
	 * A bundle that repeats.
	 */
	public const BUNDLE_REPEATS = 'write-bundle-repeats';

	/**
	 * More than one bundle in a step.
	 */
	public const BUNDLE_TWICE = 'write-bundle-twice';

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
	 * Every problem with the repeating keys of one step's writes.
	 *
	 * @param list<array<string, mixed>> $writes The step's writes, in declared order.
	 * @param JourneyStepContext         $step   The step id, and the journey for the fields in scope.
	 *
	 * @return list<array<string, mixed>> The findings (step, write, property, code, message, product?); empty when well-formed.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function findings(array $writes, JourneyStepContext $step): array {
		$findings = [];
		$bundles  = 0;
		foreach (array_values($writes) as $index => $write) {
			if (($write['bundle'] ?? false) === true) {
				$bundles++;
			}

			$name  = $this->nameOf(write: $write, index: $index);
			$found = array_merge($this->writeFindings(write: $write, step: $step), $this->bundleFindings(write: $write, bundles: $bundles));
			foreach ($found as $finding) {
				$findings[] = array_merge(['step' => $step->stepId, 'write' => $name, 'property' => ''], $finding);
			}
		}

		return $findings;
	}//end findings()

	/**
	 * A write's name within its step: its `as`, else `write<index>`, as FormSubmitService names it.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param int                  $index Its position in the step.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function nameOf(array $write, int $index): string {
		$name = trim((string)($write['as'] ?? ''));
		if ($name === '') {
			return 'write' . $index;
		}

		return $name;
	}//end nameOf()

	/**
	 * A repeating write's targets: each value of its `targetBy` field to `{register, schema, typeValue}`.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return array<string, array<string, mixed>> Value => target; empty for a write with one destination.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function targetsOf(array $write): array {
		$targets = ($write['targets'] ?? null);
		if (is_array($targets) === false || $targets === [] || array_is_list($targets) === true) {
			return [];
		}

		return self::targetMap(targets: $targets);
	}//end targetsOf()

	/**
	 * The targets keyed by their value as text, a target that is no array read as none.
	 *
	 * @param array<mixed> $targets The targets, keyed by value.
	 *
	 * @return array<string, array<mixed>> The targets.
	 */
	private static function targetMap(array $targets): array {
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
	 * Whether a write repeats: it names a list answer in `forEach`.
	 *
	 * @param array<string, mixed> $write The write.
	 *
	 * @return bool True when `forEach` is a non-empty name.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function repeats(array $write): bool {
		$forEach = ($write['forEach'] ?? null);

		return is_string($forEach) === true && trim($forEach) !== '';
	}//end repeats()

	/**
	 * The findings of one write, its bundle aside.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step it is declared in, and its journey.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function writeFindings(array $write, JourneyStepContext $step): array {
		$repeats = $this->repeats(write: $write);
		$list    = $this->repeatedList(write: $write, step: $step);

		return array_merge(
			$this->forEachFindings(write: $write, step: $step),
			$this->targetsWithoutForEachFindings(write: $write, repeats: $repeats),
			$this->targetByMissingFindings(write: $write),
			$this->invalidTargetFindings(write: $write),
			$this->missingTargetFindings(write: $write, list: $list)
		);
	}//end writeFindings()

	/**
	 * The list answer a repeating write repeats over, or null when it does not repeat or names no list in scope.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step it is declared in, and its journey.
	 *
	 * @return JourneyListField|null The list.
	 */
	private function repeatedList(array $write, JourneyStepContext $step): ?JourneyListField {
		if ($this->repeats(write: $write) === false) {
			return null;
		}

		$declaration = $step->journey->fieldDeclarationInScope(stepId: $step->stepId, name: trim((string)$write['forEach']));

		return $this->listOf(declaration: $declaration);
	}//end repeatedList()

	/**
	 * A `forEach` that is not a non-empty name, or that names no list answer in scope.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step it is declared in, and its journey.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function forEachFindings(array $write, JourneyStepContext $step): array {
		if (array_key_exists('forEach', $write) === false) {
			return [];
		}

		if ($this->repeats(write: $write) === false) {
			return [$this->finding(code: self::FOREACH_INVALID, message: $this->l10n->t('A repeating write has to name the list answer it repeats over.'))];
		}

		if ($this->repeatedList(write: $write, step: $step) !== null) {
			return [];
		}

		return [$this->finding(code: self::FOREACH_NOT_A_LIST, message: $this->notAListMessage(write: $write, step: $step))];
	}//end forEachFindings()

	/**
	 * The message for a `forEach` that names no list answer in scope.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step it is declared in.
	 *
	 * @return string The translated message.
	 */
	private function notAListMessage(array $write, JourneyStepContext $step): string {
		return $this->l10n->t(
			'A write of step %1$s repeats over %2$s, which is not a list answer of this step or an earlier one.',
			[$step->stepId, trim((string)$write['forEach'])]
		);
	}//end notAListMessage()

	/**
	 * The list answer a declaration describes, or null when it is undeclared, a bare name, or not a list.
	 *
	 * @param array<string, mixed>|string|null $declaration The declaration as written.
	 *
	 * @return JourneyListField|null The list.
	 */
	private function listOf(array|string|null $declaration): ?JourneyListField {
		if (is_array($declaration) === false) {
			return null;
		}

		$list = new JourneyListField(declaration: $declaration);
		if ($list->holdsItems() === false) {
			return null;
		}

		return $list;
	}//end listOf()

	/**
	 * `targets` or `targetBy` on a write that does not repeat.
	 *
	 * @param array<string, mixed> $write   The write.
	 * @param bool                 $repeats Whether it repeats.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function targetsWithoutForEachFindings(array $write, bool $repeats): array {
		if ($repeats === true || (array_key_exists('targets', $write) === false && array_key_exists('targetBy', $write) === false)) {
			return [];
		}

		return [
			$this->finding(
				code: self::TARGETS_WITHOUT_FOREACH,
				message: $this->l10n->t('Only a write that repeats over a list can send each item to its own target.')
			),
		];
	}//end targetsWithoutForEachFindings()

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

		return [$this->finding(code: self::TARGET_BY_MISSING, message: $this->l10n->t('Name the item field that picks the target, usually the product.'))];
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
				$findings[] = $this->aboutProduct(
					finding: $this->finding(
						code: self::TARGET_INVALID,
						message: $this->l10n->t('%s: the target needs a register and a schema.', [$value])
					),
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

		// Compared as text, as the targets' keys are read: the value "1" matches the key 1.
		$missing = array_diff($list->valuesOf(itemField: $targetBy), array_keys($this->targetsOf(write: $write)));

		return array_values(
			array_map(fn (string $value): array => $this->missingTargetFinding(value: $value, targetBy: $targetBy), $missing)
		);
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
		return $this->aboutProduct(
			finding: $this->finding(
				code: self::TARGET_MISSING,
				message: $this->l10n->t('%1$s can be chosen for %2$s, but the write has no target for it.', [$value, $targetBy])
			),
			product: $value
		);
	}//end missingTargetFinding()

	/**
	 * The findings of a write's `bundle`.
	 *
	 * @param array<string, mixed> $write   The write.
	 * @param int                  $bundles How many bundles the step declared up to and including this write.
	 *
	 * @return list<array<string, string>> The findings.
	 */
	private function bundleFindings(array $write, int $bundles): array {
		if (($write['bundle'] ?? false) !== true) {
			return [];
		}

		$findings = [];
		if ($this->repeats(write: $write) === true) {
			$findings[] = $this->finding(code: self::BUNDLE_REPEATS, message: $this->l10n->t('A bundle is written once; it cannot repeat over a list.'));
		}

		if ($bundles > 1) {
			$findings[] = $this->finding(code: self::BUNDLE_TWICE, message: $this->l10n->t('A step has at most one bundle.'));
		}

		return $findings;
	}//end bundleFindings()

	/**
	 * One finding.
	 *
	 * @param string $code    The code.
	 * @param string $message What the author reads.
	 *
	 * @return array<string, string> The finding: code and message.
	 */
	private function finding(string $code, string $message): array {
		return ['code' => $code, 'message' => $message];
	}//end finding()

	/**
	 * A finding that is about one target value.
	 *
	 * @param array<string, string> $finding The finding.
	 * @param string                $product The target value it is about.
	 *
	 * @return array<string, string> The finding with the product added.
	 */
	private function aboutProduct(array $finding, string $product): array {
		return ($finding + ['product' => $product]);
	}//end aboutProduct()
}//end class
