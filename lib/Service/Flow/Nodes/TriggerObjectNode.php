<?php

/**
 * An entry point: this flow starts when an object event fires.
 *
 * A trigger is not a step. Nothing in a run "executes" it — it is where the
 * run BEGINS, and by the time any item reaches this node the trigger has
 * already happened. It is a node so that the thing which starts a flow is
 * visible on the canvas next to everything else the flow does, and so that a
 * flow can have SEVERAL entry points, which four columns on the flow row
 * cannot express.
 *
 * ONE EVENT, ONE REGISTER, ONE SCHEMA
 * -----------------------------------
 * A trigger names exactly one event type on exactly one register/schema pair,
 * and `validateConfig()` refuses anything else. That is a deliberate narrowing,
 * for a reason that is about the DATA and not about the lookup:
 *
 *   objects of different schemas do not carry the same JSON.
 *
 * A trigger that admitted two schemas would hand the next node two different
 * shapes under one name, and the node would read the fields it knows from
 * whichever shape happened to arrive. That does not fail — it half-works, on
 * the subset of fields the two shapes share, which is the worst outcome
 * available. Normalising differing shapes is a mapping node's job, downstream,
 * where it is written down and can be read.
 *
 * A flow that must react to two schemas therefore carries two trigger nodes,
 * each with its own mapping, converging on a common path. That is more to
 * author and it is honest about what is happening.
 *
 * The narrowing also happens to make the matching cheap — an exact triple
 * rather than a set intersection — which is what lets the resolver answer
 * "which flows want this event" without opening every flow document. That is a
 * consequence, not the reason.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Rules\RuleScope;

/**
 * Starts the flow when an object is created, updated or deleted.
 */
class TriggerObjectNode extends TriggerNodeBase implements TriggerObjectNodeInterface, IFlowNodeConfigForm {

	/**
	 * The object events a trigger may name.
	 *
	 * Deliberately a closed list. An event name the engine never fires is a
	 * trigger that is saved, looks configured, and can never start anything —
	 * the failure mode a trigger cannot afford, because nothing happening looks
	 * exactly like nothing needing to happen.
	 *
	 * It is the Object group of the event catalog (EventCatalogService), the
	 * list the node form offers, and every one of them is fired by
	 * FlowTriggerListener; a test holds the two lists equal.
	 *
	 * @var array<int, string>
	 */
	public const EVENTS = [
		'object.created',
		'object.updated',
		'object.deleted',
		'object.locked',
		'object.unlocked',
		'object.reverted',
		'object.transitioned',
		'object.noteAdded',
		'object.noteEdited',
		'object.noteDeleted',
	];

	/**
	 * The note visibilities a `visibility` filter may name.
	 *
	 * @var array<int, string>
	 */
	public const NOTE_VISIBILITIES = ['internal', 'public'];

	/**
	 * The lists a `transition` filter may hold, each matched against the transition's own value.
	 *
	 * @var array<int, string>
	 */
	public const TRANSITION_LISTS = ['actions', 'from', 'to'];

	/**
	 * Each event-bound filter key and the one event it belongs to.
	 *
	 * @var array<string, string>
	 */
	private const FILTER_EVENTS = [
		'visibility' => 'object.noteAdded',
		'transition' => 'object.transitioned',
		'changedFields' => 'object.updated',
	];

