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

use OCP\Http\Client\IClient;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Builds a GitHubHandler from the Nextcloud services its parts need.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubHandlerFactory
{
	/**
	 * Build the handler and its reader, publisher, token store and issue parts.
	 *
	 * @param IClient              $client               HTTP client.
	 * @param IAppConfig           $appConfig            App configuration.
	 * @param IConfig              $config               User configuration.
	 * @param ICacheFactory        $cacheFactory         Cache factory.
	 * @param AttributionFormatter $attributionFormatter Formats the attribution of an issue filed with the server token.
	 * @param LoggerInterface      $logger               Logger.
	 *
	 * @return GitHubHandler
	 */
	public function build(
		IClient $client,
		IAppConfig $appConfig,
		IConfig $config,
		ICacheFactory $cacheFactory,
		AttributionFormatter $attributionFormatter,
		LoggerInterface $logger,
	): GitHubHandler {
		$tokens = new GitHubTokens(client: $client, appConfig: $appConfig, config: $config, logger: $logger);

		return new GitHubHandler(
			reader: new GitHubRepositoryReader(client: $client, tokens: $tokens, cacheFactory: $cacheFactory, logger: $logger),
			publisher: new GitHubPublisher(client: $client, tokens: $tokens, logger: $logger),
			tokens: $tokens,
			issueReader: new GitHubIssueReader(client: $client, appConfig: $appConfig),
			issueCreator: new GitHubIssueCreator(
				client: $client,
				appConfig: $appConfig,
				config: $config,
				attributionFormatter: $attributionFormatter,
				logger: $logger
			)
		);
	}//end build()
}//end class
