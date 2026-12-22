<?php

/**
 * OrganisationSourceContext — the services the `nc-organisation` projection is built from,
 * held together so its collaborators take one argument.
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
 * The mapper, the acting user, the logger and the lifecycle the projection uses.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
 */
class OrganisationSourceContext {

	/**
	 * The organisation mapper.
	 *
	 * @var OrganisationMapperInterface
	 */
	public readonly OrganisationMapperInterface $organisationMapper;

	/**
	 * The acting user's session and groups.
	 *
	 * @var OrganisationActingUser
	 */
	public readonly OrganisationActingUser $actingUser;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * The organisation lifecycle.
	 *
	 * @var OrganisationServiceInterface
	 */
	public readonly OrganisationServiceInterface $organisationService;

	/**
	 * Which organisations the apps publish, when any.
	 *
	 * @var OrganisationPublication|null
	 */
	public readonly ?OrganisationPublication $publication;

	/**
	 * The properties the projection exposes.
	 *
	 * @var array<int, string>
	 */
	public readonly array $projected;

	/**
	 * Hold the services.
	 *
	 * @param array{organisationMapper: OrganisationMapperInterface, actingUser: OrganisationActingUser, logger: LoggerInterface, organisationService: OrganisationServiceInterface, publication: OrganisationPublication|null, projected: array<int, string>} $parts The services, by name.
	 *
	 * @return void
	 */
	public function __construct(array $parts) {
		$this->organisationMapper  = $parts['organisationMapper'];
		$this->actingUser          = $parts['actingUser'];
		$this->logger              = $parts['logger'];
		$this->organisationService = $parts['organisationService'];
		$this->publication         = $parts['publication'];
		$this->projected           = $parts['projected'];
	}//end __construct()
}//end class
