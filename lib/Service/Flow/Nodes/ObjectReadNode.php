<?php

/**
 * Reads register objects into a flow.
 *
 * The counterpart to {@see ObjectWriteNode}, and until now the missing half: a
 * flow could create, patch and delete objects and had no way to ask a QUESTION
 * about them. The live catalogue carried fourteen node types and exactly one
 * object-shaped step, the write (ConductionNL/openregister#2235).
 *
 * The motivating case is a reaper. hydra's sequencer takes a per-issue lock as
 * an object write with `onConflict: fail`, which is a real mutual-exclusion
 * primitive since #2215 — but a crashed run leaves its lock behind, and the
 * scheduled flow that would clear stale ones has to begin by LISTING them.
 * Without a read step that flow cannot be written at all, and the workarounds
 * are worse than the gap: calling OpenRegister's own REST API back through
 * `openconnector.source-call` leaves the process, re-authenticates and crosses
 * an HTTP boundary to read a table it is already sitting on top of.
 *
 * SAME GUARDS AS THE WRITE, FOR THE SAME REASON
 * ---------------------------------------------
 * A flow is authored data. If a flow could READ past RBAC then authoring one
 * would be a disclosure escalation, exactly as writing past it would be a
 * privilege escalation. So the read runs as `context.triggeredBy` — no system
 * user, no owner named in the step's own configuration — and a run with no
 * resolvable owner reads nothing and says why.
 *
 * A failure throws rather than yielding an empty result. "No objects matched"
 * and "the read did not happen" are different answers, and a reaper that reads
 * the second as the first quietly stops reaping.
 *
 * The same distinction applies BEFORE the read: a filter whose placeholder
 * renders empty asked a different question from the one it was authored to
 * ask, so it throws too. See {@see renderFilters()} — that is the shape hydra's
 * lock reaper was dormant in for weeks while every run reported `completed`.
 *
 * TWO OUTPUT SHAPES, AND THE DEFAULT IS THE NARROWER ONE
 * ------------------------------------------------------
 * By default the matches land as a LIST under `output`, which is right for
 * "how many are there" and "is there any" — questions that are one decision.
 * With `fanOut: true` the step emits ONE ITEM PER OBJECT instead, which is what
 * lets the rest of the engine act on them: every other node works per item, and
 * nothing expands a list inside an item's json back into items
 * (`openregister.loop` batches the items on the walk, not the entries of a
 * field). A reaper needs the second shape, and with the first its delete step
 * fails with "the match value for uuid could not be resolved from the item".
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
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowReadOnly;
use RuntimeException;
use UnexpectedValueException;

/**
 * Reads objects from a register into the run.
 *
 * It only reads, so a dry run performs it ({@see IFlowReadOnly}).
 */
