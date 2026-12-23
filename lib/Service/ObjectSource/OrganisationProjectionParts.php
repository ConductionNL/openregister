<?php

/**
 * OrganisationProjectionParts — the access check, the listing and the writes
 * the `nc-organisation` projection is built from.
 *
 * Split out of {@see OrganisationObjectSourceProvider} to keep that class under
 * the coupling limit; behaviour is unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

/**
 * Builds and holds the collaborators of {@see OrganisationObjectSourceProvider}.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
 */
class OrganisationProjectionParts {

	/**
	 * Whether the acting user may read or administer an organisation.
	 *
	 * @var OrganisationSourceAccess
	 */
	public readonly OrganisationSourceAccess $access;

	/**
	 * Which organisations the acting user sees, and how a search narrows them.
	 *
	 * @var OrganisationListing
	 */
	public readonly OrganisationListing $listing;

	/**
	 * Creates and updates organisations through the lifecycle.
	 *
	 * @var OrganisationWrites
	 */
	public readonly OrganisationWrites $writes;

	/**
	 * Build the collaborators from the projection's services.
	 *
	 * @param OrganisationSourceContext $context The mapper, acting user, logger, lifecycle and publication.
	 *
	 * @return void
	 */
	public function __construct(OrganisationSourceContext $context) {
		$this->access = new OrganisationSourceAccess(
			actingUser: $context->actingUser,
			organisationService: $context->organisationService,
			logger: $context->logger,
			publication: $context->publication
		);
		$this->writes  = new OrganisationWrites(context: $context, access: $this->access);
		$this->listing = new OrganisationListing(context: $context);
	}//end __construct()
}//end class
