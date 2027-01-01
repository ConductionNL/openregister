<?php
/**
 * EmailLinkParentInterface: the object an email link hangs off.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Reads the parent object of one email link row.
 *
 * The entity relations API (Processes) authorises an email-bound relation on the
 * email link's parent object; Integrations keeps the email links and binds its
 * mapper in its own map.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
interface EmailLinkParentInterface {

	/**
	 * The parent object of an email link.
	 *
	 * @param int $emailLinkId The email link row id.
	 *
	 * @return array{objectUuid: string|null, registerId: int|null} The parent's uuid and register id, as stored.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the id does not resolve.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function parentOf(int $emailLinkId): array;
}//end interface
