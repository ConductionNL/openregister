<?php

/**
 * OpenRegister TimeManagerClients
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

use DateTime;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * The NC TimeManager client table: a new client row for the user, and the user's clients as picker rows.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerClients {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection        $db        Database connection for the client table.
	 * @param LinkServiceRuntime   $runtime   The logger.
	 * @param TimeTrackerEntryInfo $entryInfo Reads row properties.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LinkServiceRuntime $runtime,
		private readonly TimeTrackerEntryInfo $entryInfo,
	) {
	}//end __construct()

	/**
	 * Insert a client row for the user and return its new uuid.
	 *
	 * @param object    $clientMapper The TimeManager client mapper (gives the table name).
	 * @param NewClient $client       The name and the owning user.
	 *
	 * @return string The new client's uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function insert(object $clientMapper, NewClient $client): string {
		$uuid      = $this->generateUuid();
		$tableName = $clientMapper->getTableName();

		$qb = $this->db->getQueryBuilder();
		$qb->insert($tableName)->values($this->namedParameters(qb: $qb, values: $this->clientColumns(client: $client, uuid: $uuid)));
		$qb->executeStatement();

		return $uuid;
	}//end insert()

	/**
	 * The user's clients as picker rows `{ id, kind, name, title }`; none when the query fails.
	 *
	 * @param object       $clientMapper The TimeManager client mapper (gives the table name).
	 * @param ClientSearch $search       The user and the optional name filter.
	 *
	 * @return array<int,array<string,string>>
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function pickerRows(object $clientMapper, ClientSearch $search): array {
		$out = [];
		foreach ($this->fetchClientRows(clientMapper: $clientMapper, search: $search) as $row) {
			$entry = $this->clientPickerRow(row: $row);
			if ($entry !== null) {
				$out[] = $entry;
			}
		}

		return $out;
	}//end pickerRows()

	/**
	 * The columns of a new client row.
	 *
	 * @param NewClient $client The name and the owning user.
	 * @param string    $uuid   The new uuid.
	 *
	 * @return array<string,string>
	 */
	private function clientColumns(NewClient $client, string $uuid): array {
		$now = (new DateTime())->format('Y-m-d\TH:i:sP');

		// TimeManager lists rows by status != 'deleted', which a NULL status never passes: '' is its own "live".
		return ['name' => $client->name, 'user_id' => $client->uid, 'uuid' => $uuid, 'created' => $now, 'changed' => $now, 'commit' => '', 'status' => ''];
	}//end clientColumns()

	/**
	 * Named parameters for an insert.
	 *
	 * @param IQueryBuilder        $qb     The query.
	 * @param array<string,string> $values Column values.
	 *
	 * @return array<string,mixed>
	 */
	private function namedParameters(IQueryBuilder $qb, array $values): array {
		$params = [];
		foreach ($values as $column => $value) {
			$params[$column] = $qb->createNamedParameter($value);
		}

		return $params;
	}//end namedParameters()

	/**
	 * One client row as a picker row, or null when it has no uuid.
	 *
	 * @param object $row The client row.
	 *
	 * @return array<string,string>|null
	 */
	private function clientPickerRow(object $row): ?array {
		$uuid = $this->entryInfo->stringProperty(row: $row, property: 'uuid');
		$name = $this->entryInfo->stringProperty(row: $row, property: 'name');
		if ($uuid === '') {
			return null;
		}

		return ['id' => $uuid, 'kind' => 'client', 'name' => $name, 'title' => $name];
	}//end clientPickerRow()

	/**
	 * The user's client rows; none when the query fails.
	 *
	 * @param object       $clientMapper The client mapper.
	 * @param ClientSearch $search       The user and the optional name filter.
	 *
	 * @return array<int,object>
	 */
	private function fetchClientRows(object $clientMapper, ClientSearch $search): array {
		try {
			$tableName = $clientMapper->getTableName();
			return $this->fetchObjects(result: $this->clientsQuery(tableName: $tableName, search: $search)->executeQuery());
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('TimeTrackerLinkService::fetchClientRows failed: ' . $e->getMessage());
			return [];
		}
	}//end fetchClientRows()

	/**
	 * The query of the user's clients, name-filtered and ordered by name.
	 *
	 * @param string       $tableName The client table.
	 * @param ClientSearch $search    The user and the optional name filter.
	 *
	 * @return IQueryBuilder
	 */
	private function clientsQuery(string $tableName, ClientSearch $search): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($tableName)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($search->uid)));

		if ($search->search !== null && $search->search !== '') {
			$pattern = '%' . $this->db->escapeLikeParameter($search->search) . '%';
			$qb->andWhere($qb->expr()->iLike('name', $qb->createNamedParameter($pattern)));
		}

		$qb->orderBy('name', 'ASC');

		return $qb;
	}//end clientsQuery()

	/**
	 * Every row of a result as an object; the cursor is closed.
	 *
	 * @param IResult $result The result.
	 *
	 * @return array<int,object>
	 */
	private function fetchObjects(IResult $result): array {
		$rows = [];
		$row  = $result->fetch();
		while ($row !== false) {
			$rows[] = (object)$row;
			$row    = $result->fetch();
		}

		$result->closeCursor();
		return $rows;
	}//end fetchObjects()

	/**
	 * A random RFC 4122 version 4 uuid.
	 *
	 * @return string
	 */
	private function generateUuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end generateUuid()
}//end class
