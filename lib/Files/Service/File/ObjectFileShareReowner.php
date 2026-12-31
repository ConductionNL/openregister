<?php

/**
 * Points the shares of moved object files at the openregister account.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * A share whose owner no longer holds the file stops resolving (a link 404s, a
 * colleague's share answers 503), and a link whose initiator no longer reaches the
 * file 404s too; this re-owns every kind of share, owner and initiator.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileShareReowner {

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
	 * Re-own the shares of these files to an account.
	 *
	 * A share made with the account itself is left alone: re-owning it would
	 * make the account share a file with itself.
	 *
	 * @param array<int, int> $fileIds The moved files.
	 * @param string          $owner   The account that now holds them.
	 *
	 * @return int How many shares were re-owned.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function reown(array $fileIds, string $owner): int {
		$count = 0;
		foreach (array_chunk($fileIds, 500) as $chunk) {
			$count += $this->reownChunk(fileIds: $chunk, owner: $owner);
		}

		return $count;
	}//end reown()

	/**
	 * Re-own the shares of at most 500 files in one statement.
	 *
	 * @param array<int, int> $fileIds The moved files.
	 * @param string          $owner   The account that now holds them.
	 *
	 * @return int How many shares were re-owned.
	 */
	private function reownChunk(array $fileIds, string $owner): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update('share')
			->set('uid_owner', $qb->createNamedParameter($owner))
			// Nextcloud hides a link share whose initiator cannot reach the file (live: 404), so the initiator moves too.
			->set('uid_initiator', $qb->createNamedParameter($owner))
			->where($qb->expr()->in('file_source', $qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)))
			->andWhere($qb->expr()->neq('uid_owner', $qb->createNamedParameter($owner)))
			->andWhere(
				$qb->expr()->orX(
					$qb->expr()->isNull('share_with'),
					$qb->expr()->neq('share_with', $qb->createNamedParameter($owner))
				)
			);

		return $qb->executeStatement();
	}//end reownChunk()

	/**
	 * Whether a file has any share at all (a link, a share with a person or a group).
	 *
	 * @param int $fileId The file.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function hasShares(int $fileId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('share')
			->where($qb->expr()->eq('file_source', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);
		$result = $qb->executeQuery();
		$found = $result->fetch() !== false;
		$result->closeCursor();

		return $found;
	}//end hasShares()
}//end class
