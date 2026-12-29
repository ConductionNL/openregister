<?php

/**
 * InjectableSecretRead — what an admitted caller gets back from an inject-only credential.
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
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The secret or the fields of a credential whose caller already passed the broker's
 * access and allowed-app guards. A proxy credential, a token set and a client secret
 * answer null or are refused; an outside-vault connection is refused.
 *
 * The broker runs Guards 1 and 2 before it calls this class, so an app they refuse
 * never makes it contact an outside vault or mint a GitHub App token.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OutsideCustody::isOutside, a pure read of the custody field.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class InjectableSecretRead {

	/**
	 * The secret and field reads of the configured store.
	 *
	 * @var CredentialSecretReader
	 */
	private readonly CredentialSecretReader $secrets;

	/**
	 * Constructor.
	 *
	 * @param CredentialSources  $sources  The store and the object service.
	 * @param CredentialOutbound $outbound The token minters and the logger.
	 */
	public function __construct(
		private readonly CredentialSources $sources,
		private readonly CredentialOutbound $outbound,
	) {
		$this->secrets = new CredentialSecretReader(sources: $sources, outbound: $outbound);
	}//end __construct()

	/**
	 * The stored secret of an admitted credential, or null when its provider keeps it inside OpenRegister.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 * @param CredentialKind       $kind         The kind of the credential's provider.
	 *
	 * @return string|null The raw secret for an inject-only credential, or null for a proxy credential or a token set.
	 *
	 * @throws CredentialAccessDeniedException When the provider is unknown or an inject-only credential has no stored secret.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-token-set-is-never-resolved-app-side
	 */
	public function secret(array $data, string $credentialId, CredentialKind $kind): ?string {
		// Only inject-only credentials may be resolved app-side; a proxy credential's secret
		// stays inside OR — signal that with null so the caller routes to request() instead.
		if ($this->staysInCustody(kind: $kind, credentialId: $credentialId) === true
			|| $kind->injectOnly === false
		) {
			return null;
		}

		// Both guards ran in resolveInjectableFor() before this point, so an app
		// they refuse never makes the broker contact an outside vault.
		$secret = $this->requiredStoredSecret(data: $data, credentialId: $credentialId);
		if ($kind->kind === CredentialKind::GITHUB_APP) {
			return $this->installationToken(document: $secret, credentialId: $credentialId);
		}

		return $secret;
	}//end secret()

	/**
	 * Every field of an admitted inject-only credential, each with its sensitivity; see
	 * CredentialBrokerService::resolveInjectableFields() for the contract.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 * @param CredentialKind       $kind         The kind of the credential's provider.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields by name, or null for a proxy credential.
	 *
	 * @throws CredentialAccessDeniedException When the provider refuses app-side reads or nothing is stored.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function fields(array $data, string $credentialId, CredentialKind $kind): ?array {
		if ($this->answersOneField(data: $data, kind: $kind) === true) {
			$secret = $this->secret(data: $data, credentialId: $credentialId, kind: $kind);
			if ($secret === null) {
				return null;
			}

			return [CredentialFieldReader::FIELD_KEY => ['value' => $secret, 'secret' => true]];
		}

		return $this->storedFields(data: $data, credentialId: $credentialId, kind: $kind);
	}//end fields()

	/**
	 * The named fields of an inject-only credential whose store holds several values.
	 *
	 * @param array<string, mixed> $data         The credential's data.
	 * @param string               $credentialId The credential id, for the refusal.
	 * @param CredentialKind       $kind         The kind of the credential's provider.
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields, or null for a credential that never resolves app-side.
	 *
	 * @throws CredentialAccessDeniedException When the connection is an outside vault or nothing is stored.
	 */
	private function storedFields(array $data, string $credentialId, CredentialKind $kind): ?array {
		// The same routing as secret(), without reading the single value twice.
		if ($kind->kind === CredentialKind::OUTSIDE_VAULT) {
			$this->deny(reason: 'an outside-vault connection is never resolved app-side', credentialId: $credentialId);
		}

		if ($kind->readsStoredFields() === false) {
			return null;
		}

		// AnswersOneField() answered false, so the store reads fields.
		return $this->requiredFields(credentialId: $credentialId, data: $data);
	}//end storedFields()

	/**
	 * Whether a credential answers the single `key` field: a single-value store, an outside
	 * credential, or a GitHub App credential (which answers its minted token, never the key document).
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param CredentialKind       $kind The kind of the credential's provider.
	 *
	 * @return bool
	 */
	private function answersOneField(array $data, CredentialKind $kind): bool {
		if ($this->sources->credentialStore instanceof CredentialFieldReader === false || OutsideCustody::isOutside(data: $data) === true) {
			return true;
		}

		return $kind->kind === CredentialKind::GITHUB_APP;
	}//end answersOneField()

	/**
	 * The stored fields of an inject-only credential, refusing when none are stored.
	 *
	 * @param string               $credentialId The credential id.
	 * @param array<string, mixed> $data         The credential's data.
	 *
	 * @return array<string, array{value: string, secret: bool}> The fields.
	 *
	 * @throws CredentialAccessDeniedException When nothing is stored.
	 */
	private function requiredFields(string $credentialId, array $data): array {
		$fields = $this->secrets->fieldsOf(credentialId: $credentialId, data: $data);
		if ($fields === null || $fields === []) {
			$this->deny(reason: 'no secret stored for inject-only credential', credentialId: $credentialId);
		}

		return $fields;
	}//end requiredFields()

	/**
	 * The stored secret of an inject-only credential, which must have one.
	 *
	 * @param array<string, mixed> $data         The admitted credential's data.
	 * @param string               $credentialId The `credential` object UUID.
	 *
	 * @return string The stored secret.
	 *
	 * @throws CredentialAccessDeniedException When no secret is stored.
	 */
	private function requiredStoredSecret(array $data, string $credentialId): string {
		$secret = $this->secrets->storedSecret(data: $data, credentialId: $credentialId);
		if ($secret === null) {
			$this->deny(reason: 'no secret stored for inject-only credential', credentialId: $credentialId);
		}

		return (string)$secret;
	}//end requiredStoredSecret()

	/**
	 * Whether a credential of this kind keeps its secret in the broker's custody, refusing an outside-vault one.
	 *
	 * An OAuth2 token set is NEVER offered app-side, and the check deliberately runs BEFORE
	 * the inject-only one rather than resting on it. A token set's whole point is that the
	 * refresh token — a long-lived credential the owner cannot revoke piecemeal — stays in
	 * custody, and ADR-064 decision #8 says so; handing the stored document to an app would
	 * give it exactly that, plus a JSON blob where it expected a bearer token. Resting on
	 * `inject_only` being false would make the guarantee an accident of how a catalogue entry
	 * happens to be written, so a future entry that set both flags would silently start
	 * leaking. Both paths then refuse such an entry, which is the right answer for a catalogue
	 * that contradicts itself. A client secret is the same kind of long-lived custody secret:
	 * only the token it is exchanged for ever leaves the broker, and only inside a proxied call.
	 *
	 * @param string $kind         The provider's credential kind.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return bool True when the secret stays inside OpenRegister (the caller answers null).
	 *
	 * @throws CredentialAccessDeniedException When the kind is an outside-vault connection.
	 */
	private function staysInCustody(CredentialKind $kind, string $credentialId): bool {
		if ($kind->staysInside() === true) {
			$this->outbound->logger->warning(
				'[CredentialBroker] resolveInjectable refused for the ' . $kind->kind . ' kind: ' . $credentialId
			);

			return true;
		}

		if ($kind->kind === CredentialKind::OUTSIDE_VAULT) {
			$this->deny(reason: 'an outside-vault connection is never resolved app-side', credentialId: $credentialId);
		}

		return false;
	}//end staysInCustody()

	/**
	 * A one-hour installation token for a stored GitHub App key document, which itself stays in custody.
	 *
	 * @param string $document     The stored App key document.
	 * @param string $credentialId The `credential` object UUID.
	 *
	 * @return string The installation token.
	 *
	 * @throws CredentialAccessDeniedException When GitHub App token minting is unavailable.
	 */
	private function installationToken(#[\SensitiveParameter] string $document, string $credentialId): string {
		$minter = $this->outbound->tokens->githubAppTokens;
		if ($minter === null) {
			$this->deny(reason: 'GitHub App token minting is unavailable', credentialId: $credentialId);
		}

		return $minter->tokenFor(document: $document, credentialId: $credentialId);
	}//end installationToken()

	/**
	 * Log a secret-free reason and throw the static access-denied exception, as the broker does.
	 *
	 * @param string $reason       The real, secret-free reason (server-side only).
	 * @param string $credentialId The credential UUID (for correlation), or empty.
	 *
	 * @return never
	 *
	 * @throws CredentialAccessDeniedException Always.
	 */
	private function deny(string $reason, string $credentialId): never {
		$this->outbound->logger->warning(
			'[CredentialBrokerService] request denied: ' . $reason,
			['credential' => $credentialId]
		);
		throw new CredentialAccessDeniedException(message: 'Request not permitted');
	}//end deny()
}//end class
