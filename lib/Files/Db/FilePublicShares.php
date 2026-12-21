<?php

/**
 * FilePublicShares
 *
 * Publishes a file as a Nextcloud public link share (read only, expiring at the
 * end of the publication window), answers its share, and depublishes it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use DateTime;
use Exception;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Public link shares of files, read and written on the share table.
 *
 * @spec openspec/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
 */
final class FilePublicShares {

	/**
	 * The permissions of a public share: read only.
	 */
	private const PUBLIC_SHARE_PERMISSIONS = 1;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db        Database connection.
	 * @param ShareUrlBuilder $shareUrls Share link builder for the host the visitor used.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ShareUrlBuilder $shareUrls,
	) {
	}//end __construct()

	/**
	 * Publish a file as a public link share, or answer the share it already has.
	 *
	 * @param PublicShareRequest $request The file, its owner and sharer, and the end of the publication window.
	 *
	 * @return array<string,mixed> The share's id, token, links and publication time.
	 *
	 * @throws Exception When the share cannot be written.
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
	 */
	public function publish(PublicShareRequest $request): array {
		// Check if a public share already exists for this file.
		$existingShare = $this->getPublicShare(fileId: $request->fileId);
		if ($existingShare !== null) {
			return $this->shareInfo(share: $existingShare);
		}

		return $this->createPublicShare(request: $request);
	}//end publish()

	/**
	 * Delete every public link share of a file.
	 *
	 * @param int $fileId The filecache id.
	 *
	 * @return array{deleted_shares: int, file_id: int}
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
	 */
	public function depublish(int $fileId): array {
		// Delete all public shares for this file.
		$qb = $this->db->getQueryBuilder();
		$qb->delete('share')
			->where($qb->expr()->eq('file_source', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('share_type', $qb->createNamedParameter(3, IQueryBuilder::PARAM_INT)));
		// 3 = public link.
		$deletedCount = $qb->executeStatement();

		return [
			'deleted_shares' => $deletedCount,
			'file_id' => $fileId,
		];
	}//end depublish()

	/**
	 * Whether a file has a public link share.
	 *
	 * @param int $fileId The filecache id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/file-publication-window/spec.md#requirement-a-depublication-date-expires-the-public-share-req-fpw-102
	 */
	public function isPublished(int $fileId): bool {
		return $this->getPublicShare(fileId: $fileId) !== null;
	}//end isPublished()


	/**
	 * What a publication answers: the share id and token, its links and when it was published.
	 *
	 * @param array{id: int, token: string, stime: int|string} $share The share row.
	 *
	 * @return array{id: int, token: string, accessUrl: string, downloadUrl: string, published: string}
	 */
	private function shareInfo(array $share): array {
		return [
			'id' => $share['id'],
			'token' => $share['token'],
			'accessUrl' => $this->shareUrls->shareLink(token: $share['token']),
			'downloadUrl' => $this->shareUrls->shareLink(token: $share['token']) . '/download',
			'published' => (new DateTime())->setTimestamp((int) $share['stime'])->format('c'),
		];
	}//end shareInfo()

	/**
	 * Create the public link share and answer what was created.
	 *
	 * @param PublicShareRequest $request The file, the sharer, the owner and the end of the window.
	 *
	 * @return array{id: int, token: string, accessUrl: string, downloadUrl: string, published: string}
	 *
	 * @throws \Exception If the share creation fails
	 */
	private function createPublicShare(PublicShareRequest $request): array {
		// Generate a unique token for the share, then insert it.
		$row     = self::shareRow(request: $request, token: $this->generateShareToken());
		$shareId = $this->insertShare(row: $row);

		return $this->shareInfo(share: ['id' => $shareId, 'token' => $row['token'][0], 'stime' => $row['stime'][0]]);
	}//end createPublicShare()

	/**
	 * The share row, column by column, as `[value, parameter type]`, in insert order.
	 *
	 * @param PublicShareRequest $request The file, the sharer, the owner and the end of the window.
	 * @param string             $token   The new share's token.
	 *
	 * @return array<string, array{0: mixed, 1: int|string}> The row.
	 */
	private static function shareRow(PublicShareRequest $request, string $token): array {
		return [
			// 3 = public link.
			'share_type' => [3, IQueryBuilder::PARAM_INT],
			'share_with' => [null, IQueryBuilder::PARAM_STR],
			'password' => [null, IQueryBuilder::PARAM_STR],
		] + self::shareSourceColumns(request: $request) + self::sharePublicationColumns(request: $request, token: $token);
	}//end shareRow()

	/**
	 * Who shares what: the owner, the initiator and the file.
	 *
	 * @param PublicShareRequest $request The file, the sharer and the owner.
	 *
	 * @return array<string, array{0: mixed, 1: int|string}> The columns.
	 */
	private static function shareSourceColumns(PublicShareRequest $request): array {
		return [
			'uid_owner' => [$request->shareOwner, IQueryBuilder::PARAM_STR],
			'uid_initiator' => [$request->sharedBy, IQueryBuilder::PARAM_STR],
			'parent' => [null, IQueryBuilder::PARAM_STR],
			'item_type' => ['file', IQueryBuilder::PARAM_STR],
			'item_source' => [$request->fileId, IQueryBuilder::PARAM_INT],
			'item_target' => ['/' . $request->fileId, IQueryBuilder::PARAM_STR],
			'file_source' => [$request->fileId, IQueryBuilder::PARAM_INT],
			'file_target' => ['/' . $request->fileId, IQueryBuilder::PARAM_STR],
		];
	}//end shareSourceColumns()

	/**
	 * How the link is published: read only, from now, until the end of the window.
	 *
	 * @param PublicShareRequest $request The end of the window.
	 * @param string             $token   The new share's token.
	 *
	 * @return array<string, array{0: mixed, 1: int|string}> The columns.
	 */
	private static function sharePublicationColumns(PublicShareRequest $request, string $token): array {
		return [
			'permissions' => [self::PUBLIC_SHARE_PERMISSIONS, IQueryBuilder::PARAM_INT],
			'stime' => [time(), IQueryBuilder::PARAM_INT],
			'accepted' => [0, IQueryBuilder::PARAM_INT],
			// The share carries the end of the window, so Nextcloud stops
			// serving the link on the date with nothing having to run.
			// An OR-side flag alone would leave a public URL that still
			// works, which is not a depublication.
			'expiration' => [$request->depublished?->format('Y-m-d H:i:s'), IQueryBuilder::PARAM_STR],
			'token' => [$token, IQueryBuilder::PARAM_STR],
			'mail_send' => [0, IQueryBuilder::PARAM_INT],
			'hide_download' => [0, IQueryBuilder::PARAM_INT],
		];
	}//end sharePublicationColumns()

	/**
	 * Insert one share row.
	 *
	 * @param array<string, array{0: mixed, 1: int|string}> $row The row, column by column.
	 *
	 * @return int The new share's id.
	 *
	 * @throws \Exception If the share creation fails
	 */
	private function insertShare(array $row): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('share');
		$values = [];
		foreach ($row as $column => $cell) {
			$values[$column] = $qb->createNamedParameter($cell[0], $cell[1]);
		}

		$qb->values(values: $values);
		if ($qb->executeStatement() !== 1) {
			throw new Exception('Failed to create public share in database');
		}

		// Get the ID of the newly created share.
		return $qb->getLastInsertId();
	}//end insertShare()

	/**
	 * Get an existing public share for a file.
	 *
	 * @param int $fileId The file ID
	 *
	 * @return array|null The share information or null if not found
	 *
	 * @phpstan-param  int $fileId
	 * @phpstan-return array{id: int, token: string, stime: int}|null
	 */
	private function getPublicShare(int $fileId): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id', 'token', 'stime')
			->from('share')
			->where($qb->expr()->eq('file_source', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('share_type', $qb->createNamedParameter(3, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		$result = $qb->executeQuery();
		$share = $result->fetch();
		$result->closeCursor();

		if ($share === false) {
			return null;
		}

		return $share;
	}//end getPublicShare()

	/**
	 * Generate a unique share token.
	 *
	 * @return string A unique share token
	 *
	 * @phpstan-return string
	 */
	private function generateShareToken(): string {
		$token = $this->randomShareToken();

		// If token exists, generate a new one recursively.
		if ($this->shareTokenExists(token: $token) === true) {
			return $this->generateShareToken();
		}

		return $token;
	}//end generateShareToken()

	/**
	 * A random token like Nextcloud's own: 15 letters and digits.
	 *
	 * @return string The token.
	 */
	private function randomShareToken(): string {
		$characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		$token = '';
		$max = strlen($characters) - 1;

		for ($i = 0; $i < 15; $i++) {
			$token .= $characters[random_int(0, $max)];
		}

		return $token;
	}//end randomShareToken()

	/**
	 * Whether a share already uses the token.
	 *
	 * @param string $token The token.
	 *
	 * @return bool True when a share row carries it.
	 */
	private function shareTokenExists(string $token): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from('share')
			->where($qb->expr()->eq('token', $qb->createNamedParameter($token)));

		$result = $qb->executeQuery();
		$exists = $result->fetch();
		$result->closeCursor();

		return $exists !== false;
	}//end shareTokenExists()
}//end class
