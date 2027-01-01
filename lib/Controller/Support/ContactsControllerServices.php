<?php

/**
 * OpenRegister contacts controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Integration\ContactCasesReader;

/**
 * The service bundles of the contacts API.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
final class ContactsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ContactsDomain   $domain   The domain bundle.
	 * @param ContactsPlatform $platform The platform bundle.
	 * @param ContactCasesReader|null $cases The cases panel of one contact.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function __construct(
		public readonly ContactsDomain $domain,
		public readonly ContactsPlatform $platform,
		public readonly ?ContactCasesReader $cases = null,
	) {
	}//end __construct()

	/**
	 * The link actions of the contacts API, built from the bundled services.
	 *
	 * @return ContactLinkActions The link actions.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function links(): ContactLinkActions {
		return new ContactLinkActions(
			contactService: $this->domain->contactService,
			personLinks: $this->platform->personLinks
		);
	}//end links()
}//end class
