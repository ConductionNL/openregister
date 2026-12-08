<?php

/**
 * JourneyDefinition: a stored journey's steps, branching, writes and access, read from its body.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * An ordered list of steps, each `{ id, type, fields?, next?, writes? }`, and the journey's access.
 *
 * A step declares the answers it collects in `fields` (names, or field
 * objects carrying `field`, `key` or `name`) and through the `field` of each
 * `writes[].mapping.fields[]` entry. A `next` rule is `{ when?, step }`: the
 * first rule whose `when` (a `visibleWhen` condition) holds names the next
 * step; a rule without `when` always holds; with no rule holding the next
 * declared step follows.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
final class JourneyDefinition {

	/**
	 * The step types a journey accepts.
	 *
	 * A `payment` step (ADR-085 Decision 8) hands the object an earlier step
	 * wrote to the app that owns the money; its outcome is that app's, so the
	 * step asks for no fields and writes nothing of its own.
	 *
	 * @var list<string>
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public const STEP_TYPES = ['form', 'review', 'confirmation', 'payment'];

	/**
	 * The gates a `payment` step accepts: `required` holds the run until the
	 * provider reports the fee settled, `optional` lets the filer continue.
	 *
	 * @var list<string>
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public const PAYMENT_GATES = ['required', 'optional'];

	/**
	 * The keys a `payment` step must not carry: the amount is the provider's
	 * published fee schedule, never the journey's.
	 *
	 * @var list<string>
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public const PAYMENT_AMOUNT_KEYS = ['amount', 'currency', 'fee', 'price'];

	/**
	 * The access values a journey accepts.
	 *
	 * @var list<string>
	 */
	public const ACCESS = ['anonymous', 'authenticated', 'minTrust'];

	/**
	 * The prefix a repeating write's mapping reads an item's own field with: `item.<key>`.
	 *
	 * @var string
	 */
	public const ITEM_PREFIX = 'item.';

	/**
	 * The steps, keyed by id, in declared order.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $steps = [];

	/**
	 * Read a journey body.
	 *
	 * @param string               $id   The journey object's uuid.
	 * @param array<string, mixed> $body The journey object's body.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function __construct(
		public readonly string $id,
		public readonly array $body,
	) {
		foreach ((array)($body['steps'] ?? []) as $step) {
			if (is_array($step) === false) {
				continue;
			}

			$stepId = $step['id'] ?? null;
			if (is_string($stepId) === true && $stepId !== '' && isset($this->steps[$stepId]) === false) {
				$this->steps[$stepId] = $step;
			}
		}
	}//end __construct()

	/**
	 * The declared access, or null when absent or not one of the accepted values.
	 *
	 * Access is never inferred: a caller treats null as closed.
	 *
	 * @return string|null anonymous, authenticated, minTrust or null.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function access(): ?string {
		$access = $this->body['access'] ?? null;
		if (is_array($access) === true) {
			$access = $access['level'] ?? null;
		}

		if (is_string($access) === true && in_array($access, self::ACCESS, true) === true) {
			return $access;
		}

		return null;
	}//end access()

	/**
	 * Whether the journey is published.
	 *
	 * @return bool True when its status is `published` or it is flagged published.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function isPublished(): bool {
		return ($this->body['status'] ?? null) === 'published' || ($this->body['published'] ?? null) === true;
	}//end isPublished()

	/**
	 * The step ids in declared order.
	 *
	 * @return list<string> The ids.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function stepIds(): array {
		return array_keys($this->steps);
	}//end stepIds()

	/**
	 * Whether the journey declares a step with this id.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return bool True when declared.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function hasStep(string $stepId): bool {
		return isset($this->steps[$stepId]);
	}//end hasStep()

	/**
	 * One step's declaration.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return array<string, mixed> The step; empty when undeclared.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function step(string $stepId): array {
		return ($this->steps[$stepId] ?? []);
	}//end step()

	/**
	 * The step's writes, in declared order.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return list<array<string, mixed>> The writes `{ register, schema, mapping?, as? }`.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function writesOf(string $stepId): array {
		return array_values(array_filter((array)($this->step(stepId: $stepId)['writes'] ?? []), 'is_array'));
	}//end writesOf()

	/**
	 * The field names one step declares: its `fields` and its write mappings' fields.
	 *
	 * A repeating write's `item.<key>` fields are read from each item of its
	 * list answer, so they are not answers of their own.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return list<string> The field names, without duplicates.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function fieldsOf(string $stepId): array {
		$names = [];
		foreach ((array)($this->step(stepId: $stepId)['fields'] ?? []) as $field) {
			$names[] = $this->fieldName(field: $field);
		}

		foreach ($this->writesOf(stepId: $stepId) as $write) {
			$repeats = is_string($write['forEach'] ?? null) === true && trim($write['forEach']) !== '';
			foreach ((array)(($write['mapping'] ?? [])['fields'] ?? []) as $field) {
				$name = $this->fieldName(field: $field);
				if ($repeats === true && $name !== null && str_starts_with($name, self::ITEM_PREFIX) === true) {
					// An item's own field, read from the list answer, not asked.
					continue;
				}

				$names[] = $name;
			}
		}

		return array_values(array_unique(array_filter($names, static fn (?string $name): bool => $name !== null && $name !== '')));
	}//end fieldsOf()

	/**
	 * The field names in scope at a step: those it and every step before it declare.
	 *
	 * A later step's fields are out of scope: the client does not choose them.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return list<string> The field names; empty for an undeclared step.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function fieldsInScope(string $stepId): array {
		if ($this->hasStep(stepId: $stepId) === false) {
			return [];
		}

		$names = [];
		foreach ($this->stepIds() as $candidate) {
			$names = array_merge($names, $this->fieldsOf(stepId: $candidate));
			if ($candidate === $stepId) {
				break;
			}
		}

		return array_values(array_unique($names));
	}//end fieldsInScope()

	/**
	 * How a field in scope at a step is declared: the entry of the first step's
	 * `fields` that names it, up to and including this step.
	 *
	 * A repeating write's `forEach` names such a field; its declaration says
	 * whether it is a list and which values an item field can hold.
	 *
	 * @param string $stepId The step whose scope is searched.
	 * @param string $name   The field name.
	 *
	 * @return array<string, mixed>|string|null The declaration as written (a bare name or an object);
	 *                                          null when no step in scope declares it in its `fields`.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function fieldDeclarationInScope(string $stepId, string $name): array|string|null {
		if ($this->hasStep(stepId: $stepId) === false || $name === '') {
			return null;
		}

		foreach ($this->stepIds() as $candidate) {
			foreach ((array)($this->step(stepId: $candidate)['fields'] ?? []) as $field) {
				if ($this->fieldName(field: $field) === $name && (is_array($field) === true || is_string($field) === true)) {
					return $field;
				}
			}

			if ($candidate === $stepId) {
				break;
			}
		}

		return null;
	}//end fieldDeclarationInScope()

	/**
	 * The step after this one for these answers, or null at the end.
	 *
	 * @param string                  $stepId     The current step id.
	 * @param array<string, mixed>    $answers    The answers so far.
	 * @param LocalConditionEvaluator $conditions Evaluates a rule's `when`.
	 *
	 * @return string|null The next step id; null when this is the last.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function nextAfter(string $stepId, array $answers, LocalConditionEvaluator $conditions): ?string {
		foreach ((array)($this->step(stepId: $stepId)['next'] ?? []) as $rule) {
			if (is_array($rule) === false) {
				continue;
			}

			$target = $rule['step'] ?? null;
			if (is_string($target) === false || $this->hasStep(stepId: $target) === false) {
				continue;
			}

			$when = $rule['when'] ?? null;
			if ($when === null || (is_array($when) === true && $conditions->holds(condition: $when, values: $answers) === true)) {
				return $target;
			}
		}

		$ids   = $this->stepIds();
		$index = array_search($stepId, $ids, true);
		if ($index === false) {
			return null;
		}

		return ($ids[$index + 1] ?? null);
	}//end nextAfter()

	/**
	 * A field entry's name: the string itself, or its `field`, `key` or `name`.
	 *
	 * @param mixed $field The entry.
	 *
	 * @return string|null The name, or null when it has none.
	 */
	private function fieldName(mixed $field): ?string {
		if (is_string($field) === true) {
			return $field;
		}

		if (is_array($field) === false) {
			return null;
		}

		foreach (['field', 'key', 'name'] as $key) {
			if (is_string($field[$key] ?? null) === true && $field[$key] !== '') {
				return $field[$key];
			}
		}

		return null;
	}//end fieldName()
}//end class
