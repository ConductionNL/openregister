<?php

/**
 * Installs a shared configuration bundle, governed by the organisation's trust.
 *
 * A bundle installs only from an allowlisted source, with a valid signature
 * from a trusted publisher key, or unverified where an administrator allowed
 * that. Every install, landed or refused, is logged with who did it and from
 * where, because an install writes as the system.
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

use Closure;
use RuntimeException;
use Throwable;

/**
 * Vouches for a bundle and hands it to its type to install.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigInstaller {
	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport The bundle signer.
	 * @param FederatedTrustSettings   $trust     The allowlist and the unverified-bundle switch.
	 * @param FederatedConfigRuntime   $runtime   The logger and the user session.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly FederatedTrustSettings $trust,
		private readonly FederatedConfigRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Install a bundle, subject to the org's source allowlist.
	 *
	 * @param string $typeId The shareable type id.
	 * @param array $bundle A bundle produced by a type of this id.
	 * @param string $source Where the bundle came from (a repo/source id), for the allowlist.
	 * @param (callable(array): array)|null $prepare Runs on the verified bundle before it is imported, such as stamping an install target.
	 * @param Closure(string): IShareableConfigType $resolve The type that owns the id; throws when none does.
	 *
	 * @return array The install result.
	 *
	 * @throws \UnexpectedValueException When no type owns the id.
	 * @throws RuntimeException When the source is not allowlisted.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When a type's install guard refuses the bundle for this caller.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
	public function install(string $typeId, array $bundle, string $source, ?callable $prepare, Closure $resolve): array {
		// An install writes registers, schemas, objects or flows as the system,
		// so who installed what, from where, is logged whether it lands or not.
		$context = $this->installContext(typeId: $typeId, source: $source);
		try {
			$prepared = self::prepared(bundle: $this->vouchedBundle(bundle: $bundle, source: $source), prepare: $prepare);
			$result   = $resolve($typeId)->deserialise(bundle: $prepared);
		} catch (Throwable $e) {
			$this->runtime->logger->warning(message: '[FederatedConfig] Refused a bundle install: ' . $e->getMessage(), context: $context);
			throw $e;
		}

		$this->runtime->logger->info(message: '[FederatedConfig] Installed a shared bundle', context: $context);

		return $result;
	}//end install()

	/**
	 * The log context of an install: who installed which type from where.
	 *
	 * @param string $typeId The shareable type id.
	 * @param string $source Where the bundle came from.
	 *
	 * @return array{actor: string, type: string, source: string}
	 */
	private function installContext(string $typeId, string $source): array {
		return [
			'actor' => ($this->runtime->userSession?->getUser()?->getUID() ?? '(no user)'),
			'type' => $typeId,
			'source' => $source,
		];
	}//end installContext()

	/**
	 * The bundle, once its source is allowlisted and its signature and publisher are vouched for.
	 *
	 * @param array  $bundle The bundle.
	 * @param string $source Where the bundle came from.
	 *
	 * @return array The same bundle.
	 *
	 * @throws RuntimeException When the source, signature or trust refuses the bundle.
	 */
	private function vouchedBundle(array $bundle, string $source): array {
		$this->assertSourceAllowed(source: $source);
		$this->assertBundleVouchedFor(bundle: $bundle);

		return $bundle;
	}//end vouchedBundle()

	/**
	 * The vouched-for bundle after the caller's preparation, if any.
	 *
	 * Preparation runs AFTER the signature check: the publisher signed
	 * what it published, and where it lands is this organisation's choice.
	 *
	 * @param array                         $bundle  The vouched-for bundle.
	 * @param (callable(array): array)|null $prepare Runs on the bundle before it is imported.
	 *
	 * @return array The bundle to import.
	 */
	private static function prepared(array $bundle, ?callable $prepare): array {
		if ($prepare === null) {
			return $bundle;
		}

		return $prepare($bundle);
	}//end prepared()

	/**
	 * Refuse a bundle from a source outside the org's allowlist.
	 *
	 * @param string $source Where the bundle came from (a repo/source id).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the source is not allowlisted.
	 */
	private function assertSourceAllowed(string $source): void {
		if ($this->trust->allowsSource(source: $source) === false) {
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
	 */
	private function assertBundleVouchedFor(array $bundle): void {
		$this->assertSignatureAccepted(verdict: $this->transport->signer->verify(bundle: $bundle));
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
		if ($this->transport->signer->enforced() === false
			&& $this->trust->allowsUnverified() === false
		) {
			throw new RuntimeException(
				'This organisation has no trusted publisher keys, so this bundle cannot be verified. '
				.'An administrator can add a trusted key or allow unverified bundles.'
			);
		}
	}//end assertVerifiableOrAllowed()
}//end class
