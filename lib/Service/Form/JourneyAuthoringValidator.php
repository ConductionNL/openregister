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
	public const NEXT_TARGET = JourneyNextRuleCheck::NEXT_TARGET;

	/**
	 * Finding code: a next rule using an operator `$defs.visibleWhen` does not accept.
	 *
	 * @var string
	 */
	public const NEXT_OPERATOR = JourneyNextRuleCheck::NEXT_OPERATOR;

	/**
	 * Finding code: a write whose schema the author cannot see.
	 *
	 * @var string
	 */
	public const WRITE_SCHEMA = JourneyWriteDestinationCheck::WRITE_SCHEMA;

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
	 * The checks of a write's schema and mapping.
	 *
	 * @var JourneyWriteDestinationCheck
	 */
	private readonly JourneyWriteDestinationCheck $writeDestinations;

	/**
	 * The checks of a step's `next` rules: their targets and their operators.
	 *
	 * @var JourneyNextRuleCheck
	 */
	private readonly JourneyNextRuleCheck $nextRules;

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
		SchemaMapperInterface $schemas,
		FormDestinationValidatorInterface $destinations,
		LocalConditionEvaluator $conditions,
		private readonly IL10N $l10n,
	) {
		$this->repeats  = new JourneyRepeatingWriteCheck(l10n: $l10n);
		$this->payments = new JourneyPaymentStepCheck(l10n: $l10n);
		$this->writeDestinations = new JourneyWriteDestinationCheck(schemas: $schemas, destinations: $destinations, l10n: $l10n);
		$this->nextRules = new JourneyNextRuleCheck(conditions: $conditions, l10n: $l10n);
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
		$journey = new JourneyDefinition(id: '', body: $body);
		$steps   = array_values((array)($body['steps'] ?? []));

		return array_merge(
			$this->accessFindings(journey: $journey),
			$this->stepsMissingFindings(steps: $steps),
			$this->stepsFindings(steps: $steps, journey: $journey)
		);
	}//end validate()

	/**
	 * The finding of a journey that does not declare its access, or none.
	 *
	 * @param JourneyDefinition $journey The journey.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function accessFindings(JourneyDefinition $journey): array {
		if ($journey->access() !== null) {
			return [];
		}

		return [
			[
				'code' => self::ACCESS_MISSING,
				'message' => $this->l10n->t(
					'A journey declares its access as one of %s; it is never inferred.',
					[implode(', ', JourneyDefinition::ACCESS)]
				),
			],
		];
	}//end accessFindings()

	/**
	 * The finding of a journey without steps, or none.
	 *
	 * @param list<mixed> $steps The declared steps.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function stepsMissingFindings(array $steps): array {
		if ($steps !== []) {
			return [];
		}

		return [['code' => self::STEPS_MISSING, 'message' => $this->l10n->t('A journey declares at least one step.')]];
	}//end stepsMissingFindings()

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

		return array_merge(
			$this->stepTypeFindings(step: $step, stepId: $id),
			$this->nextRules->findings(step: $step, context: new JourneyStepContext(stepId: $id, journey: $journey)),
			$this->stepWriteFindings(stepId: $id, journey: $journey)
		);
	}//end stepFindings()

	/**
	 * The finding of a step whose type is not one of the step types, or none.
	 *
	 * @param array<string, mixed> $step   The step.
	 * @param string               $stepId Its id.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function stepTypeFindings(array $step, string $stepId): array {
		if (in_array($step['type'] ?? null, JourneyDefinition::STEP_TYPES, true) === true) {
			return [];
		}

		return [
			[
				'step' => $stepId,
				'code' => self::STEP_TYPE,
				'message' => $this->l10n->t('Step %1$s is of type %2$s.', [$stepId, implode(', ', JourneyDefinition::STEP_TYPES)]),
			],
		];
	}//end stepTypeFindings()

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
			$step     = new JourneyStepContext(stepId: $stepId, journey: $journey, made: $made);
			$findings = array_merge($findings, $this->writeFindings(write: $write, step: $step));
			$made[$this->repeats->nameOf(write: $write, index: $index)] = true;
		}

		return array_merge($findings, $this->repeats->findings(writes: $writes, step: new JourneyStepContext(stepId: $stepId, journey: $journey)));
	}//end stepWriteFindings()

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
	 * @param array<string, mixed> $write The write `{ register, schema, mapping?, as? }`, or with `targets`.
	 * @param JourneyStepContext   $step  The step declaring it, and the names of its earlier writes.
	 *
	 * @return list<array<string, mixed>> The findings, each carrying the step.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-write-may-repeat-per-list-item-each-item-to-its-own-target-req-fjr-009
	 */
	private function writeFindings(array $write, JourneyStepContext $step): array {
		[$write, $findings] = $this->withReferencesJudgedAsIds(write: $write, step: $step);

		$targets = $this->repeats->targetsOf(write: $write);
		if ($targets === []) {
			return array_merge($findings, $this->writeDestinations->findings(write: $write, stepId: $step->stepId));
		}

		foreach ($targets as $value => $target) {
			if (trim((string)($target['schema'] ?? '')) === '') {
				// Refused by the repeating-write check as an invalid target.
				continue;
			}

			$ofTarget = $this->writeDestinations->findings(write: $this->targetWrite(write: $write, target: $target), stepId: $step->stepId);
			$findings = array_merge($findings, $this->targetFindings(value: $value, findings: $ofTarget));
		}

		return $findings;
	}//end writeFindings()

	/**
	 * The write as it goes into one target: the target's register and schema in place of the write's own.
	 *
	 * @param array<string, mixed> $write  The write.
	 * @param array<mixed>         $target The target, with a schema.
	 *
	 * @return array<string, mixed> The write into that target.
	 */
	private function targetWrite(array $write, array $target): array {
		return array_merge($write, ['register' => $target['register'] ?? '', 'schema' => $target['schema']]);
	}//end targetWrite()

	/**
	 * The findings of one target of a write that sends each item to its own target, each naming the value it is about.
	 *
	 * @param int|string                 $value    The value the target is for.
	 * @param list<array<string, mixed>> $findings The findings of the write into that target.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function targetFindings(int|string $value, array $findings): array {
		$named = [];
		foreach ($findings as $finding) {
			$finding['product'] = $value;
			$finding['message'] = $value . ': ' . (string)($finding['message'] ?? '');
			$named[] = $finding;
		}

		return $named;
	}//end targetFindings()

	/**
	 * The write with each fixed `{ "$write": "<as>" }` value replaced by a placeholder id, and a finding per unknown name.
	 *
	 * @param array<string, mixed> $write The write.
	 * @param JourneyStepContext   $step  The step declaring it, and the names of its earlier writes.
	 *
	 * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} The write to judge, and the findings.
	 */
	private function withReferencesJudgedAsIds(array $write, JourneyStepContext $step): array {
		$fixed = (($write['mapping'] ?? [])['fixed'] ?? null);
		if (is_array($fixed) === false) {
			return [$write, []];
		}

		$findings = [];
		foreach ($fixed as $property => $value) {
			if ($this->isWriteReference(value: $value) === true) {
				$findings = array_merge($findings, $this->writeReferenceFindings(reference: [$value['$write'], (string)$property], step: $step));
				$fixed[$property] = self::PENDING_ID;
			}
		}

		$write['mapping']['fixed'] = $fixed;

		return [$write, $findings];
	}//end withReferencesJudgedAsIds()

	/**
	 * The finding of a `{ "$write": "<as>" }` reference to a write the step does not make before it, or none.
	 *
	 * @param array{string, string} $reference The referenced write's name, and the property the reference fills.
	 * @param JourneyStepContext    $step      The step declaring it, and the names of its earlier writes.
	 *
	 * @return list<array<string, mixed>> The findings.
	 */
	private function writeReferenceFindings(array $reference, JourneyStepContext $step): array {
		[$name, $property] = $reference;
		if (isset($step->made[$name]) === true) {
			return [];
		}

		$message = $this->l10n->t(
			'Step %1$s fills %2$s with the id of write %3$s, which the step does not make before it.',
			[$step->stepId, $property, $name]
		);

		return [['step' => $step->stepId, 'property' => $property, 'code' => self::WRITE_REFERENCE, 'message' => $message]];
	}//end writeReferenceFindings()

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
}//end class
