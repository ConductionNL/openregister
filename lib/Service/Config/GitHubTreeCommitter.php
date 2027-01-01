<?php

/**
 * Commits many files to a GitHub branch in one commit, on top of what is there.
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
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The write half of a package on GitHub (gap G4 of store-through-federated-config).
 *
 * Uses the Git Data API, never the contents API: the branch tip is resolved,
 * every file is uploaded as a blob, one tree is built on the tip's tree
 * (`base_tree`, so files outside the package survive), one commit is made on
 * the tip, and the branch is moved to it. That works on an existing repository
 * as well as a new one, and the commit sha comes back to the caller.
 *
 * A blob upload answered without a sha stops the publish at once, naming the
 * file, before any tree is built: a tree entry with an empty sha would make
 * GitHub reject the whole tree with a message that names no file.
 *
 * Every call goes through the credential broker, named for the request's app
 * and acting user; this class never holds a token.
 */
class GitHubTreeCommitter {

	/**
	 * The longest repository path accepted.
	 */
	private const MAX_PATH_LENGTH = 200;

	/**
	 * The headers of every GitHub API call.
	 */
	private const HEADERS = ['Accept' => 'application/vnd.github+json', 'Content-Type' => 'application/json'];

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport The broker.
	 * @param LoggerInterface          $logger    The logger.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Commit the files to the target branch and move the branch to the new commit.
	 *
	 * @param BrokeredPublishTarget $destination The repository, branch and broker credential.
	 * @param array<string, string> $files       Repository path => contents; an unsafe path is skipped.
	 * @param string                $message     The commit message.
	 *
	 * @return array{commit: string, files: int} The new commit's sha and how many files it wrote.
	 *
	 * @throws RuntimeException When no file is publishable or a GitHub call fails.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function commit(BrokeredPublishTarget $destination, array $files, string $message): array {
		$entries = self::safeFiles(files: $files, logger: $this->logger);
		if ($entries === []) {
			throw new RuntimeException('GitHub publish: no file with a publishable path.');
		}

		$repo = '/repos/' . $destination->target->repo;
		$tip  = $this->branchTip(destination: $destination, repo: $repo);

		$treeSha = $this->uploadTree(destination: $destination, entries: $entries, baseTree: $this->baseTreeOf(destination: $destination, tip: $tip));
		$body    = ['message' => $message, 'tree' => $treeSha, 'parents' => [$tip]];
		$commit  = $this->newCommit(destination: $destination, repo: $repo, body: $body);
		$this->moveBranch(destination: $destination, repo: $repo, commit: $commit);

		return ['commit' => $commit, 'files' => count($entries)];
	}//end commit()

	/**
	 * Create a commit and return its sha.
	 *
	 * @param BrokeredPublishTarget $destination The repository and broker credential.
	 * @param string                $repo        The repository's API path.
	 * @param array<string, mixed>  $body        The commit: message, tree sha and parents.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the GitHub call fails or names no sha.
	 */
	private function newCommit(BrokeredPublishTarget $destination, string $repo, array $body): string {
		$call   = GitHubApiCall::post(path: $repo . '/git/commits', body: self::encoded(body: $body));
		$answer = $this->json(destination: $destination, call: $call);

		return $this->requiredSha(answer: $answer, what: 'commit creation');
	}//end newCommit()

	/**
	 * Move the target branch to a commit.
	 *
	 * @param BrokeredPublishTarget $destination The repository, branch and broker credential.
	 * @param string                $repo        The repository's API path.
	 * @param string                $commit      The commit sha the branch moves to.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the GitHub call fails.
	 */
	private function moveBranch(BrokeredPublishTarget $destination, string $repo, string $commit): void {
		$branch = rawurlencode($destination->target->branch);
		$call   = GitHubApiCall::patch(path: $repo . '/git/refs/heads/' . $branch, body: self::encoded(body: ['sha' => $commit]));
		$this->json(destination: $destination, call: $call);
	}//end moveBranch()

