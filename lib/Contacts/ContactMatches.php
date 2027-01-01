<?php

/**
 * OpenRegister ContactMatches
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contacts
 * @package  OCA\OpenRegister\Contacts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contacts;

use OCA\OpenRegister\Kernel\Contracts\ContactDetails;

/**
 * Who a contact is and the OpenRegister entities it matched.
 *
 * Built by ContactsMenuProvider and never handed out of it (ADR-011 Rule 3).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class ContactMatches {

	/**
	 * Constructor.
	 *
	 * @param ContactDetails $contact The contact's email, name and organisation.
	 * @param array          $matches The OpenRegister entities the contact matched.
	 *
	 * @return void
	 */
	public function __construct(
		public ContactDetails $contact,
		public array $matches,
	) {
	}//end __construct()
}//end class
