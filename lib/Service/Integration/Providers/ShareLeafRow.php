<?php

/**
 * ShareLeafRow
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCP\Share\IShare;
use Throwable;

/**
 * Maps one Nextcloud share to the shares leaf-row contract (id, recipient,
 * permissions, dates, node, link, revoke right and data), for SharesProvider.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareLeafRow {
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
	public function of(IShare $share, string $userId): ?array {
		try {
			return $this->shareTerms(share: $share) + $this->shareNodeFields(share: $share, userId: $userId);
		} catch (Throwable $e) {
			return null;
		}
	}//end of()

	/**
	 * The id, recipient, permissions and dates of a share, in leaf-row order.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array<string,mixed>
	 */
	private function shareTerms(IShare $share): array {
		$sharedWith = (string)($share->getSharedWith() ?? '');

		return [
			'id' => (string)$share->getId(),
			'shareType' => (int)$share->getShareType(),
			'shareWith' => $sharedWith,
			'shareWithDisplayname' => (string)($share->getSharedWithDisplayName() ?? $sharedWith),
			'permissions' => (int)$share->getPermissions(),
			'passwordProtected' => $this->hasPassword(share: $share),
			'expiration' => $this->expiration(share: $share),
			'stime' => $this->shareTimestamp(share: $share),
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
	private function shareNodeFields(IShare $share, string $userId): array {
		// IShare::getNode() is declared to return Node and throws when the
		// node is gone, so the null guards here were unreachable.
		$node   = $share->getNode();
		$nodeId = (int)$node->getId();

		return [
			'nodeName' => (string)$node->getName(),
			'canRevoke' => (string)($share->getSharedBy() ?? '') === $userId,
			'url' => $this->filesUrl(nodeId: $nodeId),
			'data' => $this->shareData(share: $share, nodeId: $nodeId),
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
	private function shareData(IShare $share, int $nodeId): array {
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
	private function hasPassword(IShare $share): bool {
		return $share->getPassword() !== null && $share->getPassword() !== '';
	}//end hasPassword()

	/**
	 * A share's expiration as an ATOM date, or null without one.
	 *
	 * @param IShare $share The share.
	 *
	 * @return string|null
	 */
	private function expiration(IShare $share): ?string {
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
	private function shareTimestamp(IShare $share): int {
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
	 *
	 * @spec openspec/specs/integration-shares/spec.md
	 */
	public function filesUrl(int $nodeId): string {
		if ($nodeId > 0) {
			return '/index.php/apps/files/?fileid=' . $nodeId;
		}

		return '/index.php/apps/files';
	}//end filesUrl()
}//end class
