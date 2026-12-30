<?php

/**
 * FlowTriggerFilter: whether a flow's object trigger accepts one firing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Flow\Nodes\TriggerObjectNode;

/**
 * The second, in-memory check after the trigger index.
 *
 * The index matches a firing on event, register and schema only. A trigger
 * node can narrow further: a `transition` filter on `object.transitioned`
 * (action, from, to), a `changedFields` list on `object.updated`, a
 * `visibility` list on `object.noteAdded`, and on any event an
 * `ignoreWritesFrom` list of flows whose own writes do not start it. This
 * answers whether ANY of the flow's object triggers for the event accepts the
 * firing's context.
 *
 * A flow with no object trigger for the event — a flow still on the legacy
 * trigger column — is accepted, exactly as before this filter existed.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowTriggerFilter {

	/**
	 * The context key under which the trigger service names the flow whose trigger is checked.
	 */
	public const HOLDER = 'triggerFlow';

	/**
	 * Constructor.
	 *
	 * @param FlowLocator|null $locator Resolves an `ignoreWritesFrom` slug in the holder flow's organisation; without it only uuids match.
	 */
	public function __construct(
		private readonly ?FlowLocator $locator=null,
	) {
	}//end __construct()

	/**
	 * The events whose trigger nodes can narrow with a filter.
	 *
	 * @var array<int, string>
	 */
	public const FILTERED_EVENTS = ['object.transitioned', 'object.updated', 'object.noteAdded'];

	/**
	 * Whether a firing needs the flow's published graph to be judged.
	 *
	 * Only a filtered event, or a change a flow run wrote (`ignoreWritesFrom`),
	 * can be refused; every other firing is accepted without reading the graph.
	 *
	 * @param string               $event   The event id that fired.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function needsGraph(string $event, array $context): bool {
		return in_array($event, self::FILTERED_EVENTS, true) === true
			|| trim((string)($context[FlowFiringOrigin::FLOW] ?? '')) !== '';
	}//end needsGraph()

	/**
	 * Whether the flow should start for this firing.
	 *
	 * @param array<string, mixed>|null $graph   The flow's published graph, or null when unknown.
	 * @param FlowTrigger               $trigger The firing: the event id that fired and its context.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function accepts(?array $graph, FlowTrigger $trigger): bool {
		$triggers = $this->objectTriggersFor(graph: ($graph ?? []), event: $trigger->event);

		return $triggers === [] || $this->anyTriggerAccepts(triggers: $triggers, context: $trigger->context);
	}//end accepts()

	/**
	 * Whether at least one of the triggers' filters accepts the context.
	 *
	 * @param array<int, array<string, mixed>> $triggers The trigger configs.
	 * @param array<string, mixed>             $context  The firing's context.
	 *
	 * @return bool
	 */
	private function anyTriggerAccepts(array $triggers, array $context): bool {
		foreach ($triggers as $config) {
			if ($this->triggerAccepts(config: $config, context: $context) === true) {
				return true;
			}
		}

		return false;
	}//end anyTriggerAccepts()

	/**
	 * The configs of the graph's object triggers that name this event.
	 *
	 * @param array<string, mixed> $graph The graph.
	 * @param string               $event The event id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function objectTriggersFor(array $graph, string $event): array {
		$nodes   = array_filter((array)($graph['nodes'] ?? []), $this->isObjectTrigger(...));
		$configs = array_map($this->configOf(...), $nodes);

		return array_values(array_filter($configs, fn (array $config): bool => $this->namesEvent(config: $config, event: $event)));
	}//end objectTriggersFor()

	/**
	 * Whether a graph node is an object trigger.
	 *
	 * @param mixed $node The graph node.
	 *
	 * @return bool
	 */
	private function isObjectTrigger(mixed $node): bool {
		return is_array($node) === true && (string)($node['type'] ?? '') === FlowTriggerDerivation::OBJECT_TRIGGER;
	}//end isObjectTrigger()

	/**
	 * The config of a trigger node.
	 *
	 * @param array<string, mixed> $node The trigger node.
	 *
	 * @return array<string, mixed>
	 */
	private function configOf(array $node): array {
		return (array)($node['config'] ?? []);
	}//end configOf()

	/**
	 * Whether a trigger config names the event.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 * @param string               $event  The event id.
	 *
	 * @return bool
	 */
	private function namesEvent(array $config, string $event): bool {
		return trim((string)($config['event'] ?? '')) === $event;
	}//end namesEvent()

	/**
	 * Whether one trigger's filters accept the context.
	 *
	 * @param array<string, mixed> $config  The trigger config.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool
	 */
	private function triggerAccepts(array $config, array $context): bool {
		if ($this->writtenByIgnoredFlow(config: $config, context: $context) === true) {
			return false;
		}

		if ($this->visibilityAccepts(config: $config, context: $context) === false) {
			return false;
		}

		if ($this->transitionFilterAccepts(config: $config, context: $context) === false) {
			return false;
		}

		return $this->changedFieldsFilterAccepts(config: $config, context: $context);
	}//end triggerAccepts()

	/**
	 * Whether the trigger's `transition` filter, when it has one, accepts the firing.
	 *
	 * @param array<string, mixed> $config  The trigger config.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool True when there is no filter or the transition matches it.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function transitionFilterAccepts(array $config, array $context): bool {
		if (is_array($config['transition'] ?? null) === false) {
			return true;
		}

		return $this->transitionAccepts(filter: $config['transition'], context: $context);
	}//end transitionFilterAccepts()

	/**
	 * Whether the trigger's `changedFields` filter, when it has one, accepts the firing.
	 *
	 * @param array<string, mixed> $config  The trigger config.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool True when there is no filter or a watched field changed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	private function changedFieldsFilterAccepts(array $config, array $context): bool {
		if (is_array($config['changedFields'] ?? null) === false) {
			return true;
		}

		return $this->changedFieldsAccept(watched: $config['changedFields'], context: $context);
	}//end changedFieldsFilterAccepts()

	/**
	 * Whether the trigger's `visibility` filter, when it has one, lists the firing's visibility.
	 *
	 * @param array<string, mixed> $config  The trigger config.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool True when there is no filter or the visibility is listed.
	 */
	private function visibilityAccepts(array $config, array $context): bool {
		if (is_array($config['visibility'] ?? null) === false) {
			return true;
		}

		return in_array((string)($context['visibility'] ?? ''), $config['visibility'], true);
	}//end visibilityAccepts()

	/**
	 * Whether the change was written by a run of a flow the trigger ignores.
	 *
	 * @param array<string, mixed> $config  The trigger config.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool True when the writing flow is listed in `ignoreWritesFrom`.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	private function writtenByIgnoredFlow(array $config, array $context): bool {
		$writer = trim((string)($context[FlowFiringOrigin::FLOW] ?? ''));
		if ($writer === '' || is_array($config['ignoreWritesFrom'] ?? null) === false) {
			return false;
		}

		return $this->listsWriter(references: $config['ignoreWritesFrom'], context: $context);
	}//end writtenByIgnoredFlow()

	/**
	 * Whether one of the `ignoreWritesFrom` entries names the flow that wrote the change.
	 *
	 * @param array<int|string, mixed> $references The trigger's `ignoreWritesFrom` list.
	 * @param array<string, mixed>     $context    The firing's context.
	 *
	 * @return bool True when a scalar entry names the writing flow.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-trigger-origin/spec.md
	 */
	private function listsWriter(array $references, array $context): bool {
		foreach ($references as $reference) {
			if (is_scalar($reference) === true && $this->namesWriter(reference: trim((string)$reference), context: $context) === true) {
				return true;
			}
		}

		return false;
	}//end listsWriter()

	/**
	 * Whether one `ignoreWritesFrom` entry, a uuid or a slug, names the flow that wrote the change.
	 *
	 * A slug is looked up the way a step reference is: in the organisation and app of the flow that holds the trigger.
	 *
	 * @param string               $reference The entry.
	 * @param array<string, mixed> $context   The firing's context, with the writer and the holder flow.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-a-flow-reference-may-be-a-slug
	 */
	private function namesWriter(string $reference, array $context): bool {
		if ($reference === '') {
			return false;
		}

		if (strtolower($reference) === self::writerOf(context: $context)) {
			return true;
		}

		return $this->resolvesToWriter(reference: $reference, context: $context);
	}//end namesWriter()

	/**
	 * The flow that wrote the change, lowercase, or '' when no flow did.
	 *
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return string
	 */
	private static function writerOf(array $context): string {
		return strtolower(trim((string)($context[FlowFiringOrigin::FLOW] ?? '')));
	}//end writerOf()

	/**
	 * Whether a flow reference resolves, from the holder flow, to the writer flow.
	 *
	 * @param string               $reference The entry.
	 * @param array<string, mixed> $context   The firing's context, with the writer and the holder flow.
	 *
	 * @return bool
	 */
	private function resolvesToWriter(string $reference, array $context): bool {
		$holder = trim((string)($context[self::HOLDER] ?? ''));
		if ($this->locator === null || $holder === '') {
			return false;
		}

		return $this->locator->resolveFlowReference(reference: $reference, fromFlowId: $holder) === self::writerOf(context: $context);
	}//end resolvesToWriter()

	/**
	 * Every list the filter holds contains the transition's own value.
	 *
	 * @param array<string, mixed> $filter  The `transition` filter.
	 * @param array<string, mixed> $context The firing's context: `action`, `from`, `to`.
	 *
	 * @return bool
	 */
	private function transitionAccepts(array $filter, array $context): bool {
		$values = ['actions' => 'action', 'from' => 'from', 'to' => 'to'];
		foreach (TriggerObjectNode::TRANSITION_LISTS as $list) {
			if (array_key_exists($list, $filter) === false) {
				continue;
			}

			$value = (string)($context[$values[$list]] ?? '');
			if (in_array($value, (array)$filter[$list], true) === false) {
				return false;
			}
		}

		return true;
	}//end transitionAccepts()

	/**
	 * At least one watched field is among the fields that changed.
	 *
	 * No `changedFields` on the context (an update without its old version)
	 * proves nothing changed, so a watching trigger does not start.
	 *
	 * @param array<int, mixed>    $watched The watched property names.
	 * @param array<string, mixed> $context The firing's context.
	 *
	 * @return bool
	 */
	private function changedFieldsAccept(array $watched, array $context): bool {
		$changed = $context['changedFields'] ?? [];
		if (is_array($changed) === false) {
			return false;
		}

		return array_intersect(array_map('strval', $watched), array_map('strval', $changed)) !== [];
	}//end changedFieldsAccept()
}//end class
