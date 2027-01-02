<?php

/**
 * TimeManagerClients: create a TimeManager client and list a user's clients for the picker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\TimeTracker;

use DateTime;
use Exception;
use OCA\OpenRegister\Service\LinkServiceRuntimeInterface;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * The TimeManager client table as the time-tracker link service uses it: one insert and one list query.
 *
 * Lifted out of TimeTrackerLinkService, which builds it.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerClients {

	/**
	 * The entry kind a client row is listed as.
	 *
	 * @var string
	 */
	private const ENTRY_CLIENT = 'client';

	/**
	 * The collaborators.
	 *
	 * @param IDBConnection               $db        The database the TimeManager tables live in.
	 * @param TimeTrackerEntryInfo        $entryInfo Reads a property of a fetched row.
	 * @param LinkServiceRuntimeInterface $runtime   The logger.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly TimeTrackerEntryInfo $entryInfo,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Create a TimeManager client row.
	 *
	 * @param object    $clientMapper TimeManager's client mapper.
	 * @param NewClient $client       The client name and its owner.
	 *
	 * @return string The new client's uuid.
	 *
	 * @throws Exception When the insert fails (500).
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function create(object $clientMapper, NewClient $client): string {
		try {
			return $this->insertClient(clientMapper: $clientMapper, client: $client);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('TimeTrackerLinkService::createAndLinkClient failed: ' . $e->getMessage());
			throw new Exception('Failed to create TimeManager client', 500);
		}
	}//end create()

	/**
	 * The client picker rows for one user: the user's TimeManager clients, optionally narrowed by name.
	 *
	 * @param object       $clientMapper TimeManager's client mapper.
	 * @param ClientSearch $search       The user and the optional name search.
	 *
	 * @return array<int, array<string, string>> One row per client with a uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function pickerRows(object $clientMapper, ClientSearch $search): array {
		return $this->clientPickerRows(rows: $this->fetchClientRows(clientMapper: $clientMapper, search: $search));
	}//end pickerRows()

	/**
	 * Insert the client row into TimeManager's table.
	 *
	 * @param object    $clientMapper TimeManager's ClientMapper (for its table name).
	 * @param NewClient $client       The client name and its owner.
	 *
	 * @return string The new client's uuid.
	 */
	private function insertClient(object $clientMapper, NewClient $client): string {
		$uuid      = $this->generateUuid();
		$tableName = $clientMapper->getTableName();

		$qb = $this->db->getQueryBuilder();
		$qb->insert($tableName)->values($this->namedParameters(qb: $qb, values: $this->clientColumns(client: $client, uuid: $uuid)));
		$qb->executeStatement();

		return $uuid;
	}//end insertClient()

	/**
	 * The column values of a new client row.
	 *
	 * @param NewClient $client The client name and its owner.
	 * @param string    $uuid   The new client's uuid.
	 *
	 * @return array<string, string> The columns.
	 */
	private function clientColumns(NewClient $client, string $uuid): array {
		$now = (new DateTime())->format('Y-m-d\TH:i:sP');

		// TimeManager lists rows by status != 'deleted', which a NULL status never passes: '' is its own "live".
		return ['name' => $client->name, 'user_id' => $client->uid, 'uuid' => $uuid, 'created' => $now, 'changed' => $now, 'commit' => '', 'status' => ''];
	}//end clientColumns()

	/**
	 * A named string parameter per column value, in column order.
	 *
	 * @param IQueryBuilder        $qb     The query being built.
	 * @param array<string,string> $values Column => value.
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
	 * Picker rows for the client rows that carry a uuid.
	 *
	 * @param array<int,object> $rows Raw client rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function clientPickerRows(array $rows): array {
		$out = [];
		foreach ($rows as $row) {
			$entry = $this->clientPickerRow(row: $row);
			if ($entry !== null) {
				$out[] = $entry;
			}
		}

		return $out;
	}//end clientPickerRows()

	/**
	 * A picker row for one client row, or null when it carries no uuid.
	 *
	 * @param object $row Raw client row.
	 *
	 * @return array{id:string,kind:string,name:string,title:string}|null
	 */
	private function clientPickerRow(object $row): ?array {
		$uuid = $this->entryInfo->stringProperty(row: $row, property: 'uuid');
		$name = $this->entryInfo->stringProperty(row: $row, property: 'name');
		if ($uuid === '') {
			return null;
		}

		return ['id' => $uuid, 'kind' => self::ENTRY_CLIENT, 'name' => $name, 'title' => $name];
	}//end clientPickerRow()

	/**
	 * The user's client rows, or none when the read fails.
	 *
	 * @param object       $clientMapper TimeManager's ClientMapper (for its table name).
	 * @param ClientSearch $search       The user and the optional name filter.
	 *
	 * @return array<int, object> The rows.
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
	 * The query for the user's clients, filtered by name when asked.
	 *
	 * @param string       $tableName The client table.
	 * @param ClientSearch $search    The user and the optional name filter.
	 *
	 * @return IQueryBuilder The query.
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
	 * Every row of a result as an object, closing the cursor afterwards.
	 *
	 * @param IResult $result The query result.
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
	 * Generate a v4 uuid for new TimeManager rows.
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
