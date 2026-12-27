<?php

/**
 * Reads and writes flow definitions.
 *
 * Every read is organisation-scoped. Flows write objects and run agents, so a
 * flow leaking across a tenant boundary is not a listing bug — it is an
 * execution-privilege bug, and the scoping therefore lives here rather than
 * being left to each caller to remember.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowShares;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads and writes flow definitions.
 *
 * @template-extends QBMapper<Flow>
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) insert, update and delete are QBMapper's own write methods, overridden only to drop the
 * shared lookup answers (FlowReadCache) on every flow write.
 */
class FlowMapper extends QBMapper implements FlowMapperInterface {

	/**
	 * The release's separate arguments of findAllFlows() after the first two slots, in its positional
	 * order, with their defaults; `app` and `applicationSlug` were its first two and are also taken by name.
	 *
	 * @var array<string,mixed>
	 */
	public const FIND_ALL_FLOWS_RELEASED = [
		'organisation'    => null,
		'enabled'         => null,
		'limit'           => 100,
		'offset'          => 0,
		'app'             => null,
		'applicationSlug' => null,
	];
	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db    The database connection.
	 * @param FlowReadCache|null $reads The per-write lookup answers shared across requests, null to read every time.
	 */
	public function __construct(
		IDBConnection $db,
		private readonly ?FlowReadCache $reads = null,
	) {
		parent::__construct(db: $db, tableName: 'openregister_flows', entityClass: Flow::class);

	}//end __construct()

	/**
	 * Insert a flow; the shared lookup answers are read again afterwards.
	 *
	 * @param Flow $entity The flow.
	 *
	 * @return Flow The inserted flow.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		$this->reads?->forget();
		$inserted = parent::insert(entity: $entity);
		$this->reads?->forget();

		return $inserted;
	}//end insert()

	/**
	 * Update a flow; the shared lookup answers are read again afterwards.
	 *
	 * @param Flow $entity The flow.
	 *
	 * @return Flow The updated flow.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function update(Entity $entity): Entity {
		$this->reads?->forget();
		$updated = parent::update(entity: $entity);
		$this->reads?->forget();

		return $updated;
	}//end update()

	/**
	 * Delete a flow; the shared lookup answers are read again afterwards.
	 *
	 * @param Flow $entity The flow.
	 *
	 * @return Flow The deleted flow.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	#[\Override]
	public function delete(Entity $entity): Entity {
		$this->reads?->forget();
		$deleted = parent::delete(entity: $entity);
		$this->reads?->forget();

		return $deleted;
	}//end delete()

	/**
	 * The flows a select answers, from the answers shared across requests when there are any.
	 *
	 * @param IQueryBuilder $qb The select, run only when nothing is shared.
	 *
	 * @return array<int, Flow> The flows.
	 */
	private function sharedFlows(IQueryBuilder $qb): array {
		if ($this->reads === null) {
			return $this->findEntities(query: $qb);
		}

		$rows = $this->reads->remember(
			question: 'flows' . "\0" . $qb->getSQL() . "\0" . json_encode($qb->getParameters()),
			read: static function () use ($qb): array {
				$result = $qb->executeQuery();
				$rows = $result->fetchAll();
				$result->closeCursor();

				return $rows;
			}
		);

		return array_map(callback: fn (array $row): Flow => $this->mapRowToEntity(row: $row), array: $rows);
	}//end sharedFlows()

	/**
	 * Find a flow by its public uuid.
	 *
	 * Deliberately NOT organisation-scoped: a caller that already holds a uuid
	 * needs to be able to tell "no such flow" from "not yours", and collapsing
	 * those two into one lookup would make every authorisation check downstream
	 * indistinguishable from a typo. Callers scope with `belongsTo()`.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no such flow exists.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByUuid(string $uuid): Flow {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)));

		return $this->findEntity(query: $qb);
	}//end findByUuid()

	/**
	 * The stored flow a schema declares under this name (`x-openregister-flows`).
	 *
	 * Declared flows are stored by the identity the import keys on: their name
	 * and the declaring schema's slug. A newly minted uuid is per installation,
	 * so a shipped declaration can only be found again by that pair.
	 *
	 * @param string $name       The declared flow's name.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return Flow|null The flow, or null when none is stored.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#requirement-a-macro-can-name-a-flow-its-schema-declares
	 */
	#[\Override]
	public function findDeclared(string $name, string $schemaSlug): ?Flow {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('name', $qb->createNamedParameter($name)))
			->andWhere($qb->expr()->eq('trigger_schema', $qb->createNamedParameter($schemaSlug)))
			->orderBy('id', 'ASC')
			->setMaxResults(1);

