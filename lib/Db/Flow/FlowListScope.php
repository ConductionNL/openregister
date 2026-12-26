<?php

/**
 * FlowListScope: how a flow listing's arguments become the rows it reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Turns the arguments of a flow listing into a selection and a page, and restricts a query to a selection.
 *
 * @spec openspec/specs/flow-engine/spec.md
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released arguments.
 */
class FlowListScope {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection, for escaping the share patterns.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Read the selection and the page from a listing's arguments.
	 *
	 * Takes main's FlowSelection and ListQuery, or the release's separate filters and page, by name
	 * or by position (strings in the first two slots); separate arguments, when given, win.
	 *
	 * @param FlowSelection|string|null $selection Main's selection; a string here is the release's positional `$app`.
	 * @param ListQuery|string|null     $query     Main's page; a string here is the release's positional `$applicationSlug`.
	 * @param array<string,mixed>       $released  The release's separate filters and page, as given.
	 * @param array<string,mixed>       $defaults  The release's arguments with their defaults.
	 *
	 * @return array{0: FlowSelection, 1: ListQuery} The selection and the page.
	 *
	 * @throws \Error When a released argument is named that the release did not take.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function read(FlowSelection|string|null $selection, ListQuery|string|null $query, array $released, array $defaults): array {
		$values = ReleasedArguments::read(given: $released, defaults: $defaults)->all();
		if (is_string($selection) === true || $selection === null) {
			$values['app'] ??= $selection;
			$selection       = null;
		}

		if (is_string($query) === true || $query === null) {
			$values['applicationSlug'] ??= $query;
			$query                       = null;
		}

		return [
			$this->releasedSelection(selection: $selection, values: $values),
			$this->releasedQuery(query: $query, values: $values),
		];
	}//end read()

	/**
	 * Restrict a query to the selected flows: app, slug and organisation, then enabled, then the viewer.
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
	 * Main's FlowSelection, unless it was not given or the release's separate filters were.
	 *
	 * @param FlowSelection|null  $selection Main's selection, null when a string or nothing stood in its slot.
	 * @param array<string,mixed> $values    The release's arguments.
	 *
	 * @return FlowSelection The selection to apply.
	 */
	private function releasedSelection(?FlowSelection $selection, array $values): FlowSelection {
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
	 * @param array<string,mixed> $values The release's arguments.
	 *
	 * @return ListQuery The page to read.
	 */
	private function releasedQuery(?ListQuery $query, array $values): ListQuery {
		if ($query !== null && [$values['limit'], $values['offset']] === [100, 0]) {
			return $query;
		}

		return new ListQuery(limit: $values['limit'], offset: $values['offset']);
	}//end releasedQuery()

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

		$this->whereAny(qb: $qb, admits: $this->viewerAdmits(qb: $qb, viewer: $viewer));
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
		$this->whereAny(qb: $qb, admits: $admits);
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
	private function whereAny(IQueryBuilder $qb, array $admits): void {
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
		foreach ($viewer->sharingGroups() as $group) {
			$admits[] = $qb->expr()->like('shared_groups', $qb->createNamedParameter('%,' . $this->db->escapeLikeParameter($group) . ',%'));
		}

		return $admits;
	}//end sharedAdmits()
}//end class
