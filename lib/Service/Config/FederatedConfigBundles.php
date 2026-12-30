<?php

/**
 * Resolves shareable types and installs bundles under the organisation's trust rules.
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

use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Serialises, resolves and installs shareable configuration bundles.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigBundles {

	/**
	 * The organisation's trust rules for sources and publishers.
	 *
	 * @var FederatedConfigTrust
	 */
	private readonly FederatedConfigTrust $trust;

	/**
	 * Constructor.
	 *
	 * @param ShareableConfigTypeRegistry $registry The contributed types.
	 * @param FederatedConfigRuntime      $runtime  The org settings store, the logger and the user session.
	 * @param BundleSigner                $signer   Verifies the signature on a bundle.
	 */
	public function __construct(
		private readonly ShareableConfigTypeRegistry $registry,
		private readonly FederatedConfigRuntime $runtime,
		BundleSigner $signer,
	) {
		$this->trust = new FederatedConfigTrust(appConfig: $runtime->appConfig, signer: $signer);
	}//end __construct()

	/**
	 * The organisation's trust rules.
	 *
	 * @return FederatedConfigTrust The trust rules.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function trust(): FederatedConfigTrust {
		return $this->trust;
	}//end trust()

	/**
	 * The registered shareable types, as `{id, name, topic}` rows.
	 *
	 * @return array<int, array{id: string, name: string, topic: string}> The types.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function types(): array {
		$out = [];
		foreach ($this->registry->all() as $type) {
			$out[] = [
				'id' => $type->getId(),
				'name' => $type->getDisplayName(),
				'topic' => $type->getTopic(),
			];
		}

		return $out;
	}//end types()

	/**
	 * Produce a portable bundle for a selection of a type's configuration.
	 *
	 * @param string $typeId The shareable type id.
	 * @param array $selection What to share, in the type's own terms.
	 *
	 * @return array The portable bundle.
	 *
	 * @throws UnexpectedValueException When no type owns the id.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
		public function bundle(string $typeId, array $selection): array {
		return $this->typeOrFail(typeId: $typeId)->serialise(selection: $selection);
	}//end bundle()

	/**
	 * Install a bundle, subject to the org's source allowlist.
	 *
	 * @param string $typeId The shareable type id.
	 * @param array $bundle A bundle produced by a type of this id.
	 * @param string $source Where the bundle came from (a repo/source id), for the allowlist.
	 * @param (callable(array): array)|null $prepare Runs on the verified bundle before it is imported, such as stamping an install target.
	 *
	 * @return array The install result.
	 *
	 * @throws UnexpectedValueException When no type owns the id.
	 * @throws RuntimeException When the source is not allowlisted.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When a type's install guard refuses the bundle for this caller.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
		public function install(string $typeId, array $bundle, string $source = '', ?callable $prepare = null): array {
		// An install writes registers, schemas, objects or flows as the system,
		// so who installed what, from where, is logged whether it lands or not.
		$context = $this->installContext(typeId: $typeId, source: $source);
		try {
			$prepared = self::prepared(bundle: $this->vouchedBundle(bundle: $bundle, source: $source), prepare: $prepare);
			$result   = $this->typeOrFail(typeId: $typeId)->deserialise(bundle: $prepared);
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
		$this->trust->assertSourceAllowed(source: $source);
		$this->trust->assertBundleVouchedFor(bundle: $bundle);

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
	 * Resolve a type or fail loudly.
	 *
	 * @param string $typeId The type id.
	 *
	 * @return IShareableConfigType The type.
	 *
	 * @throws UnexpectedValueException When no type owns the id.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function typeOrFail(string $typeId): IShareableConfigType {
		$type = $this->registry->get(id: $typeId);
		if ($type === null) {
			throw new UnexpectedValueException(sprintf('No shareable configuration type "%s".', $typeId));
		}

		return $type;
	}//end typeOrFail()
}//end class
