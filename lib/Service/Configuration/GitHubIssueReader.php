<?php

/**
 * OpenRegister GitHub issue reader
 *
 * Lists GitHub Issues for the features-and-roadmap menu, on behalf of GitHubHandler.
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

use GuzzleHttp\Exception\GuzzleException;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCP\Http\Client\IClient;
use OCP\IAppConfig;

/**
 * Lists a repository's GitHub Issues: one request, or one per label merged.
 *
 * GitHubHandler delegates to this class, so it keeps its GitHubClientInterface contract
 * without carrying these types itself.
 *
 * @package OCA\OpenRegister\Service\Configuration
 *
 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-1
 */
class GitHubIssueReader {
	/**
	 * GitHub API base URL
	 */
	private const API_BASE = 'https://api.github.com';

	/**
	 * Constructor.
	 *
	 * @param IClient    $client    HTTP client.
	 * @param IAppConfig $appConfig App-level configuration (the server PAT).
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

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
	 * @throws GuzzleException When the underlying HTTP client errors in a way not covered by the
	 *                         rate-limit / 4xx / 5xx mapping (e.g. DNS failure).
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-1
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-10
	 */
	public function listIssues(GitHubIssueSelection $selection): array {
		$query = (new GitHubIssueQuery(owner: $selection->owner, repo: $selection->repo))
			->filteredBy(state: $selection->state, sort: $selection->sort)
			->pagedBy(perPage: $selection->perPage)
			->withLabels(labels: $selection->labels);

		// PAT is optional for reads — GitHub's public Issues API serves anonymous
		// requests at a lower rate limit (60/hr unauth vs 5000/hr authenticated).
		// Supersedes the original D23 (add-features-roadmap-menu) decision to gate
		// reads on a configured PAT.
		$token = $this->appConfig->getValueString('openregister', 'github_api_token', '');
		return $this->issuesFor(query: $query->withToken(token: $token));
	}//end listIssues()

	/**
	 * The issues of a listing: one request, or one per label merged (OR semantics) for two or more labels.
	 *
	 * @param GitHubIssueQuery $query The listing.
	 *
	 * @return array{items: array}
	 *
	 * @throws GuzzleException
	 */
	private function issuesFor(GitHubIssueQuery $query): array {
		$labels = $query->labels();
		if (count($labels) < 2) {
			return ['items' => $this->fetchIssuesPage(query: $query, label: ($labels[0] ?? null))];
		}

		$pages = [];
		foreach ($labels as $label) {
			$pages[] = $this->fetchIssuesPage(query: $query, label: $label);
		}

		return ['items' => $query->merge(pages: $pages)];
	}//end issuesFor()

	/**
	 * Issue a single GitHub `/issues` request and return the stripped, PR-filtered item list.
	 *
	 * Sensitive fields are stripped per task 1.10 — only `number`, `title`, `body`, `html_url`,
	 * `user.login`, `user.avatar_url`, `reactions.{total_count, +1}`, `created_at`, `updated_at`,
	 * and `labels[].{name,color}` survive. GitHub returns pull requests in the issues endpoint
	 * with a `pull_request` field — those are filtered out.
	 *
	 * @param GitHubIssueQuery $query The listing
	 * @param string|null $label Single label filter or null
	 *
	 * @return array<int, array> Sanitized issue items
	 *
	 * @throws GuzzleException
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-1
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-10
	 */
	private function fetchIssuesPage(GitHubIssueQuery $query, ?string $label): array {
		$response = $this->client->request('GET', $query->url(apiBase: self::API_BASE), $query->requestOptions(label: $label));

		$raw = json_decode((string)$response->getBody(), true);
		if (is_array($raw) === false) {
			return [];
		}

		// Pull requests come back on the issues endpoint too; they are skipped.
		$issues = array_filter($raw, static fn (mixed $issue): bool => is_array($issue) === true && isset($issue['pull_request']) === false);
		return array_values(array_map(fn (array $issue): array => $this->stripIssueFields(issue: $issue), $issues));
	}//end fetchIssuesPage()

	/**
	 * Strip GitHub issue payload to the allowlisted fields per task 1.10.
	 *
	 * @param array $issue Raw issue payload from the GitHub API
	 *
	 * @return array Sanitized issue
	 *
	 * @spec openspec/changes/add-features-roadmap-menu/tasks.md#task-10
	 */
	private function stripIssueFields(array $issue): array {
		$text = self::textFields(source: $issue, names: ['title', 'body', 'html_url', 'created_at', 'updated_at']);

		return [
			'number' => (int)($issue['number'] ?? 0),
			'title' => $text['title'],
			'body' => $text['body'],
			'html_url' => $text['html_url'],
			'user' => self::textFields(source: ($issue['user'] ?? []), names: ['login', 'avatar_url']),
			'reactions' => self::reactionCounts(reactions: ($issue['reactions'] ?? [])),
			'created_at' => $text['created_at'],
			'updated_at' => $text['updated_at'],
			'labels' => self::issueLabels(labels: ($issue['labels'] ?? [])),
		];
	}//end stripIssueFields()

	/**
	 * Named fields of a GitHub payload as text; a missing field, or a payload
	 * that is not an array, reads as ''.
	 *
	 * @param mixed              $source The payload.
	 * @param array<int, string> $names  The fields to read.
	 *
	 * @return array<string, string>
	 */
	private static function textFields(mixed $source, array $names): array {
		if (is_array($source) === false) {
			$source = [];
		}

		$text = [];
		foreach ($names as $name) {
			$text[$name] = (string)($source[$name] ?? '');
		}

		return $text;
	}//end textFields()

	/**
	 * An issue's reaction counts: the total and the thumbs up.
	 *
	 * @param mixed $reactions The raw reactions block.
	 *
	 * @return array{total_count: int, '+1': int}
	 */
	private static function reactionCounts(mixed $reactions): array {
		if (is_array($reactions) === false) {
			$reactions = [];
		}

		return ['total_count' => (int)($reactions['total_count'] ?? 0), '+1' => (int)($reactions['+1'] ?? 0)];
	}//end reactionCounts()

	/**
	 * An issue's labels, reduced to their name and color; anything that is not a label is dropped.
	 *
	 * @param iterable $labels The raw labels.
	 *
	 * @return array<int, array{name: string, color: string}>
	 */
	private static function issueLabels(iterable $labels): array {
		$stripped = [];
		foreach ($labels as $label) {
			if (is_array($label) === true) {
				$stripped[] = ['name' => (string)($label['name'] ?? ''), 'color' => (string)($label['color'] ?? '')];
			}
		}

		return $stripped;
	}//end issueLabels()
}//end class
