<?php

/**
 * Decides whether a shared bundle may be installed: its source and its provenance.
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

/**
 * Refuses a bundle from a source outside the org's allowlist, a tampered
 * bundle, an untrusted publisher, and an unverifiable bundle an administrator
 * has not allowed.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class BundleVetting {

	/**
	 * The app its config lives under.
	 */
	private const APP_ID = 'openregister';

	/**
	 * App-config key holding the org's comma-separated source allowlist.
	 */
	public const ALLOWLIST_KEY = 'federated_config_source_allowlist';

	/**
	 * App-config key: `true` lets a bundle in that no trusted key vouches for,
	 * while the trusted-keys list is empty. Only an administrator can set it.
	 */
	public const ALLOW_UNVERIFIED_KEY = 'federated_config_allow_unverified_bundles';

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport Its signer verifies the bundle.
	 * @param IAppConfig               $appConfig The org settings store, read for the allowlist and the allowance.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The bundle, once its source is allowlisted and its signature and publisher are vouched for.
	 *
	 * Provenance: a tampered signature is always refused. Anyone can sign with
	 * a key of their own, so a bundle counts as verified only against a
	 * non-empty trusted-keys allowlist; without one, an administrator has to
	 * allow unverified bundles explicitly.
	 *
	 * @param array  $bundle The bundle.
	 * @param string $source Where the bundle came from.
	 *
	 * @return array The same bundle.
	 *
	 * @throws RuntimeException When the source, signature or trust refuses the bundle.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function vouched(array $bundle, string $source): array {
		if ($this->isSourceAllowed(source: $source) === false) {
			throw new RuntimeException(sprintf('Source "%s" is not on this organisation\'s allowlist.', $source));
		}

		$this->assertSignatureAccepted(verdict: $this->transport->signer->verify(bundle: $bundle));
		$this->assertVerifiableOrAllowed();

		return $bundle;
	}//end vouched()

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

		return self::listed(source: $source, entries: array_filter(array_map('trim', explode(',', $raw))));
	}//end isSourceAllowed()

	/**
	 * Whether an allowlist entry covers the source.
	 *
	 * Exact match, or a prefix match so an org entry covers its repos
	 * (e.g. `ConductionNL` allows `ConductionNL/anything`).
	 *
	 * @param string             $source  The source id.
	 * @param array<int, string> $entries The allowlist entries.
	 *
	 * @return boolean Whether an entry covers it.
	 */
	private static function listed(string $source, array $entries): bool {
		foreach ($entries as $entry) {
			if ($source === $entry || str_starts_with($source, $entry . '/') === true) {
				return true;
			}
		}

		return false;
	}//end listed()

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
		if ($this->transport->signer->enforced() === false
			&& $this->appConfig->getValueString(self::APP_ID, self::ALLOW_UNVERIFIED_KEY, '') !== 'true'
		) {
			throw new RuntimeException(
				'This organisation has no trusted publisher keys, so this bundle cannot be verified. '
				.'An administrator can add a trusted key or allow unverified bundles.'
			);
		}
	}//end assertVerifiableOrAllowed()
}//end class
