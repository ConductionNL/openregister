<?php

/**
 * The organisation's trust settings for federated configuration.
 *
 * Which sources may be installed from (an allowlist of owners and repos),
 * which publisher keys are trusted, who may publish or install, and whether
 * an unverifiable bundle may be installed at all. All of it lives in the
 * app config; an empty allowlist allows no source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IAppConfig;
use UnexpectedValueException;

/**
 * Reads and writes the trust settings of federated configuration sharing.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class FederatedTrustSettings {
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
	 * @param IAppConfig $appConfig Holds the settings.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The organisation's trust configuration (for a governance UI).
	 *
	 * @return array{sourceAllowlist: string, trustedKeys: string, publishGroups: string, installGroups: string}
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function config(): array {
		$out = [];
		foreach (self::TRUST_KEYS as $field => $key) {
			$out[$field] = $this->appConfig->getValueString(self::APP_ID, $key, '');
		}

		return $out;
	}//end config()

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
	public function set(string $field, string $value): void {
		if (isset(self::TRUST_KEYS[$field]) === false) {
			throw new UnexpectedValueException(sprintf('Unknown trust setting "%s".', $field));
		}

		$value = trim($value);
		if ($field === 'allowUnverifiedBundles') {
			$value = $this->allowanceValue(value: $value);
		}

		$this->appConfig->setValueString(self::APP_ID, self::TRUST_KEYS[$field], $value);

	}//end set()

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
	public function trustKey(string $publicKey): void {
		$publicKey = trim($publicKey);
		if ($publicKey === '') {
			return;
		}

		$current = array_filter(array_map('trim', explode(',', $this->appConfig->getValueString(self::APP_ID, self::TRUST_KEYS['trustedKeys'], ''))));
		if (in_array($publicKey, $current, true) === false) {
			$current[] = $publicKey;
		}

		$this->appConfig->setValueString(self::APP_ID, self::TRUST_KEYS['trustedKeys'], implode(',', $current));

	}//end trustKey()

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
	public function allowsSource(string $source): bool {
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
	}//end allowsSource()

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

	/**
	 * Whether an administrator allowed installing bundles that cannot be verified.
	 *
	 * @return bool True when unverified bundles may be installed.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function allowsUnverified(): bool {
		return $this->appConfig->getValueString(self::APP_ID, self::ALLOW_UNVERIFIED_KEY, '') === 'true';
	}//end allowsUnverified()
}//end class
