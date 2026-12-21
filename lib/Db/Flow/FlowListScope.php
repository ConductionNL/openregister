<?php

/**
 * FlowListScope — what narrows a list of flows: the release's arguments, the selection and the caller's view.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * FlowMapper's list narrowing, kept apart from its reads and writes: it turns
 * findAllFlows()'s arguments (main's FlowSelection and ListQuery, or the
 * release's separate filters and page) into one selection and page, and
 * writes a selection, with the caller's view of shared flows, onto a query.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowListScope {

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
	 * @param IDBConnection $db The connection whose LIKE escaping the share conditions use.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The selection and page of a findAllFlows() call: main's objects, unless the release's separate arguments were given.
	 *
	 * @param FlowSelection|string|null $selection Main's selection; a string here is the release's positional `$app`.
	 * @param ListQuery|string|null     $query     Main's page; a string here is the release's positional `$applicationSlug`.
	 * @param array<int|string, mixed>  $released  The release's separate filters and page, by name or by position.
	 *
	 * @return array{0: FlowSelection, 1: ListQuery} The selection and page to read.
	 *
	 * @throws \Error When a released argument is named that the release did not take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released arguments.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function released(FlowSelection|string|null $selection, ListQuery|string|null $query, array $released): array {
		$values = ReleasedArguments::read(given: $released, defaults: self::FIND_ALL_FLOWS_RELEASED)->all();
		if (is_string($selection) === true || $selection === null) {
			$values['app'] ??= $selection;
			$selection       = null;
		}

		if (is_string($query) === true || $query === null) {
			$values['applicationSlug'] ??= $query;
			$query                       = null;
		}

		return [
			self::releasedSelection(selection: $selection, values: $values),
			self::releasedQuery(query: $query, values: $values),
		];
	}//end released()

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
	 * Restrict a query to the selected flows: app, slug and organisation, then enabled.
	 *
	 * @param IQueryBuilder $qb        The query.
	 * @param FlowSelection $selection Which flows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function apply(IQueryBuilder $qb, FlowSelection $selection): void {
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
	}//end apply()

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
}//end class
