<?php

/**
 * ContactLinkPartiesInterface: one role of ContactLinkMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\ContactLink
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ContactLink;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectPartyLinksInterface;

/**
 * Parties: the links of one party, the parties of an object, its primary party, and the links an operation recorded.
 *
 * A role of {@see \OCA\OpenRegister\Db\ContactLinkMapperInterface}, which extends it.
 */
interface ContactLinkPartiesInterface extends ObjectPartyLinksInterface {

	/**
	 * Every link that names a party, newest first.
	 *
	 * This is the read behind "an indicator reaches every case of that
	 * party": the objects are found from the party's side, so setting an
	 * indicator writes the party and nothing else.
	 *
	 * @param string $partyUuid The party object's uuid.
	 *
	 * @return ContactLink[] The links.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-an-indicator-on-a-party-declares-its-effect-and-is-honoured-req-prm-003
	 */
	public function findByPartyUuid(string $partyUuid): array;

	/**
	 * Every party link on an object, oldest first.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return array<int, \OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface> The links naming a party.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	#[\Override]
	public function findPartiesForObject(string $objectUuid): array;

	/**
	 * The link marking the party the object is filed against, or null.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return ContactLink|null The primary party's link.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
	 */
	public function findPrimaryParty(string $objectUuid): ?ContactLink;

	/**
	 * Every link whose metadata records that a merge operation moved it.
	 *
	 * The memo lives on the row the merge changed, so reversing a merge is a
	 * read of the rows themselves rather than surgery on the merge snapshot.
	 * The LIKE narrows; the caller decodes the memo and decides, so a row
	 * whose metadata merely contains the id as text is never acted on.
	 *
	 * @param string $operationId The merge operation's uuid.
	 *
	 * @return ContactLink[] The candidate links.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function findByOperationMemo(string $operationId): array;
}//end interface
