<?php

/**
 * The organisation's trust rules for shared configuration bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IAppConfig;
use RuntimeException;
use UnexpectedValueException;

/**
 * Decides which sources and publishers an organisation trusts, and stores that trust.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigTrust {

	/**
	 * The app its config lives under.
	 */
	private const APP_ID = 'openregister';

	/**
	 * App-config key holding the org's comma-separated source allowlist.
	 */
	private const ALLOWLIST_KEY = 'federated_config_source_allowlist';

	/**
	 * App-config key: `true` lets a bundle in that no trusted key vouches for,
	 * while the trusted-keys list is empty. Only an administrator can set it.
	 */
	private const ALLOW_UNVERIFIED_KEY = 'federated_config_allow_unverified_bundles';

	/**
	 * Trust-configuration fields → their app-config keys (for the governance API).
	 *
	 * @var array<string, string>
	 */
	private const TRUST_KEYS = [
		'sourceAllowlist' => 'federated_config_source_allowlist',
		'trustedKeys' => 'federated_config_trusted_keys',
		'publishGroups' => 'federated_config_publish_groups',
		'installGroups' => 'federated_config_install_groups',
		'allowUnverifiedBundles' => self::ALLOW_UNVERIFIED_KEY,
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig The org settings store.
	 * @param BundleSigner $signer    Verifies the signature on a bundle.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly BundleSigner $signer,
	) {
	}//end __construct()

	/**
	 * Refuse a bundle from a source outside the org's allowlist.
	 *
	 * @param string $source Where the bundle came from (a repo/source id).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the source is not allowlisted.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function assertSourceAllowed(string $source): void {
		if ($this->isSourceAllowed(source: $source) === false) {
			throw new RuntimeException(sprintf('Source "%s" is not on this organisation\'s allowlist.', $source));
		}
	}//end assertSourceAllowed()

	/**
	 * Refuse a bundle whose provenance does not hold.
	 *
	 * Provenance: a tampered signature is always refused. Anyone can sign with
	 * a key of their own, so a bundle counts as verified only against a
	 * non-empty trusted-keys allowlist; without one, an administrator has to
	 * allow unverified bundles explicitly.
	 *
	 * @param array $bundle The bundle to install.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the bundle is tampered, untrusted or unverifiable.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function assertBundleVouchedFor(array $bundle): void {
		$this->assertSignatureAccepted(verdict: $this->signer->verify(bundle: $bundle));
		$this->assertVerifiableOrAllowed();
	}//end assertBundleVouchedFor()

	/**
	 * Refuse a tampered signature, then a publisher key nothing trusts.
	 *
	 * @param array<string, mixed> $verdict The signer's verdict on the bundle.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the bundle is tampered or its publisher untrusted.
	 */
	private function assertSignatureAccepted(array $verdict): void {
		if ($verdict['signed'] === true && $verdict['valid'] === false) {
			throw new RuntimeException('Bundle signature is invalid — refusing to install a tampered bundle.');
		}

		if ($verdict['trusted'] === false) {
			throw new RuntimeException('Bundle publisher key is not trusted by this organisation.');
		}
	}//end assertSignatureAccepted()

	/**
	 * Refuse when no trusted-keys allowlist can verify the bundle and an
	 * administrator has not allowed unverified bundles.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the bundle cannot be verified and that is not allowed.
	 */
	private function assertVerifiableOrAllowed(): void {
		if ($this->signer->enforced() === false
			&& $this->appConfig->getValueString(self::APP_ID, self::ALLOW_UNVERIFIED_KEY, '') !== 'true'
		) {
			throw new RuntimeException(
				'This organisation has no trusted publisher keys, so this bundle cannot be verified. '
				.'An administrator can add a trusted key or allow unverified bundles.'
			);
		}
	}//end assertVerifiableOrAllowed()

	/**
	 * The organisation's trust configuration (for a governance UI).
	 *
	 * @return array{sourceAllowlist: string, trustedKeys: string, publishGroups: string, installGroups: string}
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function getTrustConfig(): array {
		$out = [];
		foreach (self::TRUST_KEYS as $field => $key) {
			$out[$field] = $this->appConfig->getValueString(self::APP_ID, $key, '');
		}

		return $out;
	}//end getTrustConfig()

	/**
	 * Set one trust-configuration value (the allowlist, trusted keys, or a group list).
	 *
	 * @param string $field One of `sourceAllowlist|trustedKeys|publishGroups|installGroups|allowUnverifiedBundles`.
	 * @param string $value The new value (comma-separated).
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the field is unknown.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function setTrustValue(string $field, string $value): void {
		if (isset(self::TRUST_KEYS[$field]) === false) {
			throw new UnexpectedValueException(sprintf('Unknown trust setting "%s".', $field));
		}

		$value = trim($value);
		if ($field === 'allowUnverifiedBundles') {
			$value = $this->allowanceValue(value: $value);
		}

		$this->appConfig->setValueString(self::APP_ID, self::TRUST_KEYS[$field], $value);

	}//end setTrustValue()

	/**
	 * The stored form of the unverified-bundle allowance: 'true' or ''.
	 *
	 * A JSON `true` arrives as "1" after the controller's string cast, so
	 * "1" and "true" (any case) both turn it on and anything else turns it off.
	 *
	 * @param string $value The value as sent.
	 *
	 * @return string 'true' when the allowance is on, '' otherwise.
	 */
	private function allowanceValue(string $value): string {
		if (in_array(strtolower($value), ['1', 'true'], true) === true) {
			return 'true';
		}

		return '';
	}//end allowanceValue()

	/**
	 * Add a base64 public key to the trusted-keys allowlist (a convenience over
	 * hand-editing the comma-separated list).
	 *
	 * @param string $publicKey The base64 Ed25519 public key to trust.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function trustPublisherKey(string $publicKey): void {
		$publicKey = trim($publicKey);
		if ($publicKey === '') {
			return;
		}

		$current = array_filter(array_map('trim', explode(',', $this->appConfig->getValueString(self::APP_ID, self::TRUST_KEYS['trustedKeys'], ''))));
		if (in_array($publicKey, $current, true) === false) {
			$current[] = $publicKey;
		}

		$this->appConfig->setValueString(self::APP_ID, self::TRUST_KEYS['trustedKeys'], implode(',', $current));

	}//end trustPublisherKey()

	/**
	 * Whether a source may be installed from.
	 *
	 * An empty allowlist allows nothing: an organisation installs only from the
	 * sources it has listed. An empty source is never allowed.
	 *
	 * @param string $source The source id (a repo, an org).
	 *
	 * @return boolean Whether it is allowed.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function isSourceAllowed(string $source): bool {
		$raw = trim($this->appConfig->getValueString(self::APP_ID, self::ALLOWLIST_KEY, ''));
		if ($raw === '' || $source === '') {
			return false;
		}

		$allow = array_filter(array_map('trim', explode(',', $raw)));
		foreach ($allow as $entry) {
			if (self::entryCovers(entry: $entry, source: $source) === true) {
				return true;
			}
		}

		return false;
	}//end isSourceAllowed()

	/**
	 * Whether an allowlist entry covers a source: an exact match, or a prefix match so an org
	 * entry covers its repos (e.g. `ConductionNL` allows `ConductionNL/anything`).
	 *
	 * @param string $entry  The allowlist entry.
	 * @param string $source The source asked for.
	 *
	 * @return bool True when the entry allows the source.
	 */
	private static function entryCovers(string $entry, string $source): bool {
		return $source === $entry || str_starts_with($source, $entry . '/') === true;
	}//end entryCovers()
}//end class
