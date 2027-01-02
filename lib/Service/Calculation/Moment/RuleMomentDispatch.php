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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilderInterface;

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
	 * @param SchemaMapperInterface               $schemas    Loads the object's schema.
	 * @param CalculationEvaluator                $evaluator  Evaluates the field around the moment.
	 * @param CalculationPayloadBuilderInterface  $payloads   Builds the calculation payload of the object.
	 * @param NotificationRulesInterface          $dispatcher Dispatches the rule.
	 * @param MomentArming                        $arming     Arms the object's next moments.
	 * @param MomentResave                        $resave     Re-saves the object for a rule on a stored field.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly CalculationEvaluator $evaluator,
		private readonly CalculationPayloadBuilderInterface $payloads,
		private readonly NotificationRulesInterface $dispatcher,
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
		$rule   = $this->declaredRule(schema: $schema, key: $moment->subjectName());
		if ($rule === null) {
			return false;
		}

		if (($rule['spec']['materialise'] ?? false) === true) {
			$this->resave->resave(moment: $moment, object: $object);
			return true;
		}

		$this->dispatchAlone(saved: $this->atMoment(moment: $moment, object: $object), rule: $rule);

		return true;
	}//end fire()

	/**
	 * The object with its schema and calculation payload, as it stands at the moment.
	 *
	 * @param CalculationMoment $moment The moment.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return SavedObject The object at the moment.
	 */
	private function atMoment(CalculationMoment $moment, ObjectEntity $object): SavedObject {
		$schema = $this->schemas->find(id: $moment->getSchemaId(), _rbac: false, _multitenancy: false);

		return new SavedObject(
			object: $object,
			schema: $schema,
			payload: $this->payloads->build(object: $object, schema: $schema),
			savedAt: DateTimeImmutable::createFromInterface($moment->getDueAt())
		);
	}//end atMoment()

	/**
	 * The rule a moment names, with its watched field and that field's calculation, or null when either is gone.
	 *
	 * @param Schema $schema The schema.
	 * @param string $key    The rule key.
	 *
	 * @return array{key: string, declaration: array<string, mixed>, field: string, spec: array<string, mixed>}|null The rule.
	 */
	private function declaredRule(Schema $schema, string $key): ?array {
		$config = ($schema->getConfiguration() ?? []);
		$rule   = ($config['x-openregister-notifications'][$key] ?? null);
		$field  = (string) ($rule['trigger']['field'] ?? '');
		$spec   = ($config['x-openregister-calculations'][$field] ?? null);
		if (is_array($rule) === false || is_array($spec) === false) {
			return null;
		}

		return ['key' => $key, 'declaration' => $rule, 'field' => $field, 'spec' => $spec];
	}//end declaredRule()

	/**
	 * Dispatch the one rule with the field's value a second before the moment as old and at it as new, then arm
	 * the object's moments again from the moment.
	 *
	 * @param SavedObject          $saved The object, its schema and payload, at the moment.
	 * @param array<string, mixed> $rule  The rule: key, declaration, field and the field's calculation (spec).
	 *
	 * @return void
	 */
	private function dispatchAlone(SavedObject $saved, array $rule): void {
		[$old, $new] = $this->aroundTheMoment(saved: $saved, rule: $rule);
		$this->dispatcher->dispatchWithSchema(
			object: $saved->object,
			trigger: 'calculatedChange',
			context: ['_oldData' => $old, '_newData' => $new],
			schema: $this->onlyRule(schema: $saved->schema, rule: $rule)
		);
		$this->arming->arm(saved: $saved);
	}//end dispatchAlone()

	/**
	 * The object's data with the watched field a second before the moment, and at the moment.
	 *
	 * @param SavedObject          $saved The object at the moment.
	 * @param array<string, mixed> $rule  The rule's field and calculation.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The old and the new data.
	 */
	private function aroundTheMoment(SavedObject $saved, array $rule): array {
		$expression = ($rule['spec']['expression'] ?? null);
		$value      = new ValueOverTime(evaluator: $this->evaluator, payload: $saved->payload, expression: $expression, from: $saved->savedAt);
		$old        = $saved->object->getObject();
		$new        = $old;
		$old[$rule['field']] = $value->at(instant: $saved->savedAt->modify('-1 second'));
		$new[$rule['field']] = $value->at(instant: $saved->savedAt);

		return [$old, $new];
	}//end aroundTheMoment()

	/**
	 * A copy of the schema declaring only this rule, so a rule crossing at the same second fires from its own moment.
	 *
	 * @param Schema                                                $schema The schema.
	 * @param array{key: string, declaration: array<string, mixed>} $rule   The rule.
	 *
	 * @return Schema The copy.
	 */
	private function onlyRule(Schema $schema, array $rule): Schema {
		$only   = clone $schema;
		$config = ($only->getConfiguration() ?? []);
		$config['x-openregister-notifications'] = [$rule['key'] => $rule['declaration']];
		$only->setConfiguration($config);

		return $only;
	}//end onlyRule()
}//end class