	/**
	 * The node type.
	 *
	 * @return string The id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister.trigger-object';
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('When an object changes');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t(
			'Start the flow when one kind of object is created, updated or deleted. '
			. 'One event, one register, one schema — use a mapping node to normalise other shapes.'
		);

	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/play.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an object trigger.
	 *
	 * `scope` ({ property, value }) says which objects of the schema the flow
	 * is about, for the rule inventory; it does not narrow what fires.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['event', 'register', 'schema', 'scope', 'transition', 'changedFields', 'visibility', 'ignoreWritesFrom'];
	}//end configKeys()

	/**
	 * The event, register and schema the trigger listens to, each required.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	#[\Override]
	public function configForm(): array {
		$single = $this->l10n->t(
			'There is no "any" choice on purpose: a trigger names exactly one event, register and '
				. 'schema, so the flows an object change starts can be found without opening every flow.'
		);

		return [
			$this->eventField(single: $single),
			$this->registerField(single: $single),
			$this->schemaField(),
			...$this->filterFields(),
		];
	}//end configForm()

	/**
	 * The optional filter fields: lists of names and keyed structures.
	 *
	 * Declared as `list` and `object` so the editor draws a chip list and a
	 * JSON area for an UNSET key, not a text box whose string validateConfig()
	 * refuses. None is required: leaving one out matches every value.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function filterFields(): array {
		$types  = ['scope' => 'object', 'changedFields' => 'list', 'transition' => 'object', 'ignoreWritesFrom' => 'list'];
		$labels = $this->filterLabels();
		$helps  = $this->filterHelps();
		$fields = [];
		foreach ($types as $key => $type) {
			$fields[] = ['key' => $key, 'label' => $labels[$key], 'type' => $type, 'help' => $helps[$key]];
		}

		return $fields;
	}//end filterFields()

	/**
	 * The translated label of each optional filter field, by config key.
	 *
	 * @return array<string, string> The labels.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function filterLabels(): array {
		return [
			'scope'            => $this->l10n->t('Scope'),
			'changedFields'    => $this->l10n->t('Changed fields'),
			'transition'       => $this->l10n->t('Transition'),
			'ignoreWritesFrom' => $this->l10n->t('Ignore writes from'),
		];
	}//end filterLabels()

	/**
	 * The translated help text of each optional filter field, by config key.
	 *
	 * @return array<string, string> The help texts.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function filterHelps(): array {
		return [
			'scope'            => $this->l10n->t('Which objects of the schema the flow is about, as {"property": "status", "value": "open"}. '
				. 'It is recorded for the overview of rules and does not narrow what starts the flow.'),
			'changedFields'    => $this->l10n->t('For "object updated": start only when one of these properties changed. '
				. 'Leave empty for every update.'),
			'transition'       => $this->l10n->t('For "object transitioned": lists of names, as {"actions": [..], "from": [..], "to": [..]}. '
				. 'Leave empty for every transition.'),
			'ignoreWritesFrom' => $this->l10n->t('Flows whose own writes do not start this one, by slug or id, '
				. 'so two flows cannot keep starting each other.'),
		];
	}//end filterHelps()

	/**
	 * The `event` field of the form.
	 *
	 * @param string $single The help shared by every subject field.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function eventField(string $single): array {
		return [
			'key' => 'event',
			'label' => $this->l10n->t('Event'),
			'type' => 'select',
			'help' => $this->l10n->t('Which change starts the flow. This '
				. 'trigger fires on an object being created, updated or deleted.').' '.$single,
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/flow/event-catalog',
		];
	}//end eventField()

	/**
	 * The `register` field of the form.
	 *
	 * @param string $single The help shared by every subject field.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function registerField(string $single): array {
		return [
			'key' => 'register',
			'label' => $this->l10n->t('Register'),
			'type' => 'select',
			'help' => $single,
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/registers',
		];
	}//end registerField()

	/**
	 * The `schema` field of the form.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function schemaField(): array {
		return [
			'key' => 'schema',
			'label' => $this->l10n->t('Schema'),
			'type' => 'select',
			'help' => $this->l10n->t('Which objects of the register the flow is about.'),
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/schemas',
		];
	}//end schemaField()

	/**
	 * All three keys are REQUIRED, and `event` must be one the engine fires.
	 *
	 * Required, not optional-with-a-default: a trigger missing its subject
	 * would either match nothing (and never fire) or match everything (and fire
	 * on every object in the instance). Neither is a defensible default, and
	 * both are silent.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the trigger does not name exactly one subject, or has a malformed scope.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->assertEvent(event: trim((string)($config['event'] ?? '')));

		$this->assertSubject(config: $config);
		$this->assertScope(config: $config);
		$this->assertTransition(config: $config);
		$this->assertChangedFields(config: $config);
		$this->assertVisibility(config: $config);
		if (array_key_exists('ignoreWritesFrom', $config) === true) {
			$this->assertNameList(names: $config['ignoreWritesFrom'], key: 'ignoreWritesFrom');
		}
	}//end validateConfig()

	/**
	 * A `visibility` filter belongs to `object.noteAdded` and names note visibilities.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the filter is on another event or names an unknown visibility.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	private function assertVisibility(array $config): void {
		if (array_key_exists('visibility', $config) === false) {
			return;
		}

		$this->assertFilterEvent(config: $config, key: 'visibility');
		$this->assertNameList(names: $config['visibility'], key: 'visibility');
		$unknown = array_diff($config['visibility'], self::NOTE_VISIBILITIES);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('"visibility" names %s; a note is one of: %s.', implode(', ', $unknown), implode(', ', self::NOTE_VISIBILITIES))
			);
		}
	}//end assertVisibility()

	/**
	 * Refuse a trigger that does not name one register and one schema.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the register or the schema is missing.
	 */
	private function assertSubject(array $config): void {
		foreach (['register', 'schema'] as $key) {
			if (trim((string)($config[$key] ?? '')) === '') {
				throw new InvalidArgumentException(
					sprintf(
						'An object trigger must name one "%s". A trigger with no %s either matches nothing '
						. 'and never fires, or matches everything — and both are silent.',
						$key,
						$key
					)
				);
			}
		}
	}//end assertSubject()

