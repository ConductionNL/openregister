<?php

/**
 * CredentialKind — what a catalogue provider entry says about where its credential's secret may go.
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
 * The kind and the inject-only flag of one resolved provider entry, and the routing rules that follow from them.
 *
 * The catalogue declares the kind, never the credential object
 * (credential-oauth2-token-set). An unknown or missing kind is the pre-existing
 * opaque secret.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OutsideCustody::isOutside, a pure read of the custody field.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialKind {

	/**
	 * The pre-existing credential kind: one opaque string in one header.
	 *
	 * @var string
	 */
	public const SECRET = 'secret';

	/**
	 * The credential kind whose stored secret is a whole OAuth2 token set.
	 *
	 * @var string
	 */
	public const OAUTH2_SET = 'oauth2-token-set';

	/**
	 * The credential kind whose stored secret is an OAuth2 client secret, exchanged for an
	 * access token (client_credentials grant) before every call that has no valid cached token.
	 *
	 * @var string
	 */
	public const CLIENT_CREDENTIALS = 'client-credentials';

	/**
	 * Credential kind: the login of an outside vault. Never proxied, never resolved app-side.
	 *
	 * @var string
	 */
	public const OUTSIDE_VAULT = OutsideCustody::KIND;

	/**
	 * Credential kind: a GitHub App key that resolves to a one-hour installation token (openregister#2281).
	 *
	 * @var string
	 */
	public const GITHUB_APP = GitHubAppInstallationTokens::KIND;

	/**
	 * The provider's kind, one of the constants above.
	 *
	 * @var string
	 */
	public readonly string $kind;

	/**
	 * Whether the provider is flagged `inject_only` (app-side injection, never proxied).
	 *
	 * @var boolean
	 */
	public readonly bool $injectOnly;

	/**
	 * Read the kind and the inject-only flag of a resolved provider entry.
	 *
	 * @param array<string, mixed> $provider The catalogue provider entry.
	 */
	public function __construct(array $provider) {
		$kind = trim((string)($provider['kind'] ?? ''));
		$known = [self::OAUTH2_SET, self::OUTSIDE_VAULT, self::GITHUB_APP, self::CLIENT_CREDENTIALS];

		if (in_array($kind, $known, true) === false) {
			$kind = self::SECRET;
		}

		$this->kind       = $kind;
		$this->injectOnly = ($provider['inject_only'] ?? false) === true;
	}//end __construct()

	/**
	 * Whether a credential's secret is held in an outside vault rather than here.
	 *
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return bool True when the credential's custody field says outside.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public static function heldOutside(array $data): bool {
		return OutsideCustody::isOutside(data: $data);
	}//end heldOutside()

	/**
	 * Whether the stored secret is a long-lived grant only the broker may use: a token set's
	 * refresh token, or a client secret. Neither is ever resolved app-side.
	 *
	 * @return bool True for `oauth2-token-set` and `client-credentials`.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-client-credentials-provider-exchanges-its-secret-for-a-token-before-the-call
	 */
	public function staysInside(): bool {
		return $this->kind === self::OAUTH2_SET || $this->kind === self::CLIENT_CREDENTIALS;
	}//end staysInside()

	/**
	 * Whether an inject-only credential's store answers named fields rather than one value.
	 *
	 * @return bool True for an inject-only provider whose secret does not stay inside.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function readsStoredFields(): bool {
		return $this->staysInside() === false && $this->injectOnly === true;
	}//end readsStoredFields()

	/**
	 * Whether the credential is a plain inject-only secret, the only kind rewritten in place.
	 *
	 * @return bool False for a proxy credential, a custody secret, an outside-vault login and a GitHub App key.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-rewrites-an-inject-only-secret-in-place
	 */
	public function isPlainInjectOnly(): bool {
		return $this->injectOnly === true
			&& in_array($this->kind, [self::OUTSIDE_VAULT, self::GITHUB_APP], true) === false
			&& $this->staysInside() === false;
	}//end isPlainInjectOnly()

	/**
	 * Whether the credential is inject-only and its secret is held here, neither in an outside vault nor in custody.
	 *
	 * @param array<string, mixed> $data The admitted credential's data.
	 *
	 * @return bool True when an app may have the credential's fields updated.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-an-allowed-app-updates-fields-of-a-json-document-credential-atomically
	 */
	public function isHeldHereInjectOnly(array $data): bool {
		return $this->injectOnly === true
			&& $this->kind !== self::OUTSIDE_VAULT && self::heldOutside(data: $data) === false
			&& $this->staysInside() === false;
	}//end isHeldHereInjectOnly()
}//end class
