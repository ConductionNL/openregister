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
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;

/**
 * Builds a GitHubHandler from the HTTP client, logger and token store its parts share.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubHandlerFactory
{
	/**
	 * Constructor.
	 *
	 * @param IClient         $client HTTP client every part sends its requests with.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the handler and its reader, publisher and issue parts around one token store.
	 *
	 * @param GitHubTokens         $tokens               The token store every part authenticates with.
	 * @param ICacheFactory        $cacheFactory         Cache factory.
	 * @param AttributionFormatter $attributionFormatter Formats the attribution of an issue filed with the server token.
	 *
	 * @return GitHubHandler
	 *
	 * @spec openspec/specs/configuration-import/spec.md
	 */
	public function build(
		GitHubTokens $tokens,
		ICacheFactory $cacheFactory,
		AttributionFormatter $attributionFormatter,
	): GitHubHandler {
		return new GitHubHandler(
			reader: new GitHubRepositoryReader(client: $this->client, tokens: $tokens, cacheFactory: $cacheFactory, logger: $this->logger),
			publisher: new GitHubPublisher(client: $this->client, tokens: $tokens, logger: $this->logger),
			tokens: $tokens,
			issues: new GitHubIssues(
				reader: new GitHubIssueReader(client: $this->client, tokens: $tokens),
				creator: $this->issueCreator(tokens: $tokens, attributionFormatter: $attributionFormatter)
			)
		);
	}//end build()

	/**
	 * Build the part that files issues, with the server token or the user's own.
	 *
	 * @param GitHubTokens         $tokens               The token store.
	 * @param AttributionFormatter $attributionFormatter Formats the attribution of an issue filed with the server token.
	 *
	 * @return GitHubIssueCreator
	 */
	private function issueCreator(GitHubTokens $tokens, AttributionFormatter $attributionFormatter): GitHubIssueCreator {
		return new GitHubIssueCreator(
			client: $this->client,
			tokens: $tokens,
			attributionFormatter: $attributionFormatter,
			logger: $this->logger
		);
	}//end issueCreator()
}//end class
