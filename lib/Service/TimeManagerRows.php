<?php

/**
 * Reads and writes NC TimeManager's own rows: clients, projects, tasks, time entries and commits.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Closure;
use OCP\IDBConnection;
use Throwable;

/**
 * TimeManager rows the way TimeManager itself writes them.
 *
 * Every row belongs to one user (`user_id`), carries a uuid, `created` and
 * `changed` as `Y-m-d H:i:s` in UTC, the uuid of a commit row so
 * TimeManager's sync clients pick the change up, and `status` ''. TimeManager
 * lists rows by `status != 'deleted'`, which a NULL status never passes, so a
 * row written without it is invisible in TimeManager. A row whose `status` is
 * `deleted` is gone for TimeManager and is never answered here.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
class TimeManagerRows {

	public const CLIENTS = 'timemanager_client';

	public const PROJECTS = 'timemanager_project';

	public const TASKS = 'timemanager_task';

	public const TIMES = 'timemanager_time';

	private const COMMITS = 'timemanager_commit';

	private const DELETED = 'deleted';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The connection TimeManager's tables live on.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Whether a row exists for the user and is not deleted.
	 *
	 * @param string $table The TimeManager table.
	 * @param string $uuid  The row's uuid.
	 * @param string $uid   The user it must belong to.
	 *
	 * @return bool True when the row is live and the user's.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function isLive(string $table, string $uuid, string $uid): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'status')
			->from($table)
			->where($qb->expr()->eq('uuid', $qb->createNamedParameter($uuid)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return is_array($row) === true && ($row['status'] ?? null) !== self::DELETED;
	}//end isLive()

	/**
	 * The uuid of the user's live project with this name under a client, if there is one.
	 *
	 * @param string $clientUuid The client's uuid.
	 * @param string $name       The project name.
	 * @param string $uid        The user.
	 *
	 * @return string|null The project's uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function projectNamed(string $clientUuid, string $name, string $uid): string|null {
		$qb = $this->db->getQueryBuilder();
		$qb->select('uuid', 'name', 'status')
			->from(self::PROJECTS)
			->where($qb->expr()->eq('client_uuid', $qb->createNamedParameter($clientUuid)))
			->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->orderBy('id', 'ASC');

		$result = $qb->executeQuery();
		$found = null;
		$row = $result->fetch();
		while ($row !== false && $found === null) {
			// The name column is a text column, compared here so no database needs a text equality.
			if (($row['status'] ?? null) !== self::DELETED && (string)($row['name'] ?? '') === $name) {
				$found = (string)$row['uuid'];
			}

			$row = $result->fetch();
		}

		$result->closeCursor();
		return $found;
	}//end projectNamed()

	/**
	 * Run the work in one transaction on TimeManager's connection: committed when it returns, rolled back when it throws.
	 *
	 * @param Closure $work The writes that belong together.
	 *
	 * @return mixed What the work returned.
	 *
	 * @throws Throwable Whatever the work threw, after the rollback.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function transactional(Closure $work): mixed {
		$this->db->beginTransaction();
		try {
			$result = $work();
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $result;
	}//end transactional()

	/**
	 * A new commit row for the user; its uuid goes on every row written in the same change.
	 *
	 * @param string $uid The user.
	 *
	 * @return string The commit uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function newCommit(string $uid): string {
		$commit = self::uuid();
		$this->write(table: self::COMMITS, values: ['user_id' => $uid, 'commit' => $commit, 'created' => self::now()]);

		return $commit;
	}//end newCommit()

	/**
	 * Insert a TimeManager row with its uuid, owner, timestamps and commit filled in.
	 *
	 * @param string                      $table  The TimeManager table.
	 * @param array<string, string|bool>  $values The row's own columns (name, project_uuid, start, billable, ...).
	 * @param array{0: string, 1: string} $owner  The user and the commit uuid.
	 *
	 * @return string The new row's uuid.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public function insert(string $table, array $values, array $owner): string {
		[$uid, $commit] = $owner;
		$uuid = self::uuid();
		$now = self::now();
		$this->write(
			table: $table,
			values: array_merge($values, ['user_id' => $uid, 'uuid' => $uuid, 'created' => $now, 'changed' => $now, 'commit' => $commit, 'status' => ''])
		);

		return $uuid;
	}//end insert()

	/**
	 * A date-time the way TimeManager stores one.
	 *
	 * @param DateTimeImmutable $moment The moment.
	 *
	 * @return string `Y-m-d H:i:s` in UTC.
	 *
	 * @spec openspec/specs/integration-time-tracker/spec.md
	 */
	public static function stamp(DateTimeImmutable $moment): string {
		return $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
	}//end stamp()

	/**
	 * Write one row; a bool goes as a boolean parameter, anything else as a string.
	 *
	 * @param string                     $table  The table.
	 * @param array<string, string|bool> $values Column => value.
	 *
	 * @return void
	 */
	private function write(string $table, array $values): void {
		$qb = $this->db->getQueryBuilder();
		$params = [];
		foreach ($values as $column => $value) {
			$type = IQueryBuilder::PARAM_STR;
			if (is_bool($value) === true) {
				$type = IQueryBuilder::PARAM_BOOL;
			}

			$params[$column] = $qb->createNamedParameter($value, $type);
		}

		$qb->insert($table)->values($params);
		$qb->executeStatement();
	}//end write()

	/**
	 * Now, the way TimeManager stores it.
	 *
	 * @return string `Y-m-d H:i:s` in UTC.
	 */
	private static function now(): string {
		return self::stamp(moment: new DateTimeImmutable('now'));
	}//end now()

	/**
	 * A random version 4 uuid.
	 *
	 * @return string The uuid.
	 */
	private static function uuid(): string {
		$data = random_bytes(16);
		$data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
		$data[8] = chr((ord($data[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end uuid()
}//end class
