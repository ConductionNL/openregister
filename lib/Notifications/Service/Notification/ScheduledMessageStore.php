<?php

/**
 * The scheduled messages table, read and written with a compare-and-set claim.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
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
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * `openregister_scheduled_messages` behind the sweep.
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
 */
class ScheduledMessageStore implements ScheduledMessageStoreInterface {

	/**
	 * The table.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_scheduled_messages';

	/**
	 * Row field => column, for every field the sweep writes.
	 *
	 * @var array<string, string>
	 */
	private const COLUMNS = [
		'state' => 'state',
		'attempts' => 'attempts',
		'claimedBy' => 'claimed_by',
		'claimedAt' => 'claimed_at',
		'lastError' => 'last_error',
		'messageId' => 'message_id',
		'response' => 'response',
	];

	/**
	 * Policy field => column, in the order rowOf() returns them.
	 *
	 * @var array<string, string>
	 */
	private const ROW_COLUMNS = [
		'id'        => 'id',
		'state'     => 'state',
		'attempts'  => 'attempts',
		'sendAt'    => 'send_at',
		'claimedAt' => 'claimed_at',
		'source'    => 'source',
		'path'      => 'path',
		'body'      => 'body',
		'headers'   => 'headers',
		'messageId' => 'message_id',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The pending and claimed rows, oldest first.
	 *
	 * @param int $limit The most rows to return.
	 *
	 * @return array<int, array<string, mixed>> The rows, in the policy's shape, plus the
	 *                                          channel and bound object the sweep's audit
	 *                                          entries are written against.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
	 */
	#[\Override]
	public function open(int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$open = [ScheduledMessagePolicy::PENDING, ScheduledMessagePolicy::CLAIMED];
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->in('state', $qb->createNamedParameter($open, IQueryBuilder::PARAM_STR_ARRAY)))
			->orderBy('id', 'ASC')
			->setMaxResults(max(1, $limit));

		return self::openRows(result: $qb->executeQuery());
	}//end open()

