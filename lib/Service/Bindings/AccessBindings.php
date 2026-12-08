<?php

/**
 * The contract bindings of access control.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bindings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Bindings;

use OCA\OpenRegister\Kernel\Contracts\ConsumerCredentialCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ConsumerGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRoleOccupantsInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\Consumer\ConsumerGrantListing;
use OCA\OpenRegister\Service\ContactLinkRoleOccupants;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHost;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCA\OpenRegister\Service\SearchedPartyRelationshipRecords;

/**
 * Contract => service map for access control.
 *
 * ContractBindings::BINDINGS spreads this map, so an entry here is registered
 * as an alias exactly like an entry written in ContractBindings itself. It
 * exists so that lanes adding bindings for different areas edit different
 * files.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AccessBindings {

	/**
	 * Contract => the service that implements it.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		OAuth2InstanceHostInterface::class => OAuth2InstanceHost::class,
		ConsumerGrantsInterface::class => ConsumerGrantListing::class,
		ConsumerCredentialCheckInterface::class => AuthorizationService::class,
		ObjectRoleOccupantsInterface::class => ContactLinkRoleOccupants::class,
		PartyRelationshipRecordsInterface::class => SearchedPartyRelationshipRecords::class,
	];
}//end class
