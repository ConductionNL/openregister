<?php

/**
 * OpenRegister CredentialPrincipals
 *
 * Who the broker checks a call against: the session, the organisation and, for shares,
 * groups, users, the share list and per-object grants.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Who the broker checks a call against: the session, the organisation and, for shares,
 * groups, users, the share list and per-object grants.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final readonly class CredentialPrincipals {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IUserSession                      $userSession         Current session (owner guard identity).
	 * @param TenancyInterface                  $organisationService Resolves organisation membership (organisation guard branch).
	 * @param IGroupManager|null                $groupManager        Resolves group principals for the share guard; null admits no group share.
	 * @param IUserManager|null                 $userManager         Resolves the asserted uid's groups on the sessionless path; null means no groups.
	 * @param ObjectGrantResolverInterface|null $objectGrants        Per-object grant resolver for Guard 1d; null admits no grant.
	 * @param SharePrincipalsInterface|null     $sharePrincipals     Reads a credential's share list (Guard 1c); null admits no share.
	 */
	public function __construct(
		public IUserSession $userSession,
		public TenancyInterface $organisationService,
		public ?IGroupManager $groupManager = null,
		public ?IUserManager $userManager = null,
		public ?ObjectGrantResolverInterface $objectGrants = null,
		public ?SharePrincipalsInterface $sharePrincipals = null,
	) {
	}//end __construct()
}//end class