	/**
	 * The open rows of an executed query, in the policy's shape plus their channel and bound object.
	 *
	 * @param IResult $result The executed query; its cursor is closed here.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private static function openRows(IResult $result): array {
		$rows = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = self::rowOf(row: $row) + [
				'channel' => (string)($row['channel'] ?? ''),
				'objectUuid' => (string)($row['object_uuid'] ?? ''),
			];
		}

		$result->closeCursor();

		return $rows;
	}//end openRows()

	/**
	 * Write the claim only when id, state and attempts still match.
	 *
	 * @param array{id:string,state:string,attempts:int} $expect What the row must still hold.
	 * @param array<string, mixed>                        $set    The fields to write.
	 *
	 * @return bool True when exactly this call changed the row.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
	 */
	#[\Override]
	public function compareAndSet(array $expect, array $set): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE);
		$this->setFields(qb: $qb, fields: $set);
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$expect['id'], IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('state', $qb->createNamedParameter((string)$expect['state'])))
			->andWhere($qb->expr()->eq('attempts', $qb->createNamedParameter((int)$expect['attempts'], IQueryBuilder::PARAM_INT)));

		return $qb->executeStatement() === 1;
	}//end compareAndSet()

	/**
	 * Write the outcome of a send.
	 *
	 * @param string               $id     The row id.
	 * @param array<string, mixed> $fields The fields to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-the-scheduled-sweep-is-bounded-and-sends-once
	 */
	#[\Override]
	public function record(string $id, array $fields): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE);
		$this->setFields(qb: $qb, fields: $fields);
		$qb->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$id, IQueryBuilder::PARAM_INT)));
		$qb->executeStatement();
	}//end record()

	/**
	 * Store a composed message as pending and answer its id.
	 *
	 * @param array<string, mixed> $message channel, source, path, body, headers, objectUuid, author, sendAt.
	 *
	 * @return string The new row id.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	#[\Override]
	public function insert(array $message): string {
		$now    = gmdate('Y-m-d H:i:s');
		$values = self::columnsOf(message: $message) + ['created' => $now, 'updated' => $now];

		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE);
		foreach ($values as $column => $value) {
			$qb->setValue($column, $qb->createNamedParameter($value));
		}

		$qb->executeStatement();

		return (string)$qb->getLastInsertId();
	}//end insert()

	/**
	 * The row a new message is stored as, pending and not yet tried, without its timestamps.
	 *
	 * @param array<string, mixed> $message channel, source, path, body, headers, objectUuid, author, sendAt.
	 *
	 * @return array<string, mixed> Column => value.
	 */
	private static function columnsOf(array $message): array {
		return [
			'channel' => (string)($message['channel'] ?? ''),
			'source' => (string)($message['source'] ?? ''),
			'path' => (string)($message['path'] ?? ''),
			'body' => (string)json_encode(($message['body'] ?? [])),
			'headers' => (string)json_encode(($message['headers'] ?? [])),
			'object_uuid' => ($message['objectUuid'] ?? null),
			'author' => ($message['author'] ?? null),
			'send_at' => (string)($message['sendAt'] ?? ''),
			'state' => ScheduledMessagePolicy::PENDING,
			'attempts' => 0,
		];
	}//end columnsOf()

	/**
	 * The messages bound to one object, newest first.
	 *
	 * @param string $objectUuid The object.
	 * @param int    $limit      The most rows to return.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	#[\Override]
	public function forObject(string $objectUuid, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('object_uuid', $qb->createNamedParameter($objectUuid)))
			->orderBy('id', 'DESC')
			->setMaxResults(max(1, $limit));

		$result = $qb->executeQuery();
		$rows   = [];
		while (($row = $result->fetch()) !== false) {
			$rows[] = self::listedRowOf(row: $row);
		}

		$result->closeCursor();

		return $rows;
	}//end forObject()

	/**
	 * One message by id, or null.
	 *
	 * @param string $id The row id.
	 *
	 * @return array<string, mixed>|null The row, or null when there is none.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	#[\Override]
	public function find(string $id): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter((int)$id, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();
		if (is_array($row) === false) {
			return null;
		}

		return self::listedRowOf(row: $row);
	}//end find()

	/**
	 * A stored row as the list and the cancel path read it: the policy's shape
	 * plus what it is bound to and its outcome.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return array<string, mixed>
	 */
	private static function listedRowOf(array $row): array {
		return self::rowOf(row: $row) + [
			'channel' => (string)($row['channel'] ?? ''),
			'objectUuid' => (string)($row['object_uuid'] ?? ''),
			'author' => (string)($row['author'] ?? ''),
			'lastError' => (string)($row['last_error'] ?? ''),
		];
	}//end listedRowOf()

	/**
	 * Set the known fields, and `updated`, on an update.
	 *
	 * @param IQueryBuilder        $qb     The update.
	 * @param array<string, mixed> $fields Row field => value.
	 *
	 * @return void
	 */
	private function setFields(IQueryBuilder $qb, array $fields): void {
		foreach ($fields as $field => $value) {
			$column = (self::COLUMNS[$field] ?? null);
			if ($column === null) {
				continue;
			}

			if (is_array($value) === true) {
				$value = json_encode($value);
			}

			$qb->set($column, $qb->createNamedParameter($value));
		}

		$qb->set('updated', $qb->createNamedParameter(gmdate('Y-m-d H:i:s')));
	}//end setFields()

	/**
	 * One stored row in the shape the policy reads.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowOf(array $row): array {
		// A null column reads as missing; a missing state is pending, missing attempts are none.
		$row = array_filter($row, static fn (mixed $value): bool => $value !== null) + ['state' => ScheduledMessagePolicy::PENDING, 'attempts' => 0];

		$shaped = [];
		foreach (self::ROW_COLUMNS as $field => $column) {
			$shaped[$field] = (string)($row[$column] ?? '');
		}

		$shaped['attempts'] = (int)$row['attempts'];
		foreach (['body', 'headers'] as $json) {
			$shaped[$json] = self::decoded(json: $shaped[$json]);
		}

		return $shaped;
	}//end rowOf()

	/**
	 * A JSON column as an array; anything else as empty.
	 *
	 * @param mixed $json The column value.
	 *
	 * @return array<mixed>
	 */
	private static function decoded(mixed $json): array {
		if (is_string($json) === false || $json === '') {
			return [];
		}

		$value = json_decode($json, true);
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end decoded()
}//end class
