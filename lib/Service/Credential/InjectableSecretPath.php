<?php

/**
 * InjectableSecretPath — the broker's inject-only paths behind Guards 1 and 2.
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


/**
 * Reads, rewrites, updates and matches an inject-only secret for an admitted caller.
 *
 * Every path admits the request first (the reference becomes its uuid, Guard 1
 * admits the caller, Guard 2 the calling app) and only then touches the secret.
 * The broker builds one per call, with the admission bound to the session user
 * the guards may see for that call, and keeps the public contract.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class InjectableSecretPath {

	/**
	 * Constructor.
	 *
	 * @param CredentialAdmission     $admission   The access guard, bound to the session user of this call.
	 * @param CredentialProviderGuard $providers   The allowed-app guard and the provider's kind.
	 * @param CredentialSecretReader  $secrets     Reads a credential's stored secret.
	 * @param InjectableSecretStore   $store       Reads and writes an inject-only secret or its fields.
	 */
	public function __construct(
		private readonly CredentialAdmission $admission,
		private readonly CredentialProviderGuard $providers,
		private readonly CredentialSecretReader $secrets,
		private readonly InjectableSecretStore $store,
	) {
	}//end __construct()

	/**
	 * The raw secret of an inject-only credential, or null for a proxy credential.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 *
	 * @return string|null The raw secret, or null when the credential is a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails, or an inject-only credential has no stored secret.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	public function secret(InjectableSecretRequest $request): ?string {
		return $this->store->reads->secret(credential: $this->admittedCredential(request: $request));
	}//end secret()

	/**
	 * The admitted credential a read of an inject-only secret or its fields works on.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 *
	 * @return AdmittedCredential The credential's data, its uuid and its provider kind.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	private function admittedCredential(InjectableSecretRequest $request): AdmittedCredential {
		[$request, $data] = $this->admitted(request: $request);

		return new AdmittedCredential(
			data: $data,
			credentialId: $request->credentialId,
			kind: $this->providers->kindOf(data: $data, credentialId: $request->credentialId)
		);
	}//end admittedCredential()

	/**
	 * Rewrites a plain inject-only secret in place.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 * @param string                  $secret  The new secret.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses, the credential is not a plain inject-only secret, or the write is refused.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function rewrite(InjectableSecretRequest $request, #[\SensitiveParameter] string $secret): void {
		[$request, $data, $uuid] = $this->admitted(request: $request);

		$this->store->writes->rewrite(
			slot: $this->store->writes->slotOf(uuid: $uuid, data: $data),
			secret: $secret,
			plain: $this->providers->kindOf(data: $data, credentialId: $request->credentialId)->isPlainInjectOnly(),
			appId: $request->appId
		);
	}//end rewrite()

	/**
	 * Updates fields of a JSON document credential atomically, audited.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 * @param CredentialFieldChanges  $changes The fields to set and remove.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialFieldConflictException When another write holds the lock or the document changed since it was read.
	 * @throws CredentialAccessDeniedException  When a guard refuses or the credential does not hold a JSON object.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function updateFields(InjectableSecretRequest $request, CredentialFieldChanges $changes): string {
		return $this->store->writes->audited(
			request: $request,
			changes: $changes,
			update: fn (): string => $this->applyFieldChanges(request: $request, changes: $changes)
		);
	}//end updateFields()

	/**
	 * The fields of an inject-only credential, or null for a proxy credential.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields by name, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails, or an inject-only credential has nothing stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function fields(InjectableSecretRequest $request): ?array {
		return $this->store->reads->fields(credential: $this->admittedCredential(request: $request));
	}//end fields()

	/**
	 * Whether a candidate matches the stored inject-only secret, the secret never leaving.
	 *
	 * The caller has already refused an empty acting identity.
	 *
	 * @param string   $credentialId The credential, by uuid or by name.
	 * @param string   $appId        The calling app.
	 * @param string   $actingUserId The identity the check acts as, never empty.
	 * @param callable $matches      Gets the stored secret, answers whether it matches.
	 *
	 * @return string `valid`, `invalid` or `refused: not an inject-only credential`.
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public function match(string $credentialId, string $appId, string $actingUserId, callable $matches): string {
		$ask          = new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $actingUserId);
		$credentialId = $this->admission->credentialUuid(ask: $ask);
		$credential   = $this->admission->loadAdmittedCredential(
			ask: new CredentialAdmissionRequest(credentialId: $credentialId, actingUserId: $actingUserId)
		);
		$data         = $credential->jsonSerialize();
		$this->providers->assertAppAllowed(data: $data, appId: $appId, credentialId: $credentialId);

		return $this->verdict(data: $data, credentialId: $credentialId, matches: $matches);
	}//end match()

	/**
	 * The verdict on a candidate for an admitted credential: refused, valid or invalid.
	 *
	 * @param array<string, mixed> $data         The admitted credential's document.
	 * @param string               $credentialId The credential's uuid.
	 * @param callable             $matches      Gets the stored secret, answers whether it matches.
	 *
	 * @return string `valid`, `invalid` or `refused: not an inject-only credential`.
	 */
	private function verdict(array $data, string $credentialId, callable $matches): string {
		if ($this->providers->kindOf(data: $data, credentialId: $credentialId)->readsStoredFields() === false) {
			return 'refused: not an inject-only credential';
		}

		$stored = $this->secrets->storedSecret(data: $data, credentialId: $credentialId);
		if ($stored !== null && $matches($stored) === true) {
			return 'valid';
		}

		return 'invalid';
	}//end verdict()

	/**
	 * Applies field changes to an admitted credential's document.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 * @param CredentialFieldChanges  $changes The fields to set and remove.
	 *
	 * @return string The version of the new document.
	 *
	 * @throws CredentialAccessDeniedException When a guard refuses, or the write does.
	 */
	private function applyFieldChanges(InjectableSecretRequest $request, CredentialFieldChanges $changes): string {
		[$request, $data, $uuid] = $this->admitted(request: $request);

		return $this->store->writes->updateFields(
			slot: $this->store->writes->slotOf(uuid: $uuid, data: $data),
			changes: $changes,
			heldHere: $this->providers->kindOf(data: $data, credentialId: $request->credentialId)->isHeldHereInjectOnly(data: $data),
			read: fn (): ?string => $this->secrets->secretOf(credentialId: $uuid, data: $data)
		);
	}//end applyFieldChanges()

	/**
	 * Admits a request: by uuid, then Guards 1 and 2.
	 *
	 * @param InjectableSecretRequest $request The request, its credential named by uuid or by name.
	 *
	 * @return array{0: InjectableSecretRequest, 1: array<string, mixed>, 2: string} The request by uuid, the credential's data and its uuid.
	 *
	 * @throws CredentialAccessDeniedException When Guard 1 or 2 fails.
	 */
	private function admitted(InjectableSecretRequest $request): array {
		$gate       = new InjectableAdmission(admission: $this->admission, providers: $this->providers);
		$request    = $gate->byUuid(request: $request);
		$credential = $gate->admitted(request: $request);

		return [$request, $credential->jsonSerialize(), (string) $credential->getUuid()];
	}//end admitted()
}//end class
