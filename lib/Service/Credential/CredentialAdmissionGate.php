<?php

/**
 * Guard 1 of the credential broker, built for one session user and asked by plain values.
 *
 * Wraps CredentialAdmission with the share admission and the credential lookup it needs, so
 * the broker asks "is this credential admitted for this acting user" without knowing how
 * the admission is put together. The decisions are CredentialAdmission's, unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * Guard 1 (access) of the credential broker for one session user.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
 */
final class CredentialAdmissionGate {

	/**
	 * The organisation (membership-scoped) credential scope.
	 *
	 * @var string
	 */
	public const SCOPE_ORGANISATION = CredentialAdmission::SCOPE_ORGANISATION;

	/**
	 * The admission this gate asks.
	 *
	 * @var CredentialAdmission
	 */
	private readonly CredentialAdmission $admission;

	/**
	 * Constructor.
	 *
	 * @param CredentialPrincipals              $principals      The session, organisation, group and user lookups.
	 * @param IUser|null                        $sessionUser     The session user the guards see; null for none.
	 * @param CredentialSources                 $sources         Where the credential metadata is read.
	 * @param LoggerInterface                   $logger          Where a denial is logged.
	 * @param SharePrincipalsInterface|null     $sharePrincipals Reads a credential's share list; null admits no share.
	 * @param ObjectGrantResolverInterface|null $objectGrants    Per-object grant resolver.
	 *
	 * @return void
	 */
	public function __construct(
		CredentialPrincipals $principals,
		?IUser $sessionUser,
		CredentialSources $sources,
		LoggerInterface $logger,
		?SharePrincipalsInterface $sharePrincipals = null,
		?ObjectGrantResolverInterface $objectGrants = null,
	) {
		$shares = new CredentialShareAdmission(
			principals: $principals,
			sessionUser: $sessionUser,
			sharePrincipals: $sharePrincipals,
			objectGrants: $objectGrants,
		);
		$lookup = new CredentialLookup(objectService: $sources->objectService, logger: $logger);

		$this->admission = new CredentialAdmission(lookup: $lookup, shares: $shares);
	}//end __construct()

	/**
	 * The credential, when the caller is admitted to it.
	 *
	 * @param string      $credentialId         The credential uuid.
	 * @param string|null $actingUserId         The user asserted by sessionless in-process callers.
	 * @param string|null $actingOrganisationId The organisation asserted by trusted in-process callers.
	 *
	 * @return ObjectEntity The admitted credential.
	 *
	 * @throws CredentialAccessDeniedException When the caller is not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
	 */
	public function admitted(string $credentialId, ?string $actingUserId, ?string $actingOrganisationId = null): ObjectEntity {
		return $this->admission->loadAdmittedCredential(
			ask: new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $actingUserId, actingOrganisationId: $actingOrganisationId)
		);
	}//end admitted()

	/**
	 * The uuid a credential reference stands for, for this acting user.
	 *
	 * @param string      $credentialId         The uuid or the name of the credential.
	 * @param string|null $actingUserId         The user asserted by sessionless in-process callers.
	 * @param string|null $actingOrganisationId The organisation asserted by trusted in-process callers.
	 *
	 * @return string The uuid, or the reference unchanged when no admitted credential has that name.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-organisation-broker-guard
	 */
	public function uuid(string $credentialId, ?string $actingUserId, ?string $actingOrganisationId = null): string {
		return $this->admission->credentialUuid(
			ask: new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $actingUserId, actingOrganisationId: $actingOrganisationId)
		);
	}//end uuid()

	/**
	 * The scope a credential's data names.
	 *
	 * @param array<string, mixed> $data The credential's data.
	 *
	 * @return string The scope.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-scope
	 */
	public function scopeOf(array $data): string {
		return $this->admission::scopeOf(data: $data);
	}//end scopeOf()
}//end class
