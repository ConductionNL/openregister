<?php

/**
 * OpenRegister Sync Enabled Sources
 *
 * The one read of the sources table the scheduled data sync makes: every
 * source with sync switched on, across all organisations. Split from
 * SourceMapper, which keeps the RBAC- and organisation-scoped reads and the
 * writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads the sync-enabled sources without tenant scoping.
 *
 * @method list<Source> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<Source>
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class SyncEnabledSources extends QBMapper implements SyncEnabledSourcesInterface {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_sources', entityClass: Source::class);
	}//end __construct()

	/**
	 * Find all sources that have scheduled sync enabled, without RBAC or the organisation filter.
	 *
	 * @return Source[] Sources with sync_enabled = true
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Source>
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function findBySyncEnabled(): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from('openregister_sources')
			->where(
				$qb->expr()->eq('sync_enabled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			);

		return $this->findEntities(query: $qb);
	}//end findBySyncEnabled()
}//end class
