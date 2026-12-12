<?php
/**
 * PersonLinkEventsInterface: announces that a person was linked to, or unlinked from, an object.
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

use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;
use OCP\AppFramework\Db\Entity;

/**
 * The person-link events, as the party roles of an object raise them.
 *
 * The party role service (Processes) links and unlinks parties; Integrations
 * keeps the person links, owns their events and binds its announcer in its own
 * wiring.
 *
 * @spec openspec/specs/people-on-objects/spec.md#requirement-link-changes-are-events
 */
interface PersonLinkEventsInterface {

	/**
	 * A person was linked to an object.
	 *
	 * @param ContactLinkInterface&Entity $link The link as stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-link-changes-are-events
	 */
	public function linked(ContactLinkInterface $link): void;

	/**
	 * A person's link was removed.
	 *
	 * @param ContactLinkInterface&Entity $link The link as it was.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/people-on-objects/spec.md#requirement-link-changes-are-events
	 */
	public function unlinked(ContactLinkInterface $link): void;
}//end interface
