<?php

/**
 * FlowSelection: which stored flows a listing or a count covers.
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

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Which flows a listing or count covers. A null or empty field does not restrict.
 *
 * @spec openspec/specs/flow-storage/spec.md
 */
final class FlowSelection {

	/**
	 * Restrict to one owning app id.
	 *
	 * @var string|null
	 */
	public readonly string|null $app;

	/**
	 * Restrict to one OpenBuild virtual-app slug.
	 *
	 * @var string|null
	 */
	public readonly string|null $applicationSlug;

	/**
	 * Restrict to one organisation uuid.
	 *
	 * @var string|null
	 */
	public readonly string|null $organisation;

	/**
	 * Restrict to one flow slug.
	 *
	 * @var string|null
	 */
	public readonly string|null $slug;

	/**
	 * Restrict to the flows of one configuration.
	 *
	 * @var string|null
	 */
	public readonly string|null $configuration;

	/**
	 * Constructor.
	 *
	 * @param FlowColumns     $columns    The app, virtual-app slug, organisation, flow slug and configuration to restrict to.
	 * @param bool|null       $enabled    Restrict to enabled or disabled flows.
	 * @param FlowViewer|null $viewer     Restrict to the flows this caller may see; null for no restriction.
	 * @param bool            $sharedOnly Only flows shared with the viewer, not their own.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly FlowColumns $columns = new FlowColumns(),
		public readonly bool|null $enabled = null,
		public readonly FlowViewer|null $viewer = null,
		public readonly bool $sharedOnly = false,
	) {
		$this->app             = $columns->app;
		$this->applicationSlug = $columns->applicationSlug;
		$this->organisation    = $columns->organisation;
		$this->slug            = $columns->slug;
		$this->configuration   = $columns->configuration;
	}//end __construct()

	/**
	 * The non-empty column restrictions, in the order the queries apply them.
	 *
	 * @return array<string, string> Column to value.
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function columnValues(): array {
		return $this->columns->values();
	}//end columnValues()

	/**
	 * Restrict a query to the selected flows: app, slug and organisation, then enabled.
	 *
	 * @param IQueryBuilder $qb The query.
	 * @param IDBConnection $db  The connection, to escape the share patterns.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-storage/spec.md
	 */
	public function restrict(IQueryBuilder $qb, IDBConnection $db): void {
		foreach ($this->columnValues() as $column => $value) {
			$qb->andWhere($qb->expr()->eq($column, $qb->createNamedParameter($value)));
		}

		if ($this->enabled !== null) {
			$qb->andWhere(
				$qb->expr()->eq(
					'enabled',
					$qb->createNamedParameter($this->enabled, IQueryBuilder::PARAM_BOOL)
				)
			);
		}

		$this->applyViewer(qb: $qb, db: $db);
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
	 * @param IQueryBuilder $qb The query.
	 * @param IDBConnection $db  The connection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function applyViewer(IQueryBuilder $qb, IDBConnection $db): void {
		$viewer = $this->viewer;
		if ($viewer === null) {
			return;
		}

		if ($this->sharedOnly === true) {
			$this->applySharedOnly(qb: $qb, db: $db);
			return;
		}

		self::whereAny(qb: $qb, admits: $this->viewerAdmits(qb: $qb, db: $db));
	}//end applyViewer()

	/**
	 * Restrict a query to the flows shared with the caller, leaving out the caller's own.
	 *
	 * @param IQueryBuilder $qb The query.
	 * @param IDBConnection $db The connection.
	 *
	 * @return void
	 */
	private function applySharedOnly(IQueryBuilder $qb, IDBConnection $db): void {
		$viewer = $this->viewer;
		if ($viewer === null) {
			return;
		}

		$admits = $this->sharedAdmits(qb: $qb, db: $db);
		self::whereAny(qb: $qb, admits: $admits);
		if ($admits !== []) {
			$qb->andWhere($qb->expr()->neq('owner', $qb->createNamedParameter($viewer->uid)));
		}
	}//end applySharedOnly()

	/**
	 * The conditions that admit a flow the caller may see: shared with them, their own, and unowned when they may adopt.
	 *
	 * @param IQueryBuilder $qb The query.
	 * @param IDBConnection $db The connection.
	 *
	 * @return array<int, mixed> The conditions; none when the selection has no viewer.
	 */
	private function viewerAdmits(IQueryBuilder $qb, IDBConnection $db): array {
		$viewer = $this->viewer;
		if ($viewer === null) {
			return [];
		}

		$admits = $this->sharedAdmits(qb: $qb, db: $db);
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
	 * @param IQueryBuilder $qb The query.
	 * @param IDBConnection $db The connection.
	 *
	 * @return array<int, mixed> The conditions; none for a caller without a uid.
	 */
	private function sharedAdmits(IQueryBuilder $qb, IDBConnection $db): array {
		$viewer = $this->viewer;
		if ($viewer === null || $viewer->uid === '') {
			return [];
		}

		$admits = [$qb->expr()->like('shared_users', $qb->createNamedParameter('%,' . $db->escapeLikeParameter($viewer->uid) . ',%'))];
		foreach ($viewer->sharingGroups() as $group) {
			$admits[] = $qb->expr()->like('shared_groups', $qb->createNamedParameter('%,' . $db->escapeLikeParameter($group) . ',%'));
		}

		return $admits;
	}//end sharedAdmits()
}//end class
