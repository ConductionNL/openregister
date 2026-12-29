<?php
/**
 * PartyLinkRecordInterface: a contact link row as the party services read and change it.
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

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;

/**
 * The party services (Processes) write party links through this contract instead of
 * naming the Integrations entity \OCA\OpenRegister\Db\ContactLink, which implements it.
 * The column accessors are served by Nextcloud's Entity::__call, so they are listed as
 * tags; the getters the read view already lists are inherited from ContactLinkInterface.
 *
 * @method string|null getPartyKind()
 * @method bool|null getPrimaryParty()
 * @method string|null getNote()
 * @method void setObjectUuid(string $objectUuid)
 * @method void setRegisterId(int $registerId)
 * @method void setSchemaId(?int $schemaId)
 * @method void setContactUid(string $contactUid)
 * @method void setDisplayName(?string $displayName)
 * @method void setEmail(?string $email)
 * @method void setRole(?string $role)
 * @method void setMetadata(?string $metadata)
 * @method void setLinkedBy(string $linkedBy)
 * @method void setLinkedAt(DateTime $linkedAt)
 * @method void setValidFrom(?DateTime $validFrom)
 * @method void setValidUntil(?DateTime $validUntil)
 * @method void setNote(?string $note)
 * @method void setPartyUuid(?string $partyUuid)
 * @method void setPartyKind(?string $partyKind)
 * @method void setPrimaryParty(?bool $primaryParty)
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
interface PartyLinkRecordInterface extends ContactLinkInterface {

	/**
	 * The prefix of the contact uid a party link is stored under: `party:<uuid>`.
	 */
	public const PARTY_UID_PREFIX = 'party:';
}//end interface