	/**
	 * The sha of the target branch's tip, or a failure naming the branch.
	 *
	 * @param BrokeredPublishTarget $destination The repository, branch and broker credential.
	 * @param string                $repo        The repository's API path.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the branch has no tip.
	 */
	private function branchTip(BrokeredPublishTarget $destination, string $repo): string {
		$branch = rawurlencode($destination->target->branch);
		$ref    = $this->json(destination: $destination, call: GitHubApiCall::get(path: $repo . '/git/ref/heads/' . $branch));
		$tip    = (string)($ref['object']['sha'] ?? '');
		if ($tip === '') {
			throw new RuntimeException(sprintf('GitHub publish: the branch %s has no tip to commit on.', $destination->target->branch));
		}

		return $tip;
	}//end branchTip()

	/**
	 * The tree sha of a commit, or '' when GitHub names none.
	 *
	 * @param BrokeredPublishTarget $destination The repository and broker credential.
	 * @param string                $tip         The commit sha.
	 *
	 * @return string
	 */
	private function baseTreeOf(BrokeredPublishTarget $destination, string $tip): string {
		$path      = '/repos/' . $destination->target->repo . '/git/commits/' . rawurlencode($tip);
		$tipCommit = $this->json(destination: $destination, call: GitHubApiCall::get(path: $path));

		return (string)($tipCommit['tree']['sha'] ?? '');
	}//end baseTreeOf()

	/**
	 * Upload every file as a blob and build one tree of them on the base tree.
	 *
	 * @param BrokeredPublishTarget $destination The repository and broker credential.
	 * @param array<string, string> $entries     Repository path => contents.
	 * @param string                $baseTree    The tree to build on, or '' for none.
	 *
	 * @return string The new tree's sha.
	 *
	 * @throws RuntimeException When a blob or the tree comes back without a sha.
	 */
	private function uploadTree(BrokeredPublishTarget $destination, array $entries, string $baseTree): string {
		$tree = [];
		foreach ($entries as $path => $contents) {
			$sha    = $this->blob(destination: $destination, path: $path, contents: $contents);
			$tree[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'sha' => $sha];
		}

		$treeBody = ['tree' => $tree];
		if ($baseTree !== '') {
			$treeBody['base_tree'] = $baseTree;
		}

		$path       = '/repos/' . $destination->target->repo . '/git/trees';
		$treeAnswer = $this->json(destination: $destination, call: GitHubApiCall::post(path: $path, body: self::encoded(body: $treeBody)));

		return $this->requiredSha(answer: $treeAnswer, what: 'tree creation');
	}//end uploadTree()

	/**
	 * Upload one file as a blob and return its sha, failing on the file's own path when none comes back.
	 *
	 * @param BrokeredPublishTarget $destination The repository and broker credential.
	 * @param string                $path        The file's repository path (for the message).
	 * @param string                $contents    The file contents.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When GitHub answers without a sha.
	 */
	private function blob(BrokeredPublishTarget $destination, string $path, string $contents): string {
		$answer = $this->json(
			destination: $destination,
			call: GitHubApiCall::post(
				path: '/repos/' . $destination->target->repo . '/git/blobs',
				body: self::encoded(body: ['content' => base64_encode($contents), 'encoding' => 'base64'])
			)
		);

		$sha = (string)($answer['sha'] ?? '');
		if ($sha === '') {
			throw new RuntimeException(sprintf('GitHub publish: the blob upload for "%s" returned no sha.', $path));
		}

		return $sha;
	}//end blob()

	/**
	 * The `sha` of an answer, or a failure naming the step.
	 *
	 * @param array<string, mixed> $answer The decoded answer.
	 * @param string               $what   The step, for the message.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the answer holds no sha.
	 */
	private function requiredSha(array $answer, string $what): string {
		$sha = (string)($answer['sha'] ?? '');
		if ($sha === '') {
			throw new RuntimeException('GitHub publish: ' . $what . ' returned no sha.');
		}

		return $sha;
	}//end requiredSha()

