<?php

/**
 * OpenRegister TimeManagerEntryLookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TimeTracker;

use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads NC TimeManager: whether the app is enabled, its late-bound mappers, and one client/task/time row of the
 * current user as cached link info. TimeManager is optional, so every read degrades to null.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerEntryLookup {

	private const REQUIRED_APP = 'timemanager';

	private const ENTRY_TASK = 'task';

	private const ENTRY_TIME = 'time';

	private const ENTRY_SOURCES = [
		'client' => ['OCA\\TimeManager\\Db\\ClientMapper', 'timemanager_client'],
		self::ENTRY_TASK => ['OCA\\TimeManager\\Db\\TaskMapper', 'timemanager_task'],
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection        $db        Database connection for the TimeManager tables.
	 * @param ContainerInterface   $container Container for the late-bound TimeManager mappers.
	 * @param LinkServiceRuntime   $runtime   The app manager and the logger.
	 * @param TimeTrackerEntryInfo $entryInfo Reads link info from a row.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ContainerInterface $container,
		private readonly LinkServiceRuntime $runtime,
		private readonly TimeTrackerEntryInfo $entryInfo,
	) {
	}//end __construct()

	/**
	 * Whether NC TimeManager is enabled for the current user.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function isAvailable(): bool {
		return $this->runtime->appManager()->isEnabledForUser(self::REQUIRED_APP);
	}//end isAvailable()

	/**
	 * Resolve a TimeManager mapper from the container, or null when TimeManager or the class is missing.
	 *
	 * @param string $class The mapper class.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function mapper(string $class): ?object {
		if ($this->isAvailable() === false || class_exists($class) === false) {
			return null;
		}

		try {
			return $this->container->get($class);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('TimeTrackerLinkService: ' . $class . ' unavailable: ' . $e->getMessage());
			return null;
		}
	}//end mapper()

	/**
	 * The cached info of one TimeManager entry of the user, or null when it is not found.
	 *
	 * @param TimeEntry $entry The entry type and id.
	 * @param string    $uid   The user whose entry it is.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function entryInfo(TimeEntry $entry, string $uid): ?array {
		return $this->fetchRow(lookup: new EntryRowLookup(table: $this->entryTable(entryType: $entry->type), uuid: $entry->id, uid: $uid));
	}//end entryInfo()

	/**
	 * The cached info of the entry a link row points at, or null when it is not found.
	 *
	 * @param TimeTrackerLink $link The link row.
	 * @param string          $uid  The user whose entry it is.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function linkInfo(TimeTrackerLink $link, string $uid): ?array {
		return $this->entryInfo(entry: new TimeEntry(type: (string)$link->getEntryType(), id: $this->entryId(link: $link)), uid: $uid);
	}//end linkInfo()

	/**
	 * The upstream entry id carried by the link, per entry type.
	 *
	 * @param TimeTrackerLink $link Link row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function entryId(TimeTrackerLink $link): string {
		switch ((string)$link->getEntryType()) {
			case self::ENTRY_TASK:
				return (string)$link->getTaskId();
			case self::ENTRY_TIME:
				return (string)$link->getTimeId();
			default:
				return (string)$link->getClientId();
		}
	}//end entryId()

	/**
	 * The table of an entry type: the mapper's, its fallback name, or the time table.
	 *
	 * @param string $entryType Entry type.
	 *
	 * @return string
	 */
	private function entryTable(string $entryType): string {
		$source = self::ENTRY_SOURCES[$entryType] ?? null;
		if ($source === null) {
			return 'timemanager_time';
		}

		return $this->tableOf(mapper: $this->mapper(class: $source[0]), fallback: $source[1]);
	}//end entryTable()

	/**
	 * A mapper's table name, or the fallback when there is no mapper or it cannot tell.
	 *
	 * @param object|null $mapper   The mapper.
	 * @param string      $fallback The fallback table name.
	 *
	 * @return string
	 */
	private function tableOf(?object $mapper, string $fallback): string {
		if ($mapper === null) {
			return $fallback;
		}

		try {
			return $mapper->getTableName();
		} catch (Throwable $e) {
			return $fallback;
		}
	}//end tableOf()

	/**
	 * Fetch one row as link info.
	 *
	 * @param EntryRowLookup $lookup Table, uuid and user.
	 *
	 * @return array<string,mixed>|null
	 */
	private function fetchRow(EntryRowLookup $lookup): ?array {
		$row = $this->queryRowByUuid(lookup: $lookup);
		if ($row === null) {
			return null;
		}

		return $this->entryInfo->fromRow(row: $row);
	}//end fetchRow()

	/**
	 * Query one row by uuid and user, or null when there is none or the query fails.
	 *
	 * @param EntryRowLookup $lookup Table, uuid and user.
	 *
	 * @return object|null
	 */
	private function queryRowByUuid(EntryRowLookup $lookup): ?object {
		try {
			$result = $this->rowByUuidQuery(lookup: $lookup)->executeQuery();
			$row    = $result->fetch();
			$result->closeCursor();

			if ($row === false) {
				return null;
			}

			return (object)$row;
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('TimeTrackerLinkService::queryRowByUuid failed: ' . $e->getMessage());
			return null;
		}
	}//end queryRowByUuid()

	/**
	 * The query of one row by uuid and user.
	 *
	 * @param EntryRowLookup $lookup Table, uuid and user.
	 *
	 * @return IQueryBuilder
	 */
	private function rowByUuidQuery(EntryRowLookup $lookup): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($lookup->table)
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($lookup->uuid)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($lookup->uid)))
			->setMaxResults(1);

		return $qb;
	}//end rowByUuidQuery()
}//end class
