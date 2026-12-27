<?php

/**
 * Reads one object-read step's objects for each item, as the run owner.
 *
 * Split out of ObjectReadNode to keep that node within the phpmd coupling and
 * class complexity limits; the methods moved here unchanged.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Turns one input item of an object-read step into its output items.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class ObjectReadPass
{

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
	 * @param ObjectNodeSources    $sources      Object reads (RBAC-enforcing).
	 * @param FlowNodePresentation $presentation Translations.
	 */
	public function __construct(
		private readonly ObjectNodeSources $sources,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * One item's read: its results on the item, or one item per object on a fan-out.
	 *
	 * @param ObjectReadRun $run   The step's run.
	 * @param int|string    $index The item's key in the input items.
	 *
	 * @return array<int, array> The output items for this input item.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowItems is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function itemsFor(ObjectReadRun $run, int|string $index): array {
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
}//end class
