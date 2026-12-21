<?php

/**
 * The leaf-row contract of the shares tab: one row per share.
 *
 * Split out of SharesProvider, which walks the shares; this only shapes what
 * the walk found, from an `IShare` or from a ShareLinkService row, into the
 * `id` / `url` / `data` row the registry widget reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCP\Share\IShare;
use Throwable;

/**
 * Shapes shares into the registry widget's leaf rows.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareLeafRows {

	/**
	 * Map a ShareLinkService row to the registry widget's row contract.
	 *
	 * The service exposes the Tier-2 shape (`shareId` / `fileId` /
	 * `shareWithDisplayName` / `createdAt`); the registry widget expects
	 * `id` / `url` / `data`. This adapter bridges the two without a
	 * second IManager walk.
	 *
	 * @param array<string,mixed> $row Service row.
	 *
	 * @return array<string,mixed> Widget row.
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function mapServiceRow(array $row): array {
		$fileId = (int)($row['fileId'] ?? 0);

		return self::serviceRowTerms(row: $row) + [
			'nodeName' => (string)($row['fileName'] ?? ''),
			'canRevoke' => (bool)($row['canRevoke'] ?? false),
			'url' => self::filesUrl(nodeId: $fileId),
			'data' => [
				'id' => (string)($row['shareId'] ?? ''),
				'nodeId' => $fileId,
			],
		];
	}//end mapServiceRow()

	/**
	 * The id, recipient, permissions and dates of a ShareLinkService row, in widget-row order.
	 *
	 * @param array<string,mixed> $row Service row.
	 *
	 * @return array<string,mixed>
	 */
	private static function serviceRowTerms(array $row): array {
		return [
			'id' => (string)($row['shareId'] ?? ''),
			'shareType' => (int)($row['shareType'] ?? 0),
			'shareWith' => (string)($row['shareWith'] ?? ''),
			'shareWithDisplayname' => (string)($row['shareWithDisplayName'] ?? ''),
			'permissions' => (int)($row['permissions'] ?? 0),
			'passwordProtected' => (bool)($row['passwordProtected'] ?? false),
			'expiration' => $row['expiration'] ?? null,
			'stime' => $row['createdAt'] ?? null,
		];
	}//end serviceRowTerms()

	/**
	 * Normalise an `IShare` into the leaf-row contract.
	 *
	 * @param IShare $share Share to normalise.
	 * @param string $userId Current user uid (drives `canRevoke`).
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function normaliseShare(IShare $share, string $userId): ?array {
		try {
			return self::shareTerms(share: $share) + self::shareNodeFields(share: $share, userId: $userId);
		} catch (Throwable $e) {
			return null;
		}
	}//end normaliseShare()

	/**
	 * The id, recipient, permissions and dates of a share, in leaf-row order.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array<string,mixed>
	 */
	private static function shareTerms(IShare $share): array {
		$sharedWith = (string)($share->getSharedWith() ?? '');

		return [
			'id' => (string)$share->getId(),
			'shareType' => (int)$share->getShareType(),
			'shareWith' => $sharedWith,
			'shareWithDisplayname' => (string)($share->getSharedWithDisplayName() ?? $sharedWith),
			'permissions' => (int)$share->getPermissions(),
			'passwordProtected' => self::hasPassword(share: $share),
			'expiration' => self::expiration(share: $share),
			'stime' => self::shareTimestamp(share: $share),
		];
	}//end shareTerms()

	/**
	 * The shared node, its link, whether the user may revoke, and the row's data.
	 *
	 * @param IShare $share  The share.
	 * @param string $userId Current user uid (drives `canRevoke`).
	 *
	 * @return array<string,mixed>
	 */
	private static function shareNodeFields(IShare $share, string $userId): array {
		// IShare::getNode() is declared to return Node and throws when the
		// node is gone, so the null guards here were unreachable.
		$node   = $share->getNode();
		$nodeId = (int)$node->getId();

		return [
			'nodeName' => (string)$node->getName(),
			'canRevoke' => (string)($share->getSharedBy() ?? '') === $userId,
			'url' => self::filesUrl(nodeId: $nodeId),
			'data' => self::shareData(share: $share, nodeId: $nodeId),
		];
	}//end shareNodeFields()

	/**
	 * The row's data: the share id, its token, its owner and the node id.
	 *
	 * @param IShare $share  The share.
	 * @param int    $nodeId The shared node's id.
	 *
	 * @return array<string,mixed>
	 */
	private static function shareData(IShare $share, int $nodeId): array {
		return [
			'id' => (string)$share->getId(),
			'token' => (string)($share->getToken() ?? ''),
			'owner' => (string)($share->getSharedBy() ?? ''),
			'nodeId' => $nodeId,
		];
	}//end shareData()

	/**
	 * Whether a share carries a non-empty password.
	 *
	 * @param IShare $share The share.
	 *
	 * @return bool
	 */
	private static function hasPassword(IShare $share): bool {
		return $share->getPassword() !== null && $share->getPassword() !== '';
	}//end hasPassword()

	/**
	 * A share's expiration as an ATOM date, or null without one.
	 *
	 * @param IShare $share The share.
	 *
	 * @return string|null
	 */
	private static function expiration(IShare $share): ?string {
		$expDate = $share->getExpirationDate();
		if ($expDate === null) {
			return null;
		}

		return $expDate->format(\DateTimeInterface::ATOM);
	}//end expiration()

	/**
	 * A share's creation time as a unix timestamp, 0 without one.
	 *
	 * @param IShare $share The share.
	 *
	 * @return int
	 */
	private static function shareTimestamp(IShare $share): int {
		$stime = $share->getShareTime();
		if ($stime === null) {
			return 0;
		}

		return $stime->getTimestamp();
	}//end shareTimestamp()

	/**
	 * The Files app link for a node, or the Files app itself for no node.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return string
	 */
	private static function filesUrl(int $nodeId): string {
		if ($nodeId > 0) {
			return '/index.php/apps/files/?fileid=' . $nodeId;
		}

		return '/index.php/apps/files';
	}//end filesUrl()
}//end class
