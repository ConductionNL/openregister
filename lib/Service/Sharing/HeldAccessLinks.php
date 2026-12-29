<?php

/**
 * OpenRegister HeldAccessLinks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLink;
use OCA\OpenRegister\Kernel\Contracts\Core\HeldAccessLinksInterface;

/**
 * Stored access links by id and uuid, read and removed through the link mapper.
 *
 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
 */
final class HeldAccessLinks implements HeldAccessLinksInterface {

	/**
	 * Constructor.
	 *
	 * @param AccessLinkMapperInterface  $mapper The link rows.
	 * @param AccessLinkServiceInterface $links  The link service, which knows a link's address.
	 */
	public function __construct(
		private readonly AccessLinkMapperInterface $mapper,
		private readonly AccessLinkServiceInterface $links,
	) {
	}//end __construct()

	/**
	 * The stored link under this id, or null when there is none or it carries another uuid.
	 *
	 * @param int    $id   The row id.
	 * @param string $uuid The uuid the link was minted with.
	 *
	 * @return HeldAccessLink|null
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	#[\Override]
	public function heldLink(int $id, string $uuid): ?HeldAccessLink {
		$link = $this->row(id: $id, uuid: $uuid);
		if ($link === null) {
			return null;
		}

		return new HeldAccessLink(
			id: (int) $link->getId(),
			uuid: (string) $link->getUuid(),
			url: $this->links->linkUrl(anchor: (string) $link->getAnchor()),
			revoked: $link->getRevokedAt() !== null
		);
	}//end heldLink()

	/**
	 * Delete the stored link under this id and uuid; nothing happens when it is already gone.
	 *
	 * @param int    $id   The row id.
	 * @param string $uuid The uuid the link was minted with.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-set-access-links-and-grants/specs/example-sets/spec.md#requirement-a-fragment-may-declare-access-links-on-its-objects
	 */
	#[\Override]
	public function removeLink(int $id, string $uuid): void {
		$link = $this->row(id: $id, uuid: $uuid);
		if ($link !== null) {
			$this->mapper->delete($link);
		}
	}//end removeLink()

	/**
	 * The row under this id when it carries this uuid.
	 *
	 * @param int    $id   The row id.
	 * @param string $uuid The uuid the link was minted with.
	 *
	 * @return AccessLink|null
	 */
	private function row(int $id, string $uuid): ?AccessLink {
		$link = $this->mapper->findById(id: $id);
		if ($link === null || $link->getUuid() !== $uuid) {
			return null;
		}

		return $link;
	}//end row()
}//end class