	/**
	 * A `transition` filter belongs to `object.transitioned` and holds only non-empty lists of names.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the filter is on another event or malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-object-trigger-can-start-a-flow-on-a-state-change
	 */
	private function assertTransition(array $config): void {
		if (array_key_exists('transition', $config) === false) {
			return;
		}

		$this->assertFilterEvent(config: $config, key: 'transition');

		$filter = $config['transition'];
		if (is_array($filter) === false || ($filter !== [] && array_is_list($filter) === true)) {
			throw new InvalidArgumentException(
				'A "transition" filter is an object of lists: {"actions": [..], "from": [..], "to": [..]}. '
				. 'An empty object starts the flow on every transition.'
			);
		}

		$this->assertTransitionLists(filter: $filter);
	}//end assertTransition()

	/**
	 * Refuse a transition list that is unknown or not a list of names.
	 *
	 * @param array<string, mixed> $filter The `transition` filter.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a list is unknown or malformed.
	 */
	private function assertTransitionLists(array $filter): void {
		foreach ($filter as $list => $names) {
			if (in_array($list, self::TRANSITION_LISTS, true) === false) {
				throw new InvalidArgumentException(
					sprintf('A "transition" filter has no "%s" list; it holds: %s.', $list, implode(', ', self::TRANSITION_LISTS))
				);
			}

			$this->assertNameList(names: $names, key: 'transition.' . $list);
		}
	}//end assertTransitionLists()

	/**
	 * A `changedFields` list belongs to `object.updated` and names properties as strings.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the list is on another event or malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private function assertChangedFields(array $config): void {
		if (array_key_exists('changedFields', $config) === false) {
			return;
		}

		$this->assertFilterEvent(config: $config, key: 'changedFields');
		$this->assertNameList(names: $config['changedFields'], key: 'changedFields');
	}//end assertChangedFields()

	/**
	 * Refuse a filter on an event that cannot carry it.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 * @param string               $key    The filter key, one of FILTER_EVENTS.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the trigger names another event than the filter's own.
	 */
	private function assertFilterEvent(array $config, string $key): void {
		$event = self::FILTER_EVENTS[$key];
		if (trim((string)($config['event'] ?? '')) !== $event) {
			throw new InvalidArgumentException(
				sprintf('"%s" filters %s only; this trigger names "%s".', $key, $event, trim((string)($config['event'] ?? '')))
			);
		}
	}//end assertFilterEvent()

	/**
	 * Refuse a list that is empty, not a list, or holds anything but non-blank strings.
	 *
	 * @param mixed  $names The list.
	 * @param string $key   The key it sits under, for the message.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the list is not a non-empty list of names.
	 */
	private function assertNameList(mixed $names, string $key): void {
		if (self::isNonEmptyList(value: $names) === false) {
			throw new InvalidArgumentException(
				sprintf('"%s" must be a non-empty list of names. Leave it out to match every value.', $key)
			);
		}

		foreach ($names as $name) {
			if (self::isFilledName(name: $name) === false) {
				throw new InvalidArgumentException(sprintf('"%s" holds only non-blank names.', $key));
			}
		}
	}//end assertNameList()

	/**
	 * Whether a name is a non-blank string.
	 *
	 * @param mixed $name The name.
	 *
	 * @return bool True for a usable name.
	 */
	private static function isFilledName(mixed $name): bool {
		return is_string($name) === true && trim($name) !== '';
	}//end isFilledName()

	/**
	 * Whether a value is a list with at least one entry.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a non-empty list.
	 */
	private static function isNonEmptyList(mixed $value): bool {
		return is_array($value) === true && $value !== [] && array_is_list($value) === true;
	}//end isNonEmptyList()

	/**
	 * Refuse a missing event, or one the engine never fires.
	 *
	 * @param string $event The trimmed `event`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the event is empty or unknown.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-trigger-is-a-node-and-a-flow-may-carry-several
	 */
	private function assertEvent(string $event): void {
		if ($event === '') {
			throw new InvalidArgumentException(
				'An object trigger must name an "event" — one of: ' . implode(', ', self::EVENTS)
			);
		}

		if (in_array($event, self::EVENTS, true) === false) {
			throw new InvalidArgumentException(
				sprintf('Unknown trigger event "%s". The engine fires: %s.', $event, implode(', ', self::EVENTS))
			);
		}
	}//end assertEvent()

	/**
	 * Refuse a declared `scope` that is not one property and one scalar value.
	 *
	 * @param array $config The node configuration.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the scope is malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function assertScope(array $config): void {
		if (array_key_exists('scope', $config) === true
			&& (new RuleScope())->fromDeclaration(declaration: $config) === null
		) {
			throw new InvalidArgumentException(
				'An object trigger scope names one "property" and one scalar "value", for example '
				. '{"property": "caseType", "value": "<uuid>"}.'
			);
		}
	}//end assertScope()
}//end class