		$found = $this->findEntities(query: $qb);
		return ($found[0] ?? null);
	}//end findDeclared()

	/**
	 * List flows, newest first.
	 *
	 * `$app` is the per-app scoping key. Passing null returns every app's flows,
	 * which is what OpenRegister's own index wants; passing an app id is what
	 * every leaf app's index wants.
	 *
	 * `$applicationSlug` is narrower still and independent of `$app`: one
	 * Nextcloud app can host several OpenBuild virtual apps, each with its own
	 * flows. Passing both composes as an AND, not an OR.
	 *
	 * The predicate below reads the raw column `application_slug`, not the
	 * parameter's own camelCase spelling — the migration follows this table's
	 * existing snake_case convention (`trigger_register`, `execution_mode`),
	 * and `Entity`'s camelCase<->snake_case conversion only applies to
	 * property access, never to a query builder's raw column literal.
	 *
	 * Takes main's FlowSelection and ListQuery, or the release's separate filters and page, by name
	 * or by position (strings in the first two slots); separate arguments, when given, win.
	 *
	 * @param FlowSelection|string|null $selection       Which flows: owning app id, OpenBuild virtual-app slug, organisation uuid and enabled
	 *                                                   state; a string here is the release's positional `$app`.
	 * @param ListQuery|string|null     $query           The page size and offset; a string here is the release's positional `$applicationSlug`.
	 * @param mixed                     ...$released     The release's separate filters and page (see FIND_ALL_FLOWS_RELEASED), by
	 *                                                   name or by position after the first two.
	 *
	 * @return array<int, Flow> The flows.
	 *
	 * @throws \Error When a released argument is named that the release did not take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released arguments.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function findAllFlows(
		FlowSelection|string|null $selection = new FlowSelection(),
		ListQuery|string|null $query = new ListQuery(limit: 100, offset: 0),
		mixed ...$released,
	): array {
		$values = ReleasedArguments::read(given: $released, defaults: self::FIND_ALL_FLOWS_RELEASED)->all();
		if (is_string($selection) === true || $selection === null) {
			$values['app'] ??= $selection;
			$selection       = null;
		}

		if (is_string($query) === true || $query === null) {
			$values['applicationSlug'] ??= $query;
			$query                       = null;
		}

		return $this->findPage(
			selection: self::releasedSelection(selection: $selection, values: $values),
			query: self::releasedQuery(query: $query, values: $values)
		);
	}//end findAllFlows()

	/**
	 * Main's FlowSelection, unless it was not given or the release's separate filters were.
	 *
	 * @param FlowSelection|null  $selection Main's selection, null when a string or nothing stood in its slot.
	 * @param array<string,mixed> $values    The release's arguments (FIND_ALL_FLOWS_RELEASED's keys).
	 *
	 * @return FlowSelection The selection to apply.
	 */
	private static function releasedSelection(?FlowSelection $selection, array $values): FlowSelection {
		$filters = [
			'app'             => $values['app'],
			'applicationSlug' => $values['applicationSlug'],
			'organisation'    => $values['organisation'],
			'enabled'         => $values['enabled'],
		];
		if ($selection !== null && $filters === array_fill_keys(array_keys($filters), null)) {
			return $selection;
		}

		return new FlowSelection(...$filters);
	}//end releasedSelection()

	/**
	 * Main's ListQuery, unless it was not given or the release's separate page was.
	 *
	 * @param ListQuery|null      $query  Main's page, null when a string or nothing stood in its slot.
	 * @param array<string,mixed> $values The release's arguments (FIND_ALL_FLOWS_RELEASED's keys).
	 *
	 * @return ListQuery The page to read.
	 */
	private static function releasedQuery(?ListQuery $query, array $values): ListQuery {
		if ($query !== null && [$values['limit'], $values['offset']] === [100, 0]) {
			return $query;
		}

		return new ListQuery(limit: $values['limit'], offset: $values['offset']);
	}//end releasedQuery()

	/**
	 * One page of the selected flows, newest first.
	 *
	 * @param FlowSelection $selection Which flows.
	 * @param ListQuery     $query     The page size and offset.
	 *
	 * @return array<int, Flow> The flows.
	 */
	private function findPage(FlowSelection $selection, ListQuery $query): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->orderBy('id', 'DESC')
			->setMaxResults($query->limit)
			->setFirstResult($query->offset ?? 0);

		$this->applySelection(qb: $qb, selection: $selection);

		return $this->findEntities(query: $qb);
	}//end findPage()

	/**
	 * Restrict a query to the selected flows: app, slug and organisation, then enabled.
	 *
	 * @param IQueryBuilder $qb        The query.
	 * @param FlowSelection $selection Which flows.
	 *
	 * @return void
	 */
	private function applySelection(IQueryBuilder $qb, FlowSelection $selection): void {
		foreach ($selection->columnValues() as $column => $value) {
			$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)));
		}

		if ($selection->enabled !== null) {
			$qb->andWhere(
				$qb->expr()->eq(
					'enabled',
					$qb->createNamedParameter($selection->enabled, IQueryBuilder::PARAM_BOOL)
				)
			);
		}

		$this->applyViewer(qb: $qb, selection: $selection);
	}//end applySelection()

	/**
	 * Restrict a query to the flows one caller may see.
	 *
	 * The SQL form of {@see FlowViewer::sees()}: the caller's own flows, flows
	 * whose `,a,b,` share columns name the caller or one of their groups, and,
	 * for a caller who may adopt, flows nobody owns yet.
	 *
	 * No viewer on the selection leaves the query as it is; `sharedOnly` on the
	 * selection leaves out the caller's own and the unowned flows.
	 *
	 * @param IQueryBuilder $qb        The query.
	 * @param FlowSelection $selection Which flows, with the caller as its viewer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function applyViewer(IQueryBuilder $qb, FlowSelection $selection): void {
		$viewer = $selection->viewer;
		if ($viewer === null) {
			return;
		}

		if ($selection->sharedOnly === true) {
			$this->applySharedOnly(qb: $qb, viewer: $viewer);
			return;
		}

		self::whereAny(qb: $qb, admits: $this->viewerAdmits(qb: $qb, viewer: $viewer));
	}//end applyViewer()

	/**
	 * Restrict a query to the flows shared with the caller, leaving out the caller's own.
	 *
	 * @param IQueryBuilder $qb     The query.
	 * @param FlowViewer    $viewer The caller.
	 *
	 * @return void
	 */
	private function applySharedOnly(IQueryBuilder $qb, FlowViewer $viewer): void {
		$admits = $this->sharedAdmits(qb: $qb, viewer: $viewer);
		self::whereAny(qb: $qb, admits: $admits);
		if ($admits !== []) {
			$qb->andWhere($qb->expr()->neq('owner', $qb->createNamedParameter($viewer->uid)));
		}
	}//end applySharedOnly()

	/**
	 * The conditions that admit a flow the caller may see: shared with them, their own, and unowned when they may adopt.
	 *
	 * @param IQueryBuilder $qb     The query.
	 * @param FlowViewer    $viewer The caller.
	 *
	 * @return array<int, mixed> The conditions.
	 */
	private function viewerAdmits(IQueryBuilder $qb, FlowViewer $viewer): array {
		$admits = $this->sharedAdmits(qb: $qb, viewer: $viewer);
		if ($viewer->uid !== '') {
			$admits[] = $qb->expr()->eq('owner', $qb->createNamedParameter($viewer->uid));
		}

		if ($viewer->seesUnowned === true) {
			$admits[] = $qb->expr()->isNull('owner');
			$admits[] = $qb->expr()->eq('owner', $qb->createNamedParameter(''));
		}

		return $admits;
	}//end viewerAdmits()

	/**
	 * Admit the rows any of the conditions admit; no condition admits no row.
	 *
	 * @param IQueryBuilder     $qb     The query.
	 * @param array<int, mixed> $admits The conditions.
	 *
	 * @return void
	 */
	private static function whereAny(IQueryBuilder $qb, array $admits): void {
		if ($admits === []) {
			$qb->andWhere('1 = 0');
			return;
		}

		$qb->andWhere($qb->expr()->orX(...$admits));
	}//end whereAny()

	/**
	 * The conditions that admit a flow shared with the caller: by name, or with one of their groups or everyone.
	 *
	 * @param IQueryBuilder $qb     The query.
	 * @param FlowViewer    $viewer The caller.
	 *
	 * @return array<int, mixed> The conditions; none for a caller without a uid.
	 */
	private function sharedAdmits(IQueryBuilder $qb, FlowViewer $viewer): array {
		if ($viewer->uid === '') {
			return [];
		}

		$admits = [$qb->expr()->like('shared_users', $qb->createNamedParameter('%,' . $this->db->escapeLikeParameter($viewer->uid) . ',%'))];
		foreach (FlowShares::withEveryone(groupIds: $viewer->groupIds) as $group) {
			$admits[] = $qb->expr()->like('shared_groups', $qb->createNamedParameter('%,' . $this->db->escapeLikeParameter($group) . ',%'));
		}

		return $admits;
	}//end sharedAdmits()

	/**
	 * Count flows matching the same scoping as findAllFlows().
	 *
	 * @param FlowSelection $selection Which flows: owning app id, OpenBuild virtual-app slug and organisation uuid.
	 *
	 * @return integer The number of matching flows.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	#[\Override]
	public function countFlows(FlowSelection $selection=new FlowSelection()): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'total'))
			->from($this->getTableName());

		$this->applySelection(qb: $qb, selection: $selection);

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return (int)($row['total'] ?? 0);
	}//end countFlows()

	/**
	 * The enabled flows wired to one trigger.
	 *
	 * Only `enabled` is filtered in SQL. Ownership is NOT: an ownerless flow
	 * must be visible to the caller so it can be recorded as refused, rather
	 * than vanishing from the query and looking like "no flow was interested".
	 * A silently-empty result is exactly how a broken trigger looks.
	 *
	 * @param TriggerLookup $lookup The catalog trigger id, the subject's register and schema slugs when
	 *                              object-scoped, and the organisation uuid to restrict to.
	 *
	 * @return array<int, Flow> The candidate flows.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByTrigger(TriggerLookup $lookup): array {
		$qb = $this->enabledWithTrigger(trigger: $lookup->trigger);

		// An empty trigger_register/trigger_schema means "any", so a row matches
		// when its restriction is null/empty OR equals the subject's. Writing
		// this as a plain equality would silently drop every unrestricted flow.
		foreach ($lookup->subjectColumns() as $column => $value) {
			$qb->andWhere(
				$qb->expr()->orX(
					$qb->expr()->isNull($column),
					$qb->expr()->eq($column, $qb->createNamedParameter('')),
					$qb->expr()->eq($column, $qb->createNamedParameter($value))
				)
			);
		}

		$this->applySelection(qb: $qb, selection: new FlowSelection(organisation: $lookup->organisation));

		return $this->sharedFlows(qb: $qb);
	}//end findByTrigger()

	/**
	 * The enabled flows that run on a cron schedule.
	 *
	 * @param string|null $organisation Restrict to one organisation uuid.
	 *
	 * @return array<int, Flow> The scheduled flows.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findScheduled(?string $organisation = null): array {
		$qb = $this->enabledWithTrigger(trigger: Flow::TRIGGER_SCHEDULE);
		$qb->andWhere($qb->expr()->isNotNull('cron'))
			->andWhere($qb->expr()->neq('cron', $qb->createNamedParameter('')));

		if ($organisation !== null && $organisation !== '') {
			$qb->andWhere($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)));
		}

		return $this->findEntities(query: $qb);
	}//end findScheduled()

	/**
	 * A select of the enabled flows wired to one trigger.
	 *
	 * @param string $trigger The catalog trigger id.
	 *
	 * @return IQueryBuilder The select, to narrow further.
	 */
	private function enabledWithTrigger(string $trigger): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('trigger', $qb->createNamedParameter($trigger)))
			->andWhere(
				$qb->expr()->eq(
					'enabled',
					$qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)
				)
			);

		return $qb;
	}//end enabledWithTrigger()

	/**
	 * The flows, enabled or not, whose graph holds a node of one type.
	 *
	 * A text match on the stored `nodes` JSON narrows the rows; the caller
	 * still reads the node list itself, so a type named in another field
	 * of a node never counts. The column is cast to text first: on
	 * PostgreSQL `nodes` is `json`, which has no LIKE, and the failed
	 * statement would abort the transaction the caller runs in.
	 *
	 * @param string $nodeType The node type, e.g. `openregister.trigger-calendar`.
	 *
	 * @return array<int, Flow>
	 *
	 * `nodes` is a json column. PostgreSQL has no LIKE on json, and its error
	 * aborts the surrounding transaction: a flow run that wrote an object
	 * (the calendar index listener calls this on every object write) then
	 * failed on its next write. castColumn() casts it to text per platform first.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-like-matches-percent-underscore-and-backslash-literally
	 * @spec openspec/specs/file-actions/spec.md#requirement-swapping-the-store-is-proven-end-to-end-req-rds-005
	 */
	#[\Override]
	public function findWithNodeType(string $nodeType): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->like(
					$qb->expr()->castColumn(column: 'nodes', type: IQueryBuilder::PARAM_STR),
					$qb->createNamedParameter('%' . $this->db->escapeLikeParameter($nodeType) . '%')
				)
			);

		return $this->sharedFlows(qb: $qb);
	}//end findWithNodeType()

	/**
	 * The ids of the flows one user owns.
	 *
	 * Feeds the run-history visibility rule: a caller sees the runs they
	 * triggered, PLUS the runs of flows they own. The second disjunct is not
	 * optional — `triggered_by` is NULL for cron- and trigger-fired runs, so a
	 * "only runs you triggered" rule would hide every automated run from the
	 * one person who most needs to see it, the flow's own owner.
	 *
	 * @param string $uid The owner's Nextcloud uid.
	 *
	 * @return array<int, string> The flow uuids that user owns.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findIdsOwnedBy(string $uid): array {
		if (trim($uid) === '') {
			return [];
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid')
			->from($this->getTableName())
			->where($qb->expr()->eq('owner', $qb->createNamedParameter($uid)));

		return self::uuidsOf(qb: $qb);
	}//end findIdsOwnedBy()

	/**
	 * The uuids a select of the `uuid` column answers.
	 *
	 * @param IQueryBuilder $qb The select.
	 *
	 * @return array<int, string> The uuids.
	 */
	private static function uuidsOf(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$ids = [];
		while (($row = $result->fetch()) !== false) {
			$ids[] = (string)$row['uuid'];
		}

		$result->closeCursor();

		return $ids;
	}//end uuidsOf()

	/**
	 * Every flow that declares its own retention override.
	 *
	 * The retention sweep needs these separately: they are the flows the
	 * instance-wide cutoff must NOT be applied to.
	 *
	 * @return array<int, Flow> The flows carrying a retention override.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-execution-history/spec.md
	 */
	#[\Override]
	public function findWithRetentionOverride(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('retention_days'))
			->andWhere($qb->expr()->gt('retention_days', $qb->createNamedParameter(0)));

		return $this->findEntities(query: $qb);
	}//end findWithRetentionOverride()
}//end class
