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
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * Reads field names off field entries and write mappings.
	 *
	 * @var JourneyFieldNames
	 */
	private readonly JourneyFieldNames $names;

	/**
	 * Read a journey body.
	 *
	 * @param string               $id   The journey object's uuid.
	 * @param array<string, mixed> $body The journey object's body.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function __construct(
		public readonly string $id,
		public readonly array $body,
	) {
		$this->names = new JourneyFieldNames();
		foreach ((array)($body['steps'] ?? []) as $step) {
			$stepId = $this->stepIdOf(step: $step);
			if ($stepId !== null && isset($this->steps[$stepId]) === false) {
				$this->steps[$stepId] = $step;
			}
		}
	}//end __construct()

	/**
	 * A step entry's id, or null when the entry is not a map with a non-empty string id.
	 *
	 * @param mixed $step The entry of `steps`.
	 *
	 * @return string|null The id.
	 */
	private function stepIdOf(mixed $step): ?string {
		if (is_array($step) === false) {
			return null;
		}

		return $this->names->nonEmptyString(value: $step['id'] ?? null);
	}//end stepIdOf()

	/**
	 * The declared access, or null when absent or not one of the accepted values.
	 *
	 * Access is never inferred: a caller treats null as closed.
	 *
	 * @return string|null anonymous, authenticated, minTrust or null.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function isPublished(): bool {
		return ($this->body['status'] ?? null) === 'published' || ($this->body['published'] ?? null) === true;
	}//end isPublished()

	/**
	 * The step ids in declared order.
	 *
	 * @return list<string> The ids.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function writesOf(string $stepId): array {
		return array_values(array_filter((array)($this->step(stepId: $stepId)['writes'] ?? []), 'is_array'));
	}//end writesOf()

	/**
	 * The commit of one answered step: its input, the step's writes and who runs it.
	 *
	 * @param JourneyStepInput $input     The journey, the step, the answers and the Idempotency-Key.
	 * @param FormSubmitter    $submitter Who runs it.
	 *
	 * @return JourneyStepCommit The step to commit.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function stepCommit(JourneyStepInput $input, FormSubmitter $submitter): JourneyStepCommit {
		return new JourneyStepCommit(input: $input, writes: $this->writesOf(stepId: $input->stepId), submitter: $submitter);
	}//end stepCommit()

	/**
	 * The draft of a part-way run: its answers into the journey's first write, owned by the given submitter.
	 *
	 * @param JourneyStepInput $input The journey, the step reached and the answers so far.
	 * @param FormSubmitter    $owner The submitter scoped to the journey, owning the draft.
	 *
	 * @return JourneyStepCommit The draft to save; without writes when no step writes.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function draftCommit(JourneyStepInput $input, FormSubmitter $owner): JourneyStepCommit {
		$writes = array_values(array_filter([$this->firstWrite()], 'is_array'));

		return new JourneyStepCommit(input: $input, writes: $writes, submitter: $owner);
	}//end draftCommit()

	/**
	 * The first write any step declares: where a part-way run is saved as a draft.
	 *
	 * @return array<string, mixed>|null The write; null when no step writes.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function firstWrite(): ?array {
		foreach ($this->stepIds() as $stepId) {
			$writes = $this->writesOf(stepId: $stepId);
			if ($writes !== []) {
				return $writes[0];
			}
		}

		return null;
	}//end firstWrite()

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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function fieldsOf(string $stepId): array {
		$names = [];
		foreach ((array)($this->step(stepId: $stepId)['fields'] ?? []) as $field) {
			$names[] = $this->names->nameOf(field: $field);
		}

		foreach ($this->writesOf(stepId: $stepId) as $write) {
			$names = array_merge($names, $this->names->ofWrite(write: $write));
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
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
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	public function fieldDeclarationInScope(string $stepId, string $name): array|string|null {
		if ($this->hasStep(stepId: $stepId) === false || $name === '') {
			return null;
		}

		return $this->firstDeclarationUpTo(stepId: $stepId, name: $name);
	}//end fieldDeclarationInScope()

	/**
	 * The first declaration of a field in the steps up to and including this one.
	 *
	 * @param string $stepId The last step searched.
	 * @param string $name   The non-empty field name.
	 *
	 * @return array<string, mixed>|string|null The entry; null when none of those steps declares it.
	 */
	private function firstDeclarationUpTo(string $stepId, string $name): array|string|null {
		foreach ($this->stepIds() as $candidate) {
			$field = $this->fieldDeclarationOf(stepId: $candidate, name: $name);
			if ($field !== null || $candidate === $stepId) {
				return $field;
			}
		}

		return null;
	}//end firstDeclarationUpTo()

	/**
	 * The entry of one step's `fields` that names this field.
	 *
	 * Only a string or a map has a name, so a match is always one of those.
	 *
	 * @param string $stepId The step id.
	 * @param string $name   The non-empty field name.
	 *
	 * @return array<string, mixed>|string|null The entry; null when the step does not declare it.
	 */
	private function fieldDeclarationOf(string $stepId, string $name): array|string|null {
		foreach ((array)($this->step(stepId: $stepId)['fields'] ?? []) as $field) {
			if ($this->names->nameOf(field: $field) === $name) {
				return $field;
			}
		}

		return null;
	}//end fieldDeclarationOf()

	/**
	 * The step after this one for these answers, or null at the end.
	 *
	 * @param string                       $stepId The current step id.
	 * @param callable(array<mixed>): bool $holds  Whether a rule's `when` holds for the answers so far.
	 *
	 * @return string|null The next step id; null when this is the last.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function nextAfter(string $stepId, callable $holds): ?string {
		foreach ((array)($this->step(stepId: $stepId)['next'] ?? []) as $rule) {
			$target = $this->ruleTarget(rule: $rule);
			if ($target !== null && $this->ruleHolds(rule: $rule, holds: $holds) === true) {
				return $target;
			}
		}

		return $this->followingStep(stepId: $stepId);
	}//end nextAfter()

	/**
	 * The step declared after this one, or null for the last or an undeclared step.
	 *
	 * @param string $stepId The step id.
	 *
	 * @return string|null The following step id.
	 */
	private function followingStep(string $stepId): ?string {
		$ids   = $this->stepIds();
		$index = array_search($stepId, $ids, true);
		if ($index === false) {
			return null;
		}

		return ($ids[$index + 1] ?? null);
	}//end followingStep()

	/**
	 * A next rule's target step, or null when the rule is no map or names no declared step.
	 *
	 * @param mixed $rule The entry of a step's `next`.
	 *
	 * @return string|null The target step id.
	 */
	private function ruleTarget(mixed $rule): ?string {
		if (is_array($rule) === false) {
			return null;
		}

		$target = $rule['step'] ?? null;
		if (is_string($target) === false || $this->hasStep(stepId: $target) === false) {
			return null;
		}

		return $target;
	}//end ruleTarget()

	/**
	 * Whether a next rule applies: it has no `when`, or its `when` holds for the answers.
	 *
	 * @param array<string, mixed>         $rule  The rule (a map with a valid target).
	 * @param callable(array<mixed>): bool $holds Whether a `when` holds for the answers so far.
	 *
	 * @return bool True when the rule applies.
	 */
	private function ruleHolds(array $rule, callable $holds): bool {
		$when = $rule['when'] ?? null;
		if ($when === null) {
			return true;
		}

		return is_array($when) === true && $holds($when) === true;
	}//end ruleHolds()
}//end class
