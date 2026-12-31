<?php

/**
 * InjectableAdmission — Guards 1 and 2 for the broker's inject-only paths.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Admits an inject-only request: the credential reference becomes its uuid, Guard 1
 * admits the caller to the credential, and Guard 2 checks the calling app. Every
 * inject-only path of the broker starts with exactly these three steps, in this order.
 *
 * The broker builds one per call, with the admission bound to the session user the
 * guards may see for that call.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class InjectableAdmission {

	/**
	 * Constructor.
	 *
	 * @param CredentialAdmission     $admission The access guard, bound to the session user of this call.
	 * @param CredentialProviderGuard $providers The allowed-app guard.
	 */
	public function __construct(
		private readonly CredentialAdmission $admission,
		private readonly CredentialProviderGuard $providers,
	) {
	}//end __construct()

	/**
	 * The request with its credential named by uuid, the same request when it already was.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 *
	 * @return InjectableSecretRequest The request by uuid.
	 *
	 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
	 */
	public function byUuid(InjectableSecretRequest $request): InjectableSecretRequest {
		$uuid = $this->admission->credentialUuid(ask: self::askOf(request: $request));
		if ($uuid === $request->credentialId) {
			return $request;
		}

		return new InjectableSecretRequest(
			credentialId: $uuid,
			appId: $request->appId,
			actingUserId: $request->actingUserId,
			actingOrganisationId: $request->actingOrganisationId
		);
	}//end byUuid()

	/**
	 * The admitted credential of a request by uuid, after Guards 1 and 2.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid.
	 *
	 * @return ObjectEntity The admitted credential.
	 *
	 * @throws CredentialAccessDeniedException When the caller or the calling app is not admitted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function admitted(InjectableSecretRequest $request): ObjectEntity {
		$credential = $this->admission->loadAdmittedCredential(ask: self::askOf(request: $request));
		$this->providers->assertAppAllowed(data: $credential->jsonSerialize(), appId: $request->appId, credentialId: $request->credentialId);

		return $credential;
	}//end admitted()

	/**
	 * The admission question a request asks.
	 *
	 * @param InjectableSecretRequest $request The request.
	 *
	 * @return CredentialAdmissionRequest The question for Guard 1.
	 */
	private static function askOf(InjectableSecretRequest $request): CredentialAdmissionRequest {
		return new CredentialAdmissionRequest(
			credentialId: $request->credentialId,
			actingUserId: $request->actingUserId,
			actingOrganisationId: $request->actingOrganisationId
		);
	}//end askOf()
}//end class
