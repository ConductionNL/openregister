<?php

/**
 * JourneyAuthoringValidator: judge a journey body when its author saves it.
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

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\IL10N;
use Throwable;

/**
 * Every problem with a journey: access, steps, next rules and each step's writes.
 *
 * Access is required and never inferred. A step is `form`, `review`,
 * `confirmation` or `payment`, with a unique id. A `payment` step names its
 * `provider`, a `subject` an earlier step writes, an optional `gate`, and no
 * amount of its own (ADR-085 Decision 8). A `next` rule names a declared step and
 * its `when` uses only the operators of `$defs.visibleWhen`. A write names a
 * schema the author can see, and its mapping is judged against that schema by
 * the same FormDestinationValidator a form's mapping is, so a mapped property
 * the schema lacks is refused naming the property and the schema. Writing is
 * a privileged act: the author's own RBAC and tenancy decide which schemas
 * exist.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
class JourneyAuthoringValidator {

	/**
	 * Finding code: access absent or not an accepted value.
	 *
	 * @var string
	 */
	public const ACCESS_MISSING = 'access-missing';

	/**
	 * Finding code: no steps.
	 *
	 * @var string
	 */
	public const STEPS_MISSING = 'steps-missing';

	/**
	 * Finding code: a step without an id, or with an id used before.
	 *
	 * @var string
	 */
	public const STEP_ID = 'step-id';

	/**
	 * Finding code: a step type that is not accepted.
	 *
	 * @var string
	 */
	public const STEP_TYPE = 'step-type';

	/**
	 * Finding code: a next rule naming an undeclared step.
	 *
	 * @var string
	 */
	public const NEXT_TARGET = 'next-target';

	/**
	 * Finding code: a next rule using an operator `$defs.visibleWhen` does not accept.
	 *
	 * @var string
	 */
	public const NEXT_OPERATOR = 'next-operator';

	/**
	 * Finding code: a write whose schema the author cannot see.
	 *
	 * @var string
	 */
	public const WRITE_SCHEMA = 'write-schema-unknown';

	/**
	 * Finding code: a `{ "$write": "<as>" }` value naming no earlier write of the step.
	 *
	 * @var string
	 */
	public const WRITE_REFERENCE = 'write-reference-unknown';

	/**
	 * Finding code: a `payment` step without a provider, without an earlier-written subject, with an amount or an unknown gate.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public const PAYMENT_STEP = JourneyPaymentStepCheck::PAYMENT_STEP;

	/**
	 * What an earlier write's id is judged as: a reference is filled with a uuid at submit.
	 *
	 * @var string
	 */
	public const PENDING_ID = '00000000-0000-4000-8000-000000000000';

	/**
	 * The checks of a write that repeats per list item (task 7.1).
	 *
	 * @var JourneyRepeatingWriteCheck
	 */
	private readonly JourneyRepeatingWriteCheck $repeats;

	/**
	 * The checks of a `payment` step (ADR-085 Decision 8).
	 *
	 * @var JourneyPaymentStepCheck
	 */
	private readonly JourneyPaymentStepCheck $payments;

	/**
	 * Wire the validator.
	 *
	 * @param SchemaMapperInterface             $schemas      Finds a write's schema, under the author's RBAC and tenancy.
	 * @param FormDestinationValidatorInterface $destinations Judges a write's mapping against its schema.
	 * @param LocalConditionEvaluator           $conditions   Names unknown operators.
	 * @param IL10N                             $l10n         Translates findings.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly FormDestinationValidatorInterface $destinations,
		private readonly LocalConditionEvaluator $conditions,
		private readonly IL10N $l10n,
	) {
		$this->repeats  = new JourneyRepeatingWriteCheck(l10n: $l10n);
		$this->payments = new JourneyPaymentStepCheck(l10n: $l10n);
	}//end __construct()

	/**
	 * Every problem with a journey body; empty when it may be saved.
	 *
	 * @param array<string, mixed> $body The journey body.
	 *
	 * @return list<array<string, mixed>> The findings, each with `code` and `message`, and `step` where one is concerned.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function validate(array $body): array {
		$findings = [];
		$journey  = new JourneyDefinition(id: '', body: $body);
		if ($journey->access() === null) {
			$findings[] = [
				'code' => self::ACCESS_MISSING,
				'message' => $this->l10n->t(
					'A journey declares its access as one of %s; it is never inferred.',
					[implode(', ', JourneyDefinition::ACCESS)]
				),
			];
		}

		$steps = array_values((array)($body['steps'] ?? []));
		if ($steps === []) {
			$findings[] = ['code' => self::STEPS_MISSING, 'message' => $this->l10n->t('A journey declares at least one step.')];
		}

		return array_merge($findings, $this->stepsFindings(steps: $steps, journey: $journey));
	}//end validate()

	/**
	 * The findings of every step, in declared order, with a payment step judged against the writes before it.
	 *
	 * @param list<mixed>       $steps   The declared steps.
	 * @param JourneyDefinition $journey The journey, for the declared step ids.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function stepsFindings(array $steps, JourneyDefinition $journey): array {
		$findings = [];
		$seen     = [];
		$written  = [];
		foreach ($steps as $index => $step) {
			$findings = array_merge($findings, $this->stepFindings(step: $step, index: $index, seen: $seen, journey: $journey));
			if ($this->isPaymentStep(step: $step) === true) {
				$findings = array_merge($findings, $this->payments->findings(step: $step, index: $index, written: $written));
			}

			$written = array_merge($written, $this->writeNames(step: $step));
		}

		return $findings;
	}//end stepsFindings()

	/**
	 * Whether a declared step is a `payment` step.
	 *
	 * @param mixed $step The step.
	 *
	 * @return bool True when it is.
	 */
	private function isPaymentStep(mixed $step): bool {
		return is_array($step) === true && ($step['type'] ?? null) === 'payment';
	}//end isPaymentStep()

	/**
	 * The names of a step's writes, as a payment step's `subject` names them: a write's `as`, else `write<index>`.
	 *
	 * @param mixed $step The step.
	 *
	 * @return list<string> The names, in declared order.
	 */
	private function writeNames(mixed $step): array {
		if (is_array($step) === false || is_array($step['writes'] ?? null) === false) {
			return [];
		}

		$names = [];
		foreach (array_values(array_filter($step['writes'], 'is_array')) as $index => $write) {
			$names[] = $this->repeats->nameOf(write: $write, index: $index);
		}

		return $names;
	}//end writeNames()

	/**
	 * The findings of one step.
	 *
	 * @param mixed                $step    The step.
	 * @param int                  $index   Its position.
	 * @param array<string, true>  $seen    The ids already declared; this step's id is added.
	 * @param JourneyDefinition    $journey The journey, for the declared step ids.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function stepFindings(mixed $step, int $index, array &$seen, JourneyDefinition $journey): array {
		$id = $this->stringField(item: $step, key: 'id');
		if ($id === '' || isset($seen[$id]) === true) {
			return [$this->stepIdFinding(id: $id, index: $index)];
		}

		$seen[$id] = true;
		$findings  = [];
		if (in_array($step['type'] ?? null, JourneyDefinition::STEP_TYPES, true) === false) {
			$findings[] = [
				'step' => $id,
				'code' => self::STEP_TYPE,
				'message' => $this->l10n->t('Step %1$s is of type %2$s.', [$id, implode(', ', JourneyDefinition::STEP_TYPES)]),
			];
		}

		foreach ((array)($step['next'] ?? []) as $rule) {
			$findings = array_merge($findings, $this->ruleFindings(rule: $rule, stepId: $id, journey: $journey));
		}

		return array_merge($findings, $this->stepWriteFindings(stepId: $id, journey: $journey));
	}//end stepFindings()

	/**
	 * The finding of a step without an id, or with an id an earlier step uses.
	 *
	 * @param string $id    The step's id, empty when it has none.
	 * @param int    $index Its position, which names a step without an id.
	 *
	 * @return array<string, mixed> The finding.
	 */
	private function stepIdFinding(string $id, int $index): array {
		$label = $id;
		if ($id === '') {
			$label = '#' . ($index + 1);
		}

		return [
			'step' => $label,
			'code' => self::STEP_ID,
			'message' => $this->l10n->t('Step %s needs an id no other step uses.', [$label]),
		];
	}//end stepIdFinding()

	/**
	 * A string field of a step or rule, or an empty string when either is not of that shape.
	 *
	 * @param mixed  $item The step or rule.
	 * @param string $key  The field.
	 *
	 * @return string The value.
	 */
	private function stringField(mixed $item, string $key): string {
		if (is_array($item) === true && is_string($item[$key] ?? null) === true) {
			return $item[$key];
		}

		return '';
	}//end stringField()

	/**
	 * The findings of one step's writes: each write's destinations, and the repeating keys of them all.
	 *
	 * @param string            $stepId  The step id.
	 * @param JourneyDefinition $journey The journey.
	 *
	 * @return list<array<string, mixed>> The findings, each carrying the step.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	private function stepWriteFindings(string $stepId, JourneyDefinition $journey): array {
		$writes   = $journey->writesOf(stepId: $stepId);
		$findings = [];
		$made     = [];
		foreach ($writes as $index => $write) {
			$findings = array_merge($findings, $this->writeFindings(write: $write, stepId: $stepId, made: $made));
			$made[$this->repeats->nameOf(write: $write, index: $index)] = true;
		}

		return array_merge($findings, $this->repeats->findings(writes: $writes, stepId: $stepId, journey: $journey));
	}//end stepWriteFindings()

	/**
	 * The findings of one next rule.
	 *
	 * @param mixed             $rule    The rule `{ when?, step }`.
	 * @param string            $stepId  The step declaring it.
	 * @param JourneyDefinition $journey The journey.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function ruleFindings(mixed $rule, string $stepId, JourneyDefinition $journey): array {
		$findings = [];
		$target   = $this->stringField(item: $rule, key: 'step');
		if ($journey->hasStep(stepId: $target) === false) {
			$findings[] = [
				'step' => $stepId,
				'code' => self::NEXT_TARGET,
				'message' => $this->l10n->t('A next rule of step %1$s leads to %2$s, which this journey does not declare.', [$stepId, $target]),
			];
		}

		$unknown = $this->conditions->unknownOperators(condition: $this->whenOf(rule: $rule));
		if ($unknown !== []) {
			$findings[] = [
				'step' => $stepId,
				'code' => self::NEXT_OPERATOR,
				'message' => $this->l10n->t(
					'A next rule of step %1$s uses %2$s; the accepted operators are %3$s.',
					[$stepId, implode(', ', $unknown), implode(', ', LocalConditionEvaluator::OPERATORS)]
				),
			];
		}

		return $findings;
	}//end ruleFindings()

	/**
	 * The `when` of a next rule, or an empty condition when it has none.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return array<string, mixed> The condition.
	 */
	private function whenOf(mixed $rule): array {
		if (is_array($rule) === true && is_array($rule['when'] ?? null) === true) {
			return $rule['when'];
		}

		return [];
	}//end whenOf()

	/**
	 * The findings of one write: its schema must exist for the author, its mapping must fit it.
	 *
	 * A write that sends each item to its own target is judged against every
	 * target's schema, each finding naming the value it is about (task 7.1).
	 *
	 * A fixed `{ "$write": "<as>" }` value is the id of an earlier write of the
	 * same step, filled in at submit (FormWriteReferences): it is judged as an
	 * id, and refused when no earlier write of the step carries that name.
	 *
	 * @param array<string, mixed> $write  The write `{ register, schema, mapping?, as? }`, or with `targets`.
	 * @param string               $stepId The step declaring it.
	 * @param array<string, true>  $made   The names of the step's earlier writes.
	 *
	 * @return list<array<string, mixed>> The findings, each carrying the step.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	private function writeFindings(array $write, string $stepId, array $made=[]): array {
		[$write, $findings] = $this->withReferencesJudgedAsIds(write: $write, stepId: $stepId, made: $made);

		$targets = $this->repeats->targetsOf(write: $write);
		if ($targets === []) {
			return array_merge($findings, $this->destinationFindings(write: $write, stepId: $stepId));
		}

		foreach ($targets as $value => $target) {
			if (trim((string)($target['schema'] ?? '')) === '') {
				// Refused by the repeating-write check as an invalid target.
				continue;
			}

			$targetWrite = array_merge($write, ['register' => $target['register'] ?? '', 'schema' => $target['schema']]);
			foreach ($this->destinationFindings(write: $targetWrite, stepId: $stepId) as $finding) {
				$finding['product'] = $value;
				$finding['message'] = $value . ': ' . (string)($finding['message'] ?? '');
				$findings[] = $finding;
			}
		}

		return $findings;
	}//end writeFindings()

	/**
	 * The write with each fixed `{ "$write": "<as>" }` value replaced by a placeholder id, and a finding per unknown name.
	 *
	 * @param array<string, mixed> $write  The write.
	 * @param string               $stepId The step declaring it.
	 * @param array<string, true>  $made   The names of the step's earlier writes.
	 *
	 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} The write to judge, and the findings.
	 */
	private function withReferencesJudgedAsIds(array $write, string $stepId, array $made): array {
		$fixed = (($write['mapping'] ?? [])['fixed'] ?? null);
		if (is_array($fixed) === false) {
			return [$write, []];
		}

		$findings = [];
		foreach ($fixed as $property => $value) {
			if ($this->isWriteReference(value: $value) === false) {
				continue;
			}

			if (isset($made[$value['$write']]) === false) {
				$findings[] = [
					'step' => $stepId,
					'property' => (string)$property,
					'code' => self::WRITE_REFERENCE,
					'message' => $this->l10n->t(
						'Step %1$s fills %2$s with the id of write %3$s, which the step does not make before it.',
						[$stepId, (string)$property, $value['$write']]
					),
				];
			}

			$fixed[$property] = self::PENDING_ID;
		}

		$write['mapping']['fixed'] = $fixed;

		return [$write, $findings];
	}//end withReferencesJudgedAsIds()

	/**
	 * Whether a fixed value is a `{ "$write": "<as>" }` reference to an earlier write.
	 *
	 * @param mixed $value The fixed value.
	 *
	 * @return bool True when it is.
	 */
	private function isWriteReference(mixed $value): bool {
		return is_array($value) === true && count($value) === 1 && is_string($value['$write'] ?? null) === true;
	}//end isWriteReference()

	/**
	 * The findings of one destination of a write: its schema must exist for the author, its mapping must fit it.
	 *
	 * @param array<string, mixed> $write  The write `{ register, schema, mapping?, as? }`.
	 * @param string               $stepId The step declaring it.
	 *
	 * @return list<array<string, mixed>> The findings, each carrying the step.
	 */
	private function destinationFindings(array $write, string $stepId): array {
		$schemaRef = trim((string)($write['schema'] ?? ''));
		try {
			$schema = $this->schemas->find($schemaRef, _rbac: true, _multitenancy: true);
		} catch (Throwable) {
			return [
				[
					'step' => $stepId,
					'code' => self::WRITE_SCHEMA,
					'message' => $this->l10n->t('Step %1$s writes into schema %2$s, which does not exist.', [$stepId, $schemaRef]),
				],
			];
		}

		$mapping = [];
		if (is_array($write['mapping'] ?? null) === true) {
			$mapping = $write['mapping'];
		}

		$findings = [];
		foreach ($this->destinations->validate(mapping: $mapping, destination: new FormDestination(schema: $schema)) as $finding) {
			$findings[] = array_merge(['step' => $stepId], $finding);
		}

		return $findings;
	}//end destinationFindings()
}//end class
