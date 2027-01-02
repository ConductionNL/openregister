<?php

/**
 * OpenRegister GitHub issues
 *
 * Lists and creates GitHub Issues for the features-and-roadmap menu, on behalf of GitHubHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;

/**
 * The issue side of GitHubHandler: listing a repository's issues and filing a
 * new one, each done by its own part.
 *
 * @spec openspec/specs/features-roadmap-menu/spec.md
 */
class GitHubIssues {

	/**
	 * Constructor.
	 *
	 * @param GitHubIssueReader  $reader  Lists a repository's issues.
	 * @param GitHubIssueCreator $creator Creates an issue.
	 */
	public function __construct(
		private readonly GitHubIssueReader $reader,
		private readonly GitHubIssueCreator $creator,
	) {
	}//end __construct()

	/**
	 * List GitHub Issues for a repository; see GitHubIssueReader::listIssues().
	 *
	 * @param GitHubIssueSelection $selection The repository, state, sort order, page size and labels.
	 *
	 * @return array{items: array, hint?: string, github_status?: int, reset_at?: string}
	 *
	 * @throws GuzzleException When the HTTP client errors in a way the reader does not map.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 */
	public function listIssues(GitHubIssueSelection $selection): array {
		return $this->reader->listIssues(selection: $selection);
	}//end listIssues()

	/**
	 * Create a GitHub Issue on the named repository; see GitHubIssueCreator::createIssue().
	 *
	 * @param GitHubIssueSubmission $submission The repository, the submitting user and the optional spec reference.
	 * @param GitHubIssueText       $text       The issue title and body.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 *
	 * @throws \RuntimeException `github_pat_not_configured` when neither PAT is available.
	 * @throws GuzzleException   Network errors the creator does not map.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 */
	public function createIssue(GitHubIssueSubmission $submission, GitHubIssueText $text): array {
		return $this->creator->createIssue(submission: $submission, text: $text);
	}//end createIssue()
}//end class
