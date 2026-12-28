<?php

/**
 * AdoptRegistersOfAMissingOrganisation: give registers and schemas whose
 * organisation no longer exists the default organisation.
 *
 * Registers and schemas are found through the organisation filter. One whose
 * organisation names no organisation row (setup code of an app that set a
 * made-up UUID, an organisation deleted later) matches no caller's active
 * organisation, so it could not be found by anyone the admin override does not
 * cover: requests answered 500 and later 404 (openregister#976; on the dev
 * instance the rows were fixed by hand the same way).
 *
 * Only the register and schema rows change; the objects in them keep their own
 * organisation. Nothing happens when no default organisation is configured or
 * the configured one does not exist, and a row without an organisation (NULL)
 * is left alone: the filter already admits it. Idempotent.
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
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCA\OpenRegister\Repair\Support\OrganisationAdoptionStore;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves registers and schemas of a missing organisation to the default organisation.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class AdoptRegistersOfAMissingOrganisation implements IRepairStep {

	/**
	 * The tables whose rows are found through the organisation filter as configuration.
	 */
	private const TABLES = ['openregister_registers', 'openregister_schemas'];

	/**
	 * The database.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * The app config holding the default organisation.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Constructor.
	 *
	 * @param OrganisationAdoptionStore $store  The database, and the app config that holds the default organisation.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		OrganisationAdoptionStore $store,
		private readonly LoggerInterface $logger,
	) {
		$this->db        = $store->db;
		$this->appConfig = $store->config;
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Give registers and schemas of a missing organisation the default organisation';
	}//end getName()

	/**
	 * Run the step. Never throws: a register left as it was is a far better
	 * outcome than an upgrade that aborted over it.
	 *
	 * @param IOutput $output Upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$default = $this->adoptingOrganisation();
			if ($default !== null) {
				$output->info($this->summary(moved: $this->adoptAll(organisation: $default)));
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'[AdoptRegistersOfAMissingOrganisation] skipped: ' . $e->getMessage(),
				['exception' => $e]
			);
		}//end try
	}//end run()

	/**
	 * The configured default organisation, or null when there is nothing to adopt into.
	 *
	 * Null without an organisations table, without a configured default, or when
	 * the default names no existing organisation.
	 *
	 * @return string|null The default organisation's UUID.
	 */
	private function adoptingOrganisation(): ?string {
		if ($this->db->tableExists('openregister_organisations') === false) {
			return null;
		}

		$default = $this->appConfig->getValueString('openregister', 'defaultOrganisation', '');
		if ($default === '' || $this->organisationExists(uuid: $default) === false) {
			return null;
		}

		return $default;
	}//end adoptingOrganisation()

	/**
	 * Move the rows of every existing table to the organisation.
	 *
	 * @param string $organisation The default organisation's UUID.
	 *
	 * @return array<string, int> Rows moved, per table that exists.
	 */
	private function adoptAll(string $organisation): array {
		$moved = [];
		foreach (self::TABLES as $table) {
			if ($this->db->tableExists($table) === true) {
				$moved[$table] = $this->adopt(table: $table, organisation: $organisation);
			}
		}

		return $moved;
	}//end adoptAll()

	/**
	 * The line the repair reports.
	 *
	 * @param array<string, int> $moved Rows moved, per table.
	 *
	 * @return string
	 */
	private function summary(array $moved): string {
		return sprintf(
			'Missing organisation: %d registers and %d schemas moved to the default organisation.',
			($moved['openregister_registers'] ?? 0),
			($moved['openregister_schemas'] ?? 0)
		);
	}//end summary()

	/**
	 * Whether an organisation row with this UUID exists.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return bool
	 */
	private function organisationExists(string $uuid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('openregister_organisations')
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$found  = $result->fetchOne();
		$result->closeCursor();

		return $found !== false;
	}//end organisationExists()

	/**
	 * Give the rows of one table whose organisation names no organisation the given one.
	 *
	 * @param string $table        The table.
	 * @param string $organisation The default organisation's UUID.
	 *
	 * @return int The number of rows changed.
	 */
	private function adopt(string $table, string $organisation): int {
		$known = $this->db->getQueryBuilder();
		$known->select('o.uuid')
			->from('openregister_organisations', 'o')
			->where($known->expr()->isNotNull('o.uuid'));

		$qb = $this->db->getQueryBuilder();
		$qb->update($table)
			->set('organisation', $qb->createNamedParameter($organisation, IQueryBuilder::PARAM_STR))
			->where($qb->expr()->isNotNull('organisation'))
			->andWhere($qb->expr()->neq('organisation', $qb->createNamedParameter('', IQueryBuilder::PARAM_STR)))
			->andWhere('organisation NOT IN (' . $known->getSQL() . ')');

		return $qb->executeStatement();
	}//end adopt()
}//end class
