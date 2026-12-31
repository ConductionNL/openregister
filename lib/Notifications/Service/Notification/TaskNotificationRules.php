<?php

/**
 * The declarative notification rule set for engine tasks.
 *
 * Modelled on SystemSchemaRules: in-code `x-openregister-notifications`
 * rules under one synthetic slug, evaluated by the ONE dispatcher every
 * other rule in the platform goes through. Nothing in the task path calls
 * the notification API imperatively; this rule set is the whole of "who is
 * told what, when" (flow-task-inbox-projections, design D-1 and D-3).
 *
 * Rules address the NAMED TRANSITION ACTION the task row records, never the
 * resulting state, so a completion by approval and one by rejection are
 * separately addressable. The overdue rule filters a DERIVED predicate over
 * the payload the adapter builds per evaluation; no field anywhere records
 * whether a task is overdue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;

/**
 * Task rule registry: the seed data of this change (ADR-001).
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
 */
class TaskNotificationRules implements TaskNotificationRulesInterface {

	/**
	 * The synthetic schema slug tasks are evaluated under.
	 */
	public const SLUG = 'openregister_task';

	/**
	 * The payload properties and rules, beside this class. The rules, by name:
	 *
	 * 1. taskAssignedToYou: actionable and binary. The reject action routes to
	 *    the form because a rejecting outcome needs a comment; the target
	 *    resolver knows that, the rule does not.
	 * 2. taskOfferedToPool: no assignee to address, so the recipients are the
	 *    pool's members, resolved from the task's OWN candidate groups and
	 *    users (TaskPoolRecipientResolver), and nobody else.
	 * 3. taskReassignedAway: reassigned away from you.
	 * 4. taskDueSoon: the EVENT is computed by flow-business-timers and recorded
	 *    as an action; this rule only delivers it.
	 * 5. taskEscalated: assignee and requester both hear it.
	 * 6. taskOverdue: the derived predicate, in the verified operator-object
	 *    grammar. No `overdue` field appears anywhere in it.
	 * 7. taskCancelled: by a person or by propagation from a stopped run.
	 * 8. taskWriteBackRefused: a refused write-back, explained to the person
	 *    who tried it (action ACTION_WRITE_BACK_REFUSED). No silent revert
	 *    anywhere: this rule is how the calendar user learns why their tick
	 *    did not take.
	 *
	 * Every navigation action and the VTODO `URL` resolve to the route
	 * `flow-tasks/{{taskUuid}}`.
	 */
	private const DATA_FILE = __DIR__ . '/task-notification-rules.json';

	/**
	 * The rule data, read once per process.
	 *
	 * @var array{payloadProperties: array<string, array<string, mixed>>, rules: array<string, array<string, mixed>>}|null
	 */
	private static ?array $data = null;

	/**
	 * The payload properties and rules from the data file.
	 *
	 * @return array{payloadProperties: array<string, array<string, mixed>>, rules: array<string, array<string, mixed>>} The rule data.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	private static function data(): array {
		if (self::$data === null) {
			self::$data = json_decode((string) file_get_contents(self::DATA_FILE), true, 32, JSON_THROW_ON_ERROR);
		}

		return self::$data;
	}//end data()

	/**
	 * The declared rules.
	 *
	 * @return array<string, array<string, mixed>> Rules keyed by name.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	public function getRules(): array {
		return self::data()['rules'];
	}//end getRules()

	/**
	 * The payload fields a rule may address, as schema properties.
	 *
	 * @return array<string, array<string, string|array<string, string>>> Property name => JSON-schema fragment.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	public function payloadProperties(): array {
		return self::data()['payloadProperties'];
	}//end payloadProperties()

	/**
	 * The rule set as the schema array the dialect validator consumes.
	 *
	 * @return array<string, mixed> `properties` plus `x-openregister-notifications`.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	public function asSchemaArray(): array {
		return [
			'properties' => $this->payloadProperties(),
			'x-openregister-notifications' => $this->getRules(),
		];
	}//end asSchemaArray()

	/**
	 * A synthetic Schema carrying the rules, for dispatchWithSchema().
	 *
	 * @return Schema The synthetic schema.
	 *
	 * @spec openspec/specs/flow-task-projections/spec.md#requirement-task-lifecycle-delivery-is-automatic-and-declarative
	 */
	#[\Override]
	public function buildSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug(self::SLUG);
		$schema->setTitle('Task');
		$schema->setProperties($this->payloadProperties());
		$schema->setConfiguration(['x-openregister-notifications' => $this->getRules()]);

		return $schema;
	}//end buildSchema()
}//end class
