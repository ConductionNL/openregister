<?php

/**
 * The collaborators the federated config engine delegates to.
 *
 * One place builds the publisher, the fetcher, the trust settings and the
 * installer from the transport and the runtime, so the engine itself only
 * resolves types and hands each call to the right part.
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

use UnexpectedValueException;

/**
 * The publisher, fetcher, trust settings and installer of federated configuration sharing, and the type lookup they share.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigParts {
	/**
	 * Publishes bundles and file sets through the credential broker.
	 *
	 * @var FederatedConfigPublisher
	 */
	public readonly FederatedConfigPublisher $publisher;

	/**
	 * Discovers published configs and fetches bundles and packages.
	 *
	 * @var FederatedConfigFetcher
	 */
	public readonly FederatedConfigFetcher $fetcher;

	/**
	 * The organisation's trust settings.
	 *
	 * @var FederatedTrustSettings
	 */
	public readonly FederatedTrustSettings $trust;

	/**
	 * Vouches for a bundle and installs it.
	 *
	 * @var FederatedConfigInstaller
	 */
	public readonly FederatedConfigInstaller $installer;

	/**
	 * Build every part from the engine's collaborators.
	 *
	 * @param FederatedConfigTransport      $transport The broker, the signer and the HTTP client.
	 * @param ShareableConfigTypeRegistry   $registry  The contributed shareable types.
	 * @param FederatedConfigRuntime        $runtime   The org settings store, the logger and the user session.
	 * @param FederatedConfigRepoTools|null $repoTools The repository reader and tree committer; each is built when null.
	 */
	public function __construct(
		FederatedConfigTransport $transport,
		private readonly ShareableConfigTypeRegistry $registry,
		FederatedConfigRuntime $runtime,
		?FederatedConfigRepoTools $repoTools = null,
	) {

		$this->trust     = new FederatedTrustSettings(appConfig: $runtime->appConfig);
		$this->installer = new FederatedConfigInstaller(transport: $transport, trust: $this->trust, runtime: $runtime);
		$this->publisher = new FederatedConfigPublisher(
			transport: $transport,
			logger: $runtime->logger,
			treeCommitter: $repoTools?->treeCommitter
		);
		$this->fetcher   = new FederatedConfigFetcher(
			transport: $transport,
			discovery: new GitHubDiscovery(transport: $transport, runtime: $runtime),
			runtime: $runtime,
			repoReader: $repoTools?->repoReader
		);
	}//end __construct()

	/**
	 * Resolve a type or fail loudly.
	 *
	 * @param string $typeId The type id.
	 *
	 * @return IShareableConfigType The type.
	 *
	 * @throws UnexpectedValueException When no type owns the id.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function type(string $typeId): IShareableConfigType {
		$type = $this->registry->get(id: $typeId);
		if ($type === null) {
			throw new UnexpectedValueException(sprintf('No shareable configuration type "%s".', $typeId));
		}

		return $type;
	}//end type()
}//end class
