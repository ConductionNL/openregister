<?php

/**
 * OpenRegister Forms App Rows
 *
 * What OpenRegister reads from the NC Forms tables in more than one place:
 * the canonical status of a form row, and its submission count.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Status and submission count of an NC Forms form, shared by FormLinkService and FormsProvider.
 *
 * An instance over the database the caller already holds, so the two services ask
 * the rows they hold instead of reaching a static helper (PHPMD StaticAccess).
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
final class FormsAppRows {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database the Forms tables live in.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Map NC Forms' numeric `state` column + expiry timestamp onto
	 * the canonical `open` / `closed` / `draft` / `archived` strings
	 * used by the registry leaf row contract.
	 *
	 * NC Forms `state` values:
	 *   0 -> active (open)
	 *   1 -> archived (closed)
	 *   2 -> draft
	 *
	 * An `expires` at or before now also forces `closed`.
	 *
	 * @param integer $state   NC Forms `state` column.
	 * @param integer $expires NC Forms `expires` epoch (0 = no expiry).
	 *
	 * @return string Canonical status.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function status(int $state, int $expires): string {
		if ($state === 1) {
			return 'archived';
		}

		if ($state === 2) {
			return 'draft';
		}

		if ($expires > 0 && $expires <= time()) {
			return 'closed';
		}

		return 'open';
	}//end status()

	/**
	 * Best-effort submission count for a given form id.
	 *
	 * Defensive: returns 0 when the query fails.
	 *
	 * @param integer $formId The NC Forms form id.
	 *
	 * @return integer
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function submissionCount(int $formId): int {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select($qb->createFunction('COUNT(*)'))
				->from('forms_v2_submissions')
				->where($qb->expr()->eq('form_id', $qb->createNamedParameter($formId)));
			$result = $qb->executeQuery();
			$count = (int)$result->fetchOne();
			$result->closeCursor();
			return $count;
		} catch (Throwable $e) {
			return 0;
		}
	}//end submissionCount()

	/**
	 * The NC Forms forms a user owns, newest first.
	 *
	 * @param string $uid The owner uid.
	 *
	 * @return list<array<string, mixed>> The rows.
	 *
	 * @throws Throwable When the query fails.
	 */
	public function ownedBy(string $uid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'hash', 'title', 'description', 'expires', 'state')
			->from('forms_v2_forms')
			->where($qb->expr()->eq('owner_id', $qb->createNamedParameter($uid)))
			->orderBy('last_updated', 'DESC');
		return $this->fetchRows(result: $qb->executeQuery());
	}//end ownedBy()

	/**
	 * Every row of a query result.
	 *
	 * @param IResult $result The result.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fetchRows(IResult $result): array {
		$rows = [];
		$row  = $result->fetch();
		while ($row !== false) {
			$rows[] = $row;
			$row    = $result->fetch();
		}

		return $rows;
	}//end fetchRows()

	/**
	 * The picker row of an NC Forms form.
	 *
	 * @param array<string, mixed> $row       The NC Forms row.
	 * @param array<int, true>     $linkedSet The form ids already linked to the object.
	 *
	 * @return array<string, mixed>
	 */
	public function pickerRow(array $row, array $linkedSet): array {
		$formId  = (int)($row['id'] ?? 0);
		$expires = (int)($row['expires'] ?? 0);
		return [
			'id' => $formId,
			'hash' => (string)($row['hash'] ?? ''),
			'title' => (string)($row['title'] ?? ''),
			'description' => (string)($row['description'] ?? ''),
			'status' => $this->status(state: (int)($row['state'] ?? 0), expires: $expires),
			'expiresAt' => $this->atomExpiry(expires: $expires),
			'submissionCount' => $this->submissionCount(formId: $formId),
			'linked' => isset($linkedSet[$formId]),
		];
	}//end pickerRow()

	/**
	 * An expiry epoch as an ATOM date, or null when the form does not expire.
	 *
	 * @param integer $expires The epoch, 0 for none.
	 *
	 * @return string|null
	 */
	private function atomExpiry(int $expires): ?string {
		if ($expires > 0) {
			return gmdate(DATE_ATOM, $expires);
		}

		return null;
	}//end atomExpiry()

	/**
	 * The id row of an NC Forms form with that id owned by the user, or false when there is none.
	 *
	 * @param integer $formId The NC Forms form id.
	 * @param string  $uid    The owner to match.
	 *
	 * @return array|false The row, or false.
	 */
	public function ownedRow(int $formId, string $uid): array|false {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('forms_v2_forms')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($formId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('owner_id', $qb->createNamedParameter($uid)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();
		return $row;
	}//end ownedRow()

	/**
	 * The NC Forms row of a form, or false when there is none.
	 *
	 * @param integer $formId The NC Forms form id.
	 *
	 * @return array<string, mixed>|false
	 */
	public function row(int $formId): array|false {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'hash', 'title', 'expires', 'state')
			->from('forms_v2_forms')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($formId)));
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();
		return $row;
	}//end row()

	/**
	 * The link-time metadata of an NC Forms row.
	 *
	 * @param array<string, mixed> $row The NC Forms row.
	 *
	 * @return array{title:?string, hash:?string, status:?string, expiresAt:?DateTime}
	 */
	public function metadata(array $row): array {
		$expires   = (int)($row['expires'] ?? 0);
		$expiresAt = null;
		if ($expires > 0) {
			$expiresAt = (new DateTime())->setTimestamp($expires);
		}

		return [
			'title' => (string)($row['title'] ?? ''),
			'hash' => (string)($row['hash'] ?? ''),
			'status' => $this->status(state: (int)($row['state'] ?? 0), expires: $expires),
			'expiresAt' => $expiresAt,
		];
	}//end metadata()
}//end class
