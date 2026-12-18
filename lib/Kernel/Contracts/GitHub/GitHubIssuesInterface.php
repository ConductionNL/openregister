<?php

/**
 * GitHubIssuesInterface: List and create issues on a GitHub repository.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\GitHub
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\GitHub;

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;

/**
 * List and create issues on a GitHub repository.
 *
 * One role of GitHubClientInterface, which extends every role.
 */
interface GitHubIssuesInterface {

	/**
	 * Create a GitHub Issue on the named repository.
	 *
	 * Authorship policy: prefer the user's per-user PAT (`IConfig::openregister::github_token`); when
	 * absent or empty, fall back to the app-level PAT (`IAppConfig::openregister::github_api_token`)
	 * with an attribution prefix prepended to the body so the human submitter is preserved.
	 *
	 * When `$specRef` is non-empty, the body sent to GitHub is suffixed with
	 * `\n\n---\nRelated capability: \`<specRef>\`\n` AND the created issue carries a
	 * `specRef:<slug>` label. The label is created on-demand by GitHub if absent.
	 *
	 * Returns the structured response shape `{number, html_url, state, specRef?, used_server_pat}`.
	 *
	 * @param GitHubIssueSubmission $submission The repository, the submitting user's Nextcloud UID (whose PAT is used, else the server PAT) and the
	 *                                          optional validated spec reference.
	 * @param GitHubIssueText       $text       The issue title and body.
	 *
	 * @return array{number: int, html_url: string, state: string, specRef?: string, used_server_pat: bool}
	 *
	 * @throws \RuntimeException `github_pat_not_configured` when neither PAT is available
	 * @throws \GuzzleHttp\Exception\GuzzleException Network errors not covered by structured mapping
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-2
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-8
	 */
	public function createIssue(GitHubIssueSubmission $submission, GitHubIssueText $text): array;

	/**
	 * List GitHub Issues for a repository, with sensitive fields stripped and pull requests excluded.
	 *
	 * When `$labels` contains two or more entries, the method issues one GitHub request per label and
	 * merges the results deduplicated by issue `number` — OR semantics (see D23 in design.md). When
	 * `$labels` has exactly one entry, a single request with `labels=<name>` is issued. When `null`,
	 * no label filter is applied.
	 *
	 * Reads the app-level PAT from `IAppConfig::openregister::github_api_token`. Returns an empty
	 * `items` array with a `hint: github_pat_not_configured` marker when the PAT is missing (the
	 * controller turns this into a clean HTTP 200 graceful-degradation response, task 1.7).
	 *
	 * @param GitHubIssueSelection $selection The repository, state, sort order, page size and labels.
	 *
	 * @return array{items: array, hint?: string, github_status?: int, reset_at?: string}
	 *
	 * @throws \GuzzleHttp\Exception\GuzzleException When the underlying HTTP client errors in a way not covered by the
	 *                                               rate-limit / 4xx / 5xx mapping (e.g. DNS failure).
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-1
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-10
	 */
	public function listIssues(GitHubIssueSelection $selection): array;
}//end interface
