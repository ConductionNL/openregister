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

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\IFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\IFlowReadOnly;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUser;
use OCP\IUserManager;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use RuntimeException;
use Throwable;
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
	 * How many objects one read returns when the step names no `limit`.
	 *
	 * A default rather than "everything": a reaper over a runaway lock table
	 * should process a bounded batch and come back on the next tick, not build
	 * a million-item walk in memory and time the run out.
	 *
	 * @var int
	 */
	private const DEFAULT_LIMIT = 100;

	/**
	 * The ceiling on `limit`, whatever the step asks for.
	 *
	 * @var int
	 */
	private const MAX_LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param ObjectNodeSources    $sources      Object reads (RBAC-enforcing) and the register and schema mappers.
	 * @param IUserManager         $userManager  Resolves the run owner.
	 * @param FlowNodePresentation $presentation Translations and the palette icon.
	 */
	public function __construct(
		private readonly ObjectNodeSources $sources,
		private readonly IUserManager $userManager,
		private readonly FlowNodePresentation $presentation,
	) {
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
	 * @spec openspec/changes/archive/2026-12-05-flow-node-config-forms/tasks.md
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	#[\Override]
	public function configForm(): array {
		return [
			$this->registerField(),
			$this->schemaField(),
			$this->fanOutField(),
			$this->limitField(),
			$this->pagedField(),
			$this->outputField(),
		];
	}//end configForm()

	/**
	 * The form field naming the register the objects are read from.
	 *
	 * @return array<string, mixed>
	 */
	private function registerField(): array {
		return [
			'key' => 'register',
			'label' => $this->presentation->l10n->t('Register'),
			'type' => 'select',
			'help' => $this->presentation->l10n->t('The register the objects are read from.'),
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/registers',
		];
	}//end registerField()

	/**
	 * The form field naming the schema of the objects to read.
	 *
	 * @return array<string, mixed>
	 */
	private function schemaField(): array {
		return [
			'key' => 'schema',
			'label' => $this->presentation->l10n->t('Schema'),
			'type' => 'select',
			'help' => $this->presentation->l10n->t(
				'The schema of the objects to read. The filters are edited in the JSON pane as property/value pairs; '
					. 'placeholders such as {{uuid}} are filled in from each item, and one that comes out empty fails the step.'
			),
			'required' => true,
			'optionsFrom' => '/apps/openregister/api/v1/schemas',
		];
	}//end schemaField()

	/**
	 * The form field switching between one item per object and one list on the item.
	 *
	 * @return array<string, mixed>
	 */
	private function fanOutField(): array {
		return [
			'key' => 'fanOut',
			'label' => $this->presentation->l10n->t('One item per object'),
			'type' => 'boolean',
			'help' => $this->presentation->l10n->t(
				'Emit each object as its own item, so the next steps act on every one. Off, the matches land as one '
					. 'list on the item.'
			),
		];
	}//end fanOutField()

	/**
	 * The form field capping how many objects one read returns.
	 *
	 * @return array<string, mixed>
	 */
	private function limitField(): array {
		return [
			'key' => 'limit',
			'label' => $this->presentation->l10n->t('At most this many objects'),
			'type' => 'number',
			'help' => $this->presentation->l10n->t('Defaults to 100, and is capped at 1000.'),
		];
	}//end limitField()

	/**
	 * The form field that makes the read one page of a repeat step.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-object-read-pages/specs/flow-engine/spec.md
	 */
	private function pagedField(): array {
		return [
			'key' => 'paged',
			'label' => $this->presentation->l10n->t('Read one page per pass'),
			'type' => 'boolean',
			'help' => $this->presentation->l10n->t(
				'Inside a repeat step: pass 0 reads the first "limit" objects, pass 1 the next ones, and so on, '
					. 'so a run over every object holds one page at a time. An empty page ends the repeat.'
			),
		];
	}//end pagedField()

	/**
	 * The form field naming the item key a non-fan-out list lands under.
	 *
	 * @return array<string, mixed>
	 */
	private function outputField(): array {
		return [
			'key' => 'output',
			'label' => $this->presentation->l10n->t('Put the list under'),
			'type' => 'text',
			'help' => $this->presentation->l10n->t('Without "One item per object": the item field the list lands in. Defaults to "objects".'),
		];
	}//end outputField()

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
	 * @spec openspec/changes/flow-object-read-pages/specs/flow-engine/spec.md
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
		$run = $this->readRun(step: $step);

		$out = [];
		foreach (array_keys($step->items) as $index) {
			array_push($out, ...$this->itemsFor(run: $run, index: $index));
		}

		return $out;
	}//end readEach()

	/**
	 * The step's run: its owner, register and schema, resolved once for every item.
	 *
	 * @param NodeInvocation $step The items, the step configuration and the run metadata.
	 *
	 * @return ObjectReadRun
	 *
	 * @throws RuntimeException When the run has no resolvable owner.
	 * @throws UnexpectedValueException When the register or schema does not resolve.
	 */
	private function readRun(NodeInvocation $step): ObjectReadRun {
		$owner    = $this->resolveOwner(context: $step->context);
		$register = $this->resolveRegister(config: $step->config);
		return new ObjectReadRun(
			step: $step,
			owner: $owner,
			register: $register,
			schema: $this->resolveSchema(config: $step->config, register: $register)
		);
	}//end readRun()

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
		$records = $this->read(query: $this->queryFor(run: $run, json: $json), owner: $run->owner);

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
			return array_values(
				array_map(static fn (array $record): array => FlowItems::item(json: array_merge($json, $record), options: $options), $records)
			);
		}

		$json[$this->outputKey(config: $run->step->config)] = $records;

		return [FlowItems::item(json: $json, options: $options)];
	}//end itemsFor()

	/**
	 * One item's query: the run's register and schema, the filters rendered from the item, and the cap.
	 *
	 * @param ObjectReadRun $run  The step's run.
	 * @param array         $json The item's record.
	 *
	 * @return ObjectReadQuery
	 *
	 * @throws RuntimeException When a filter placeholder renders empty.
	 */
	private function queryFor(ObjectReadRun $run, array $json): ObjectReadQuery {
		return new ObjectReadQuery(
			register: $run->register,
			schema: $run->schema,
			filters: $this->renderFilters(config: $run->step->config, json: $json),
			page: new ListQuery(
				limit: $this->limitFrom(config: $run->step->config),
				offset: $this->pageOffset(config: $run->step->config, json: $json)
			)
		);
	}//end queryFor()

	/**
	 * Where a paged read starts: the repeat pass it is on times the page size.
	 *
	 * A read that is not paged, or that runs outside a repeat step, starts at 0.
	 *
	 * @param array $config The step configuration.
	 * @param array $json   The item the read runs for; a repeat step puts `iteration.index` on it.
	 *
	 * @return int The offset of the first object to read.
	 *
	 * @spec openspec/changes/flow-object-read-pages/specs/flow-engine/spec.md
	 */
	private function pageOffset(array $config, array $json): int {
		$pass = ($json['iteration']['index'] ?? 0);
		if (($config['paged'] ?? false) !== true || is_int($pass) === false) {
			return 0;
		}

		return max(0, $pass) * $this->limitFrom(config: $config);
	}//end pageOffset()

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

	/**
	 * Render the step's filters, refusing any placeholder that comes out empty.
	 *
	 * A FILTER IS A QUESTION, AND AN EMPTY ONE IS STILL A QUESTION.
	 * ------------------------------------------------------------
	 * `FlowValueTemplate::render()` cannot fail: a path the item does not carry
	 * resolves to null and substitutes as the empty string. For a written FIELD
	 * that is a deliberate narrowing, governed by `onMissing`. For a filter it
	 * is a silent change of meaning — `"ZZ issue-lock {{repo}}"` becomes
	 * `"ZZ issue-lock "`, which matches nothing, and the step then returns zero
	 * rows and reports success.
	 *
	 * That is not hypothetical. hydra's lock reaper is a scheduled flow whose
	 * filter interpolated `{{repo}}`, and a schedule tick's payload is only
	 * `{flowId, scheduledAt}` — so under its own trigger the filter always
	 * rendered empty and the reaper swept nothing, every run `completed`. It
	 * reaped correctly whenever a human passed `repo` in a test payload, which
	 * is exactly what kept it hidden.
	 *
	 * So an unfilled placeholder throws here, the same way
	 * `ObjectWriteNode::findMatch()` refuses an unfilled MATCH key: a guard
	 * that gets weaker when its input is missing is not a guard. `null` and the
	 * empty string count as unfilled alongside an absent path, because all
	 * three render identically — a computed field whose expression returned
	 * null is present in the record and just as empty.
	 *
	 * A step that genuinely wants "everything" says so by authoring no filter,
	 * which is a different sentence from one whose filter did not render.
	 *
	 * @param array $config The step configuration.
	 * @param array $json The current item's record.
	 *
	 * @return array The rendered filters.
	 *
	 * @throws RuntimeException When a filter placeholder renders empty.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function renderFilters(array $config, array $json): array {
		$rendered = FlowValueTemplate::renderTracked(
			value: (array)($config['filters'] ?? []),
			json: $json
		);

		if ($rendered['unresolved'] !== []) {
			throw $this->unrenderedFilter(unresolved: $rendered['unresolved']);
		}

		return (array)$rendered['value'];
	}//end renderFilters()

	/**
	 * The refusal for filter placeholders that rendered empty.
	 *
	 * @param array<int, string> $unresolved The placeholder paths that resolved to nothing.
	 *
	 * @return RuntimeException
	 */
	private function unrenderedFilter(array $unresolved): RuntimeException {
		return new RuntimeException(
			$this->presentation->l10n->t(
				'The object-read step\'s filter could not be rendered: %s resolved to nothing on this item. '
				. 'A filter that renders empty matches nothing, so the step would report success having read no objects.',
				[implode(', ', $unresolved)]
			)
		);
	}//end unrenderedFilter()

	/**
	 * Perform one read as the run owner.
	 *
	 * A failure THROWS rather than returning an empty list. "No objects
	 * matched" and "the read did not happen" are different answers, and a
	 * caller that cannot tell them apart — a reaper, a guard, a count — will
	 * read the second as the first and quietly do nothing.
	 *
	 * @param ObjectReadQuery $query The resolved register and schema, the rendered filters and the cap.
	 * @param IUser           $owner The run owner, whose RBAC applies.
	 *
	 * @return array<int, array> The matched objects, as plain records.
	 *
	 * @throws RuntimeException When the read itself fails.
	 */
	private function read(ObjectReadQuery $query, IUser $owner): array {
		try {
			// The read runs AS the owner. `$owner` was resolved, declared and
			// documented as "the subject whose RBAC applies" — and then never
			// used, so the read actually ran under whatever subject the ambient
			// session happened to carry. Under CLI cron that is no subject at
			// all, and both the RBAC and the organisation filter treat a
			// sessionless CLI context as trusted and skip themselves entirely.
			// So a scheduled flow read past the very access control this
			// parameter names.
			//
			// ObjectService::findAll() has no acting-user parameter anywhere on
			// its chain, so the subject is set for the duration of the call and
			// restored afterwards. See ObjectService::runAs() for why that is
			// the seam rather than threading a user through the query layer.
			$found = $this->sources->objects->runAs($owner, fn (): array => $this->findAll(query: $query));
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->presentation->l10n->t('The object-read step could not read from the register: %s', [$e->getMessage()]),
				0,
				$e
			);
		}//end try

		return $this->recordsOf(found: $found);
	}//end read()

	/**
	 * The query's objects, read under whatever subject is current.
	 *
	 * @param ObjectReadQuery $query The resolved register and schema, the rendered filters and the cap.
	 *
	 * @return array The found objects.
	 */
	private function findAll(ObjectReadQuery $query): array {
		return $this->sources->objects
			->setRegister($query->register)
			->setSchema($query->schema)
			->findAll(config: ['filters' => $query->filters, 'limit' => $query->page->limit, 'offset' => $query->page->offset]);
	}//end findAll()

	/**
	 * The found objects as plain records, each carrying its uuid; anything else is skipped.
	 *
	 * @param array $found The read's result.
	 *
	 * @return array<int, array> The records.
	 */
	private function recordsOf(array $found): array {
		$records = [];
		foreach ($found as $object) {
			if (($object instanceof ObjectEntity) === false) {
				continue;
			}

			$record = (array)$object->getObject();
			// The uuid is what a follow-up write or delete needs to name this
			// row, and it does not live in the record's own fields.
			$record['uuid'] = $object->getUuid();

			$records[] = $record;
		}

		return $records;
	}//end recordsOf()

	/**
	 * The bounded result cap for one read.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return int The limit.
	 */
	private function limitFrom(array $config): int {
		$limit = (int)($config['limit'] ?? self::DEFAULT_LIMIT);
		if ($limit < 1) {
			return self::DEFAULT_LIMIT;
		}

		return min($limit, self::MAX_LIMIT);
	}//end limitFrom()

	/**
	 * The run's owner, whose RBAC bounds the read.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return IUser The run owner.
	 *
	 * @throws RuntimeException When the run carries no resolvable owner.
	 */
	private function resolveOwner(array $context): IUser {
		$uid  = $this->ownerUid(context: $context);
		$user = $this->userManager->get($uid);
		if ($user === null) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is not a user account; an object read must be attributable.',
					[$uid]
				)
			);
		}

		$this->assertEnabled(user: $user, uid: $uid);
		return $user;
	}//end resolveOwner()

	/**
	 * The run's acting identity, trimmed.
	 *
	 * @param array $context Run-level metadata.
	 *
	 * @return string The uid.
	 *
	 * @throws RuntimeException When the run carries no acting identity.
	 */
	private function ownerUid(array $context): string {
		// `runAs`, not `triggeredBy`. The two answer different questions and
		// this one is the ACCESS decision: `triggeredBy` records who caused the
		// run and is provenance, while `runAs` names whose rights its steps use.
		// For a scheduled run they differ — the cause is a schedule, the acting
		// identity is the user the trigger declares — and reading provenance here
		// is what made a scheduled read execute as whoever authored the flow.
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				$this->presentation->l10n->t('This flow run has no acting identity (runAs); an object read must be attributable.')
			);
		}

		return trim($uid);
	}//end ownerUid()

	/**
	 * Refuse a disabled acting account.
	 *
	 * A DISABLED account is not an identity work may proceed under, and
	 * `IUserManager::get()` still returns one. Rights are re-resolved at the
	 * moment work runs precisely so that a departure takes effect: a run
	 * parked for three weeks must not resume with the rights of somebody who
	 * has since been offboarded. Checking only for existence would let the
	 * most common revocation there is — disabling the account — pass
	 * unnoticed for as long as the run lives.
	 *
	 * @param IUser  $user The acting account.
	 * @param string $uid  Its uid, as the run named it.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the account is disabled.
	 */
	private function assertEnabled(IUser $user, string $uid): void {
		if ($user->isEnabled() === false) {
			throw new RuntimeException(
				$this->presentation->l10n->t(
					'This flow run\'s acting identity "%s" (runAs) is a disabled account; an object read is refused rather than performed on their behalf.',
					[$uid]
				)
			);
		}
	}//end assertEnabled()

	/**
	 * Resolve the configured register from a slug, uuid or id.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return Register The resolved register.
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 */
	private function resolveRegister(array $config): Register {
		$identifier = trim((string)($config['register'] ?? ''));

		try {
			return $this->sources->registers->find(id: $identifier, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			throw new UnexpectedValueException(
				$this->presentation->l10n->t('The register "%s" could not be resolved.', [$identifier]),
				0,
				$e
			);
		}

	}//end resolveRegister()

	/**
	 * Resolve the configured schema, preferring the register's own schemas.
	 *
	 * A bare slug is only unique WITHIN a register. Resolving it globally lets
	 * a generic slug (`order`, `task`, `lock`) land on another app's schema
	 * that happens to share it — the same reasoning as `ObjectWriteNode`.
	 *
	 * @param array $config The step configuration.
	 * @param Register $register The already-resolved register.
	 *
	 * @return Schema The resolved schema.
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 */
	private function resolveSchema(array $config, Register $register): Schema {
		$identifier = trim((string)($config['schema'] ?? ''));

		// Refusing beats resolving globally on the READ side too, and for a reason
		// that is easy to miss: a global match here does not usually return foreign
		// data, it returns NOTHING — the wrongly-resolved schema has no table under
		// this register. An empty result set is indistinguishable from "this
		// register holds no objects", so the flow would report success over a
		// silently unreachable dataset.
		if (is_numeric($identifier) === false) {
			return $this->schemaInRegister(identifier: $identifier, register: $register);
		}

		return $this->schemaById(identifier: $identifier);

	}//end resolveSchema()

	/**
	 * Resolve a schema slug among the register's own schemas only.
	 *
	 * @param string   $identifier The schema slug.
	 * @param Register $register   The resolved register.
	 *
	 * @return Schema
	 *
	 * @throws SchemaNotInRegisterException When the register holds no schema with that slug.
	 */
	private function schemaInRegister(string $identifier, Register $register): Schema {
		$registerSchemaIds = (array)($register->getSchemas());
		$scoped            = $this->sources->schemas->findBySlugInIds(slug: $identifier, schemaIds: $registerSchemaIds);
		if ($scoped !== null) {
			return $scoped;
		}

		throw new SchemaNotInRegisterException(
			schemaSlug: $identifier,
			registerId: $register->getId(),
			registerSlug: $register->getSlug(),
			candidatesElsewhere: $this->sources->schemas->countBySlug(slug: $identifier),
			registerSchemaCount: count($registerSchemaIds)
		);
	}//end schemaInRegister()

	/**
	 * Resolve a schema by its numeric id.
	 *
	 * @param string $identifier The schema id.
	 *
	 * @return Schema
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 */
	private function schemaById(string $identifier): Schema {
		try {
			return $this->sources->schemas->find(id: $identifier, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			throw new UnexpectedValueException(
				$this->presentation->l10n->t('The schema "%s" could not be resolved.', [$identifier]),
				0,
				$e
			);
		}

	}//end schemaById()
}//end class
