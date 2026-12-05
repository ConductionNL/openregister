<?php

/**
 * BackfillEntityOrganisation: give detected entities without an organisation
 * the organisation of the source they were found in.
 *
 * Entities used to be created without an organisation on every insert path,
 * and GdprEntitiesController shows a row without one to administrators only,
 * so no reviewer who is not an administrator could open an entity page. New
 * entities carry the organisation of their chunks; this step catches up the
 * rows already there (Ruben, 5 Dec 2026).
 *
 * Additive and idempotent: it fills NULLs only, deletes nothing and changes no
 * id. An entity whose relations point at chunks of exactly one organisation
 * gets that organisation. One with no traceable source, or with sources in
 * more than one organisation, stays without one (administrators only); it is
 * counted in the summary.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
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
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps the source organisation on entities that have none.
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class BackfillEntityOrganisation implements IRepairStep {

	/**
	 * Entity ids per UPDATE, well under any driver's parameter limit.
	 */
	private const BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The database.
	 * @param LoggerInterface $logger Diagnostics.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function getName(): string {
		return 'Give detected entities the organisation of their source';
	}//end getName()

	/**
	 * Run the backfill. Never throws: an entity left to administrators is a far
	 * better outcome than an upgrade that aborted over it.
	 *
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function run(IOutput $output): void {
		try {
			if ($this->db->tableExists('openregister_entities') === false
				|| $this->db->tableExists('openregister_entity_relations') === false
				|| $this->db->tableExists('openregister_chunks') === false
			) {
				return;
			}

			$sources  = $this->sourceOrganisations();
			$byOrg    = [];
			$multiple = 0;
			foreach ($sources as $row) {
				if ((int)$row['organisations'] !== 1) {
					$multiple++;
					continue;
				}

				$byOrg[(string)$row['organisation']][] = (int)$row['entity_id'];
			}

			$stamped = 0;
			foreach ($byOrg as $organisation => $ids) {
				foreach (array_chunk($ids, self::BATCH) as $batch) {
					$stamped += $this->stamp(organisation: (string)$organisation, ids: $batch);
				}
			}

			$left = $this->countWithoutOrganisation();
			$output->info(
				sprintf(
					'Entity organisation: %d entities stamped; %d without one stay with administrators (%d found in more than one organisation).',
					$stamped,
					$left,
					$multiple
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[BackfillEntityOrganisation] skipped: ' . $e->getMessage(),
				['exception' => $e]
			);
		}//end try
	}//end run()

	/**
	 * Per entity without an organisation: the organisations of the chunks its relations point at.
	 *
	 * @return list<array{entity_id: int|string, organisation: string, organisations: int|string}> One row per entity.
	 */
	private function sourceOrganisations(): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.entity_id')
			->selectAlias($qb->func()->min('c.organisation'), 'organisation')
			->selectAlias($qb->createFunction('COUNT(DISTINCT c.organisation)'), 'organisations')
			->from('openregister_entity_relations', 'r')
			->innerJoin('r', 'openregister_chunks', 'c', $qb->expr()->eq('c.id', 'r.chunk_id'))
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('e.id', 'r.entity_id'))
			->where($qb->expr()->isNull('e.organisation'))
			->andWhere($qb->expr()->isNotNull('c.organisation'))
			->groupBy('r.entity_id');

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end sourceOrganisations()

	/**
	 * Stamp one organisation on entities that still have none.
	 *
	 * @param string    $organisation The organisation UUID.
	 * @param list<int> $ids          The entity ids.
	 *
	 * @return integer The number of rows written.
	 */
	private function stamp(string $organisation, array $ids): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update('openregister_entities')
			->set('organisation', $qb->createNamedParameter($organisation, IQueryBuilder::PARAM_STR))
			->where($qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->isNull('organisation'));

		return $qb->executeStatement();
	}//end stamp()

	/**
	 * How many entities have no organisation after the pass.
	 *
	 * @return integer The count.
	 */
	private function countWithoutOrganisation(): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'n'))
			->from('openregister_entities')
			->where($qb->expr()->isNull('organisation'));

		$result = $qb->executeQuery();
		$count  = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countWithoutOrganisation()
}//end class
