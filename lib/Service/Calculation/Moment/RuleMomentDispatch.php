<?php

/**
 * Fires the moment of a calculatedChange rule.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleDispatcherInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilderInterface;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;

/**
 * Firing of a `rule:` moment (design D-4). A rule on a stored (materialised) field is fired by re-saving the
 * object, whose update event carries the old and new value. A rule on a field that is not stored is dispatched
 * here, alone, with the field's value one second before the moment as the old value and at the moment as the
 * new one; then the object's moments are armed again.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */
class RuleMomentDispatch {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapper                        $schemas    Loads the object's schema.
	 * @param CalculationEvaluator                $evaluator  Evaluates the field around the moment.
	 * @param CalculationPayloadBuilderInterface  $payloads   Builds the calculation payload of the object.
	 * @param NotificationRuleDispatcherInterface $dispatcher Dispatches the rule.
	 * @param MomentArming                        $arming     Arms the object's next moments.
	 * @param MomentResave                        $resave     Re-saves the object for a rule on a stored field.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		private readonly SchemaMapper $schemas,
		private readonly CalculationEvaluator $evaluator,
		private readonly CalculationPayloadBuilderInterface $payloads,
		private readonly NotificationRuleDispatcherInterface $dispatcher,
		private readonly MomentArming $arming,
		private readonly MomentResave $resave,
	) {
	}//end __construct()

	/**
	 * Fire one claimed rule moment on its object.
	 *
	 * @param CalculationMoment $moment The claimed `rule:` moment.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return bool False when the schema no longer declares the rule on a calculation, so nothing fired.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function fire(CalculationMoment $moment, ObjectEntity $object): bool {
		$schema = $this->schemas->find(id: $moment->getSchemaId(), _rbac: false, _multitenancy: false);
		$config = ($schema->getConfiguration() ?? []);
		$rule   = ($config['x-openregister-notifications'][$moment->subjectName()] ?? null);
		$field  = (string) ($rule['trigger']['field'] ?? '');
		$spec   = ($config['x-openregister-calculations'][$field] ?? null);
		if (is_array($rule) === false || is_array($spec) === false) {
			return false;
		}

		if (($spec['materialise'] ?? false) === true) {
			$this->resave->resave(moment: $moment, object: $object);
			return true;
		}

		$this->dispatchAlone(
			rule: ['key' => $moment->subjectName(), 'declaration' => $rule],
			field: $field,
			expression: ($spec['expression'] ?? null),
			target: ['object' => $object, 'schema' => $schema, 'at' => DateTimeImmutable::createFromInterface($moment->getDueAt())]
		);

		return true;
	}//end fire()

	/**
	 * Dispatch the one rule with the field's value around the moment, then arm the object's moments again.
	 *
	 * @param array{key: string, declaration: array<string, mixed>}              $rule       The rule.
	 * @param string                                                             $field      The watched field.
	 * @param mixed                                                              $expression The field's calculation.
	 * @param array{object: ObjectEntity, schema: Schema, at: DateTimeImmutable} $target     The object, schema and moment.
	 *
	 * @return void
	 */
	private function dispatchAlone(array $rule, string $field, mixed $expression, array $target): void {
		$object  = $target['object'];
		$payload = $this->payloads->build(object: $object, schema: $target['schema']);
		$data    = $object->getObject();

		$old = $data;
		$new = $data;
		$old[$field] = $this->evaluator->atClock(clock: new EvaluationClock(fixed: $target['at']->modify('-1 second')))
			->evaluate(object: $payload, expression: $expression);
		$new[$field] = $this->evaluator->atClock(clock: new EvaluationClock(fixed: $target['at']))
			->evaluate(object: $payload, expression: $expression);

		// The schema is copied with only this rule, so a rule crossing at the same second fires from its own moment.
		$only   = clone $target['schema'];
		$config = ($only->getConfiguration() ?? []);
		$config['x-openregister-notifications'] = [$rule['key'] => $rule['declaration']];
		$only->setConfiguration($config);

		$this->dispatcher->dispatchWithSchema(
			object: $object,
			trigger: 'calculatedChange',
			context: ['_oldData' => $old, '_newData' => $new],
			schema: $only
		);

		$this->arming->arm(object: $object, schema: $target['schema'], payload: $payload);
	}//end dispatchAlone()
}//end class
