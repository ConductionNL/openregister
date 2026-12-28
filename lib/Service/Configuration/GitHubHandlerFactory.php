<?php

/**
 * OpenRegister GitHub handler factory
 *
 * Builds the GitHubHandler and the parts it delegates to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\ICacheFactory;

/**
 * Builds a GitHubHandler from the Nextcloud services its parts need.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubHandlerFactory
{
	/**
	 * The services every part of the handler reaches GitHub and its settings through.
	 *
	 * @param GitHubTransport      $transport The HTTP client and the logger.
	 * @param GitHubSettingsStores $settings  The app and the user configuration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configuration-import/spec.md
	 */
	public function __construct(
		private readonly GitHubTransport $transport,
		private readonly GitHubSettingsStores $settings,
	) {
	}//end __construct()

	/**
	 * Build the handler and its reader, publisher, token store and issue parts.
	 *
	 * @param ICacheFactory        $cacheFactory         Cache factory for the repository reader.
	 * @param AttributionFormatter $attributionFormatter Formats the attribution of an issue filed with the server token.
	 *
	 * @return GitHubHandler
	 *
	 * @spec openspec/specs/configuration-import/spec.md
	 */
	public function build(ICacheFactory $cacheFactory, AttributionFormatter $attributionFormatter): GitHubHandler {
		$client    = $this->transport->client;
		$logger    = $this->transport->logger;
		$appConfig = $this->settings->appConfig;
		$tokens    = new GitHubTokens(client: $client, appConfig: $appConfig, config: $this->settings->config, logger: $logger);

		return new GitHubHandler(
			reader: new GitHubRepositoryReader(client: $client, tokens: $tokens, cacheFactory: $cacheFactory, logger: $logger),
			publisher: new GitHubPublisher(client: $client, tokens: $tokens, logger: $logger),
			tokens: $tokens,
			issueReader: new GitHubIssueReader(client: $client, appConfig: $appConfig),
			issueCreator: new GitHubIssueCreator(
				client: $client,
				tokens: $tokens,
				attributionFormatter: $attributionFormatter,
				logger: $logger
			)
		);
	}//end build()
}//end class
