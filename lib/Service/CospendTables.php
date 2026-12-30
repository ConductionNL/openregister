<?php

/**
 * OpenRegister CospendTables
 *
 * Reads NC Cospend's own project and bill tables.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\DB\IResult;
use OCP\IDBConnection;
use Throwable;

/**
 * Reads NC Cospend projects and bills straight from Cospend's tables, in
 * the row shapes the Cospend link service caches and lists; a failed read
 * is logged and yields nothing.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
final class CospendTables {

	private const PROJECTS_TABLE = 'cospend_projects';

	private const BILLS_TABLE = 'cospend_bills';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db      DB connection for the Cospend tables.
	 * @param LinkServiceRuntimeInterface $runtime Supplies the logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * The lower-cased name filter, or null for no filter.
	 *
	 * @param string $search The search text; '' for none.
	 *
	 * @return string|null
	 */
	private function searchNeedle(string $search): ?string {
		if ($search === '') {
			return null;
		}

		return mb_strtolower($search);
	}//end searchNeedle()

	/**
	 * Read the user's projects ordered by name; a failure is logged and yields none.
	 *
	 * @param string $uid    The current user's id.
	 * @param string $search Name-substring filter; '' for none.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function queryProjects(string $uid, string $search): array {
		try {
			$result = $this->userProjectsQuery(uid: $uid)->executeQuery();
			$out = $this->collectProjects(result: $result, needle: $this->searchNeedle(search: $search));
			$result->closeCursor();
			return $out;
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('CospendLinkService::getAvailableProjects failed: ' . $e->getMessage());
			return [];
		}//end try
	}//end queryProjects()

	/**
	 * The query for a user's projects, by name.
	 *
	 * @param string $uid The user id.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryBuilder
	 */
	private function userProjectsQuery(string $uid): \OCP\DB\QueryBuilder\IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::PROJECTS_TABLE)
			->where($qb->expr()->eq('user_id', $qb->createNamedParameter($uid)))
			->orderBy('name', 'ASC');

		return $qb;
	}//end userProjectsQuery()

	/**
	 * Normalise the fetched project rows, keeping those whose name contains the needle.
	 *
	 * @param IResult     $result The project query result.
	 * @param string|null $needle Lower-cased name filter, or null.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function collectProjects(IResult $result, ?string $needle): array {
		$out = [];
		$row = $result->fetch();
		while ($row !== false) {
			$project = $this->normaliseProjectRow(row: $row);
			$row = $result->fetch();
			if ($needle !== null && str_contains(mb_strtolower((string)$project['name']), $needle) === false) {
				continue;
			}

			$out[] = $project;
		}

		return $out;
	}//end collectProjects()

	/**
	 * Fetch a normalised Cospend project row by id.
	 *
	 * @param string $projectId The Cospend project id.
	 * @param string|null $ownerUid When set, only a project this user owns is returned.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function fetchProject(string $projectId, ?string $ownerUid = null): ?array {
		try {
			$result = $this->projectQuery(projectId: $projectId, ownerUid: $ownerUid)->executeQuery();
			$row = $result->fetch();
			$result->closeCursor();

			if ($row === false) {
				return null;
			}

			return $this->normaliseProjectRow(row: $row);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('CospendLinkService::fetchProject failed: ' . $e->getMessage());
			return null;
		}//end try
	}//end fetchProject()

	/**
	 * The query for one project.
	 *
	 * @param string $projectId The Cospend project id.
	 * @param string|null $ownerUid When set, only a project this user owns is returned.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryBuilder
	 */
	private function projectQuery(string $projectId, ?string $ownerUid = null): \OCP\DB\QueryBuilder\IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::PROJECTS_TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($projectId)))
			->setMaxResults(1);
		if ($ownerUid !== null) {
			$qb->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($ownerUid)));
		}

		return $qb;
	}//end projectQuery()

	/**
	 * Fetch a normalised Cospend bill row by project + bill id.
	 *
	 * @param string $projectId The Cospend project id.
	 * @param int $billId The Cospend bill id.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function fetchBill(string $projectId, int $billId): ?array {
		try {
			$result = $this->billQuery(projectId: $projectId, billId: $billId)->executeQuery();
			$row = $result->fetch();
			$result->closeCursor();

			if ($row === false) {
				return null;
			}

			return self::billRow(row: $row, projectId: $projectId);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('CospendLinkService::fetchBill failed: ' . $e->getMessage());
			return null;
		}//end try
	}//end fetchBill()

	/**
	 * The query for one bill of a project.
	 *
	 * @param string $projectId The Cospend project id.
	 * @param int    $billId    The Cospend bill id.
	 *
	 * @return \OCP\DB\QueryBuilder\IQueryBuilder
	 */
	private function billQuery(string $projectId, int $billId): \OCP\DB\QueryBuilder\IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::BILLS_TABLE)
			->where($qb->expr()->eq('id', $qb->createNamedParameter($billId, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId)))
			->setMaxResults(1);

		return $qb;
	}//end billQuery()

	/**
	 * A bill row in the shape the link service uses.
	 *
	 * @param array<string, mixed> $row       The bill row.
	 * @param string               $projectId The project it was read under.
	 *
	 * @return array{id: int, projectId: string, what: string, amount: float|null}
	 */
	private static function billRow(array $row, string $projectId): array {
		$amount = null;
		if (isset($row['amount']) === true) {
			$amount = (float)$row['amount'];
		}

		return [
			'id' => (int)($row['id'] ?? 0),
			'projectId' => (string)($row['project_id'] ?? $projectId),
			'what' => (string)($row['what'] ?? ''),
			'amount' => $amount,
		];
	}//end billRow()

	/**
	 * Normalise a raw cospend_projects row into the picker / cache shape.
	 *
	 * @param array<string,mixed> $row Raw DB row.
	 *
	 * @return array<string,mixed>
	 */
	private function normaliseProjectRow(array $row): array {
		return [
			'id' => (string)($row['id'] ?? ''),
			'name' => (string)($row['name'] ?? ($row['id'] ?? '')),
			'currency' => (string)($row['currency_name'] ?? ''),
			'userId' => (string)($row['user_id'] ?? ''),
		];
	}//end normaliseProjectRow()
}//end class
