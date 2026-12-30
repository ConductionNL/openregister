<?php

/**
 * The GitHub side of federated configuration sharing: publishing and fetching.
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

/**
 * Holds the collaborators that write to and read from GitHub.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigGitHub {

	/**
	 * Writes bundles and file sets into GitHub through the broker.
	 *
	 * @var FederatedConfigPublisher
	 */
	private readonly FederatedConfigPublisher $publisher;

	/**
	 * Reads published bundles and packages out of GitHub.
	 *
	 * @var FederatedConfigFetcher
	 */
	private readonly FederatedConfigFetcher $fetcher;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport      $transport The credential, signing and HTTP collaborators.
	 * @param FederatedConfigRuntime        $runtime   The org settings store, the logger and the user session.
	 * @param FederatedConfigRepoTools|null $repoTools The repository reader and tree committer; each is built from the transport when null.
	 */
	public function __construct(FederatedConfigTransport $transport, FederatedConfigRuntime $runtime, ?FederatedConfigRepoTools $repoTools = null) {
		$this->publisher = new FederatedConfigPublisher(transport: $transport, logger: $runtime->logger, treeCommitter: $repoTools?->treeCommitter);
		$this->fetcher   = new FederatedConfigFetcher(transport: $transport, runtime: $runtime, repoReader: $repoTools?->repoReader);
	}//end __construct()

	/**
	 * The publisher.
	 *
	 * @return FederatedConfigPublisher The publisher.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publisher(): FederatedConfigPublisher {
		return $this->publisher;
	}//end publisher()

	/**
	 * The fetcher.
	 *
	 * @return FederatedConfigFetcher The fetcher.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function fetcher(): FederatedConfigFetcher {
		return $this->fetcher;
	}//end fetcher()
}//end class
