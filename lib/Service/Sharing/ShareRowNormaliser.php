<?php

/**
 * Turns a Nextcloud share into the row the registry "Shares" leaf shows.
 *
 * Split out of ShareLinkService, which lists the rows.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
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
 * @spec openspec/specs/integration-shares/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use DateTimeInterface;
use OCP\Share\IShare;
use Throwable;

/**
 * Normalises an IShare into the leaf-row contract.
 *
 * @spec openspec/specs/integration-shares/spec.md
 */
final class ShareRowNormaliser {

	/**
	 * Normalise an `IShare` into the leaf-row contract.
	 *
	 * @param IShare $share  Share to normalise.
	 * @param string $userId Current user uid (drives `canRevoke`).
	 *
	 * @return array<string,mixed>|null The row, or null when the share cannot be read (its node is gone).
	 *
	 * @spec openspec/specs/integration-shares/spec.md#requirement-query-time-aggregation-via-ocp-share-imanager
	 */
	public function normalise(IShare $share, string $userId): ?array {
		try {
			return array_merge(
				[
					'shareId' => (string)$share->getId(),
					'shareType' => (int)$share->getShareType(),
				],
				$this->recipientFields(share: $share),
				$this->fileFields(share: $share),
				['canRevoke' => (string)($share->getSharedBy() ?? '') === $userId]
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end normalise()

	/**
	 * Who a share is with, what it allows and when it runs, in leaf-row form.
	 *
	 * @param IShare $share The share.
	 *
	 * @return array<string, mixed> shareWith, shareWithDisplayName, permissions, passwordProtected, expiration, createdAt.
	 */
	private function recipientFields(IShare $share): array {
		$sharedWith = (string)($share->getSharedWith() ?? '');

		return [
			'shareWith' => $sharedWith,
			'shareWithDisplayName' => (string)($share->getSharedWithDisplayName() ?? $sharedWith),
			'permissions' => (int)$share->getPermissions(),
			'passwordProtected' => $share->getPassword() !== null && $share->getPassword() !== '',
			'expiration' => $this->atomOrNull(date: $share->getExpirationDate()),
			'createdAt' => $this->atomOrNull(date: $share->getShareTime()),
		];
	}//end recipientFields()

	/**
	 * The shared file's id and name, in leaf-row form.
	 *
	 * IShare::getNode() is declared to return Node and throws when the node
	 * is gone; normalise() turns that into "no row".
	 *
	 * @param IShare $share The share.
	 *
	 * @return array{fileId: int, fileName: string} The fields.
	 */
	private function fileFields(IShare $share): array {
		$node = $share->getNode();

		return [
			'fileId' => (int)$node->getId(),
			'fileName' => (string)$node->getName(),
		];
	}//end fileFields()

	/**
	 * A date as an ATOM string, or null.
	 *
	 * @param DateTimeInterface|null $date The date.
	 *
	 * @return string|null The formatted date.
	 */
	private function atomOrNull(?DateTimeInterface $date): ?string {
		if ($date === null) {
			return null;
		}

		return $date->format(DateTimeInterface::ATOM);
	}//end atomOrNull()

}//end class
