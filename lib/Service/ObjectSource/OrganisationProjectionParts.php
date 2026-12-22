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

use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;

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
	 * Build the collaborators from the provider's dependencies.
	 *
	 * @param OrganisationMapperInterface  $organisationMapper  The organisation mapper.
	 * @param OrganisationActingUser       $actingUser          The acting user's session and groups.
	 * @param LoggerInterface              $logger              Logger.
	 * @param OrganisationServiceInterface $organisationService The organisation lifecycle.
	 * @param OrganisationPublication|null $publication         Which organisations the apps publish.
	 * @param array<int, string>           $projected           The properties the projection exposes.
	 *
	 * @return void
	 */
	public function __construct(
		OrganisationMapperInterface $organisationMapper,
		OrganisationActingUser $actingUser,
		LoggerInterface $logger,
		OrganisationServiceInterface $organisationService,
		?OrganisationPublication $publication,
		array $projected,
	) {
		$this->access = new OrganisationSourceAccess(
			actingUser: $actingUser,
			organisationService: $organisationService,
			logger: $logger,
			publication: $publication
		);
		$this->writes = new OrganisationWrites(
			organisationMapper: $organisationMapper,
			actingUser: $actingUser,
			logger: $logger,
			organisationService: $organisationService,
			access: $this->access,
			projected: $projected
		);
		$this->listing = new OrganisationListing(
			organisationMapper: $organisationMapper,
			actingUser: $actingUser,
			logger: $logger,
			publication: $publication
		);
	}//end __construct()
}//end class