	/**
	 * Make one brokered call and decode its 2xx JSON answer.
	 *
	 * @param BrokeredPublishTarget $destination The broker credential and identity.
	 * @param GitHubApiCall         $call        The method, path and JSON body of the request.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the broker refuses or GitHub answers outside 2xx.
	 */
	private function json(BrokeredPublishTarget $destination, GitHubApiCall $call): array {
		$answer = $this->send(destination: $destination, call: $call);

		$status = (int)($answer['status'] ?? 0);
		if ($status < 200 || $status >= 300) {
			throw new RuntimeException(sprintf('GitHub publish: %s %s failed (%d).', $call->method, $call->path, $status));
		}

		$decoded = json_decode((string)($answer['body'] ?? ''), true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end json()

	/**
	 * Make one brokered call and return the broker's raw answer.
	 *
	 * @param BrokeredPublishTarget $destination The broker credential and identity.
	 * @param GitHubApiCall         $call        The method, path and JSON body of the request.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the broker refuses.
	 */
	private function send(BrokeredPublishTarget $destination, GitHubApiCall $call): array {
		try {
			return $this->transport->broker->request(
				credentialId: $destination->credentialId,
				appId: $destination->identity->appId,
				method: $call->method,
				path: $call->path,
				headers: self::HEADERS,
				body: $call->body,
				actingUserId: $destination->identity->actingUserId
			);
		} catch (Throwable $e) {
			throw new RuntimeException(sprintf('GitHub publish: %s %s was refused: %s', $call->method, $call->path, $e->getMessage()), 0, $e);
		}
	}//end send()

	/**
	 * A request body as JSON.
	 *
	 * @param array<string, mixed> $body The body.
	 *
	 * @return string
	 */
	private static function encoded(array $body): string {
		return (string)json_encode($body);
	}//end encoded()

	/**
	 * The files whose paths stay inside the repository, sorted by path; others are skipped with a warning.
	 *
	 * @param array<mixed, mixed> $files  Path => contents.
	 * @param LoggerInterface     $logger Where a skipped path is reported.
	 *
	 * @return array<string, string>
	 */
	private static function safeFiles(array $files, LoggerInterface $logger): array {
		$safe = [];
		foreach ($files as $path => $contents) {
			$path = (string)$path;
			if (self::isSafePath(path: $path) === false) {
				self::warnSkipped(path: $path, logger: $logger);
				continue;
			}

			$safe[$path] = (string)$contents;
		}

		ksort($safe, SORT_STRING);
		return $safe;
	}//end safeFiles()

	/**
	 * Report a file skipped because its path leaves the repository.
	 *
	 * @param string          $path   The skipped path.
	 * @param LoggerInterface $logger Where it is reported.
	 *
	 * @return void
	 */
	private static function warnSkipped(string $path, LoggerInterface $logger): void {
		$logger->warning(
			message: '[GitHubTreeCommitter] skipped a file whose path leaves the repository.',
			context: ['path' => substr($path, 0, self::MAX_PATH_LENGTH), 'file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnSkipped()

	/**
	 * Whether a path is relative, named segment by segment, and not too long.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function isSafePath(string $path): bool {
		if ($path === '' || strlen($path) > self::MAX_PATH_LENGTH || self::hasUnsafeCharacters(path: $path) === true) {
			return false;
		}

		return self::hasNamedSegments(path: $path);
	}//end isSafePath()

	/**
	 * Whether a path is absolute, or holds a backslash or a NUL byte.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function hasUnsafeCharacters(string $path): bool {
		return str_starts_with($path, '/') === true || str_contains($path, '\\') === true || str_contains($path, "\0") === true;
	}//end hasUnsafeCharacters()

	/**
	 * Whether every segment of a path is a name: not empty, `.` or `..`.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function hasNamedSegments(string $path): bool {
		foreach (explode('/', $path) as $segment) {
			if (in_array($segment, ['', '.', '..'], true) === true) {
				return false;
			}
		}

		return true;
	}//end hasNamedSegments()
}//end class