class ObjectReadNode extends ObjectNodeBase implements IFlowNode, ObjectReadNodeInterface, IFlowNodeConfigKeys, IFlowNodeTaxonomy,
	IFlowNodeConfigForm, IFlowReadOnly
{

	/**
	 * The step type.
	 *
	 * @var string
	 */
	public const NODE_ID = 'openregister.object-read';

	/**
	 * Where the results land when the step names no `output`.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTPUT_KEY = 'objects';

	/**
	 * Resolves the step's run and reads each item's objects.
	 *
	 * @var ObjectReadReader
	 */
	private readonly ObjectReadReader $reader;

	/**
	 * Constructor.
	 *
	 * @param ObjectNodeSources    $sources      Object reads (RBAC-enforcing) and the register and schema mappers.
	 * @param ObjectReadOwner      $owner        Resolves the run's acting user.
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 */
	public function __construct(
		ObjectNodeSources $sources,
		ObjectReadOwner $owner,
		private readonly FlowNodePresentation $presentation,
	) {
		$this->reader = new ObjectReadReader(sources: $sources, owner: $owner, presentation: $presentation);
	}//end __construct()

	/**
	 * The step type.
	 *
	 * @return string The id.
	 */
	#[\Override]
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Palette name.
	 *
	 * @return string The display name.
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->presentation->l10n->t('Read objects');
	}//end getDisplayName()

	/**
	 * Palette description.
	 *
	 * @return string The description.
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->presentation->l10n->t('Find objects in a register and put them on the item.');
	}//end getDescription()

	/**
	 * Palette icon.
	 *
	 * @return string The icon URL.
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->presentation->urls->imagePath('core', 'actions/search.svg');
	}//end getIcon()

	/**
	 * The config vocabulary of an object-read step.
	 *
	 * @return array<int, string> The accepted config keys.
	 *
	 * @spec openspec/specs/flow-preflight/spec.md
	 */
	#[\Override]
	public function configKeys(): array {
		return ['register', 'schema', 'filters', 'fanOut', 'limit', 'paged', 'output'];
	}//end configKeys()

	/**
	 * The fields of an object-read step.
	 *
	 * `filters` is keyed by the schema's own property names, a shape the field
	 * vocabulary cannot describe: it stays in the JSON pane.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/specs/openapi-generation/spec.md
	 */
	#[\Override]
	public function configForm(): array {
		return (new ObjectReadForm(presentation: $this->presentation))->fields();
	}//end configForm()

	/**
	 * Refuse a step that cannot name what it reads.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When register or schema is missing, or filters are malformed.
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		if (trim((string)($config['register'] ?? '')) === '') {
			throw new UnexpectedValueException($this->presentation->l10n->t('An object-read step needs a register.'));
		}

		if (trim((string)($config['schema'] ?? '')) === '') {
			throw new UnexpectedValueException($this->presentation->l10n->t('An object-read step needs a schema.'));
		}

		$this->assertOptionShapes(config: $config);

	}//end validateConfig()

	/**
	 * Refuse filters that are not an object and a `paged` flag that is not a boolean.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When an option has the wrong shape.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-object-read-step-can-read-one-page-per-repeat-pass
	 */
	private function assertOptionShapes(array $config): void {
		if (array_key_exists('filters', $config) === true && is_array($config['filters']) === false) {
			throw new UnexpectedValueException($this->presentation->l10n->t('An object-read step\'s filters must be an object.'));
		}

		if (array_key_exists('paged', $config) === true && is_bool($config['paged']) === false) {
			throw new UnexpectedValueException($this->presentation->l10n->t('"paged" is true or false.'));
		}
	}//end assertOptionShapes()

	/**
	 * Read once per item, putting the results on each.
	 *
	 * One read per item, not one for the whole batch, because the filters are
	 * templated from the item — two items asking different questions must get
	 * their own answers. It is the same contract every other item-driven node
	 * follows.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The items, each with the read's results added.
	 *
	 * @throws RuntimeException When the run has no resolvable owner.
	 * @throws UnexpectedValueException When the register or schema does not resolve.
	 */
	public function execute(FlowNodeCall $call): array {
		$items = $call->items;
		$config = $call->config;
		$context = $call->context;
		return $this->readEach(step: new NodeInvocation(items: $items, config: $config, context: $context));
	}//end execute()

	/**
	 * Read once per item; see {@see self::execute()}.
	 *
	 * @param NodeInvocation $step The items, the step configuration and the run metadata.
	 *
	 * @return array The items, each with the read's results added.
	 *
	 * @throws RuntimeException When the run has no resolvable owner.
	 * @throws UnexpectedValueException When the register or schema does not resolve.
	 */
	private function readEach(NodeInvocation $step): array {
		// An empty branch asks nothing. It short-circuits before the owner is
		// resolved, because there is nothing to attribute — the same contract
		// `openconnector.source-call` follows.
		if ($step->items === []) {
			return [];
		}

		$this->validateConfig(config: $step->config);
		$run = $this->reader->readRun(step: $step);

		$out = [];
		foreach (array_keys($step->items) as $index) {
			array_push($out, ...$this->itemsFor(run: $run, index: $index));
		}

		return $out;
	}//end readEach()

	/**
	 * One item's read: its results on the item, or one item per object on a fan-out.
	 *
	 * @param ObjectReadRun $run   The step's run.
	 * @param int|string    $index The item's key in the input items.
	 *
	 * @return array<int, array> The output items for this input item.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function itemsFor(ObjectReadRun $run, int|string $index): array {
		$item    = $run->step->items[$index];
		$json    = (array)($item[FlowItems::JSON] ?? []);
		$options = new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: (int)$index);
		$records = $this->reader->recordsFor(run: $run, json: $json);

		// FAN-OUT: one item per object, rather than one item holding a list.
		//
		// This exists because the list form does not COMPOSE. Every other
		// node in the engine acts per item, and nothing expands a list
		// inside an item's json back into items — `openregister.loop`
		// batches the items on the walk, not the entries of a field. So a
		// read that returns `{objects: [...]}` can be counted and branched
		// on, and cannot be acted on one row at a time.
		//
		// Which is the motivating case. A reaper reads stale locks and then
		// DELETES each one; with the list form its delete step sees one item
		// whose `uuid` is not a field, and fails with "the match value for
		// uuid could not be resolved from the item". Measured while building
		// it.
		//
		// The list stays the DEFAULT because it is the right shape for the
		// other half of the uses — "how many are there", "is there any" —
		// where fanning out would turn one decision into N.
		//
		// No matches means no items, which ends the branch — the same
		// contract `openregister.loop` has for an empty input. It is
		// not an error: "nothing to reap" is the ordinary case.
		if (($run->step->config['fanOut'] ?? false) === true) {
			return self::fannedOut(json: $json, options: $options, records: $records);
		}

		if ($this->endsPagedLoop(run: $run, json: $json, records: $records) === true) {
			return [];
		}

		$json[$this->outputKey(config: $run->step->config)] = $records;

		return [FlowItems::item(json: $json, options: $options)];
	}//end itemsFor()

	/**
	 * One output item per record, each the input item's json with the record's fields over it.
	 *
	 * @param array           $json    The input item's json.
	 * @param FlowItemOptions $options The input item's binary and index.
	 * @param array           $records The records the read found.
	 *
	 * @return array<int, array> The output items.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function fannedOut(array $json, FlowItemOptions $options, array $records): array {
		return array_values(
			array_map(static fn (array $record): array => FlowItems::item(json: array_merge($json, $record), options: $options), $records)
		);
	}//end fannedOut()

	/**
	 * Whether a paged read in a repeat step found no objects, so the loop must end.
	 *
	 * The repeat step stops when its source returns no items, and the list form returns one
	 * item whatever the list holds, so a page past the end must return none, or the loop runs
	 * to its iteration limit on a source that has run dry.
	 *
	 * @param ObjectReadRun $run     The step's run.
	 * @param array         $json    The item's record.
	 * @param array         $records The objects the page read.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-iteration/spec.md
	 */
	private function endsPagedLoop(ObjectReadRun $run, array $json, array $records): bool {
		return $records === [] && ($run->step->config['paged'] ?? false) === true && is_int($json['iteration']['index'] ?? null) === true;
	}//end endsPagedLoop()

	/**
	 * The item key a non-fan-out read lands under: `output`, or the default.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return string The key.
	 */
	private function outputKey(array $config): string {
		$key = trim((string)($config['output'] ?? ''));
		if ($key === '') {
			return self::DEFAULT_OUTPUT_KEY;
		}

		return $key;
	}//end outputKey()

}//end class
