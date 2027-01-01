<?php

/**
 * Reads files out of a GitHub repository at a ref: one file, the tree, or the whole package.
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

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The read half of a package on GitHub (gap G3 of store-through-federated-config).
 *
 * Every GET goes through the credential broker when the read carries a
 * credential, named for the read's app and acting user, and is retried
 * anonymously when the broker refuses it. A package is read with ONE tarball
 * download where possible: a file-by-file read of a large bundle costs one
 * call per file and runs into GitHub's rate limits. When the archive cannot be
 * read, the reader falls back to the tree and the contents API, bounded by
 * bytes and files, and says when that bound cut the package short.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
class GitHubRepoReader {

	/**
	 * Where the package came from: one archive download.
	 */
	public const SOURCE_ARCHIVE = 'archive';

	/**
	 * Where the package came from: the tree and one contents read per file.
	 */
	public const SOURCE_TREE = 'tree';

	/**
	 * Where the package came from: nowhere, the repository could not be read.
	 */
	public const SOURCE_NONE = 'none';

	/**
	 * Which repository paths a read wants and which leave the repository.
	 *
	 * @var GitHubRepoPaths
	 */
	private readonly GitHubRepoPaths $paths;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport The broker and the HTTP client.
	 * @param GitHubArchiveExtractor   $extractor Unpacks a tarball.
	 * @param LoggerInterface          $logger    The logger.
	 * @param IAppConfig|null          $appConfig Names another API base for anonymous reads; GitHub when null.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly GitHubArchiveExtractor $extractor,
		private readonly LoggerInterface $logger,
		private readonly ?IAppConfig $appConfig = null,
	) {
		$this->paths = new GitHubRepoPaths();
	}//end __construct()

	/**
	 * The files of a repository a read wants, from one archive or else file by file.
	 *
	 * @param GitHubRepoRead      $read      The repository, ref and identity.
	 * @param GitHubFileSelection $selection The paths the read wants ([] wants every file) and its bounds.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function files(GitHubRepoRead $read, GitHubFileSelection $selection): array {
		$wanted = $this->paths->matcher(paths: $selection->paths);

		$archive = $this->archive(read: $read, filter: ['wanted' => $wanted, 'maxBytes' => $selection->budget->maxBytes]);
		if ($archive !== null) {
			return ['files' => $archive, 'truncated' => false, 'source' => self::SOURCE_ARCHIVE];
		}

		return $this->filesFromTree(read: $read, filter: ['wanted' => $wanted, 'budget' => $selection->budget]);
	}//end files()

	/**
	 * The wanted files read through the tree, one contents call each, or none when the tree is unreadable.
	 *
	 * @param GitHubRepoRead                                     $read   The repository, ref and identity.
	 * @param array{wanted: callable, budget: GitHubFileBudget} $filter Whether a path is wanted, and the bounds.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 */
	private function filesFromTree(GitHubRepoRead $read, array $filter): array {
		$blobs = $this->blobPaths(read: $read);
		if ($blobs === null) {
			return ['files' => [], 'truncated' => false, 'source' => self::SOURCE_NONE];
		}

		$budget = $filter['budget'];
		return $this->filesOneByOne(
			read: $read,
			plan: ['paths' => array_values(array_filter($blobs, $filter['wanted'])), 'bytes' => $budget->maxBytes, 'files' => $budget->maxFiles]
		);
	}//end filesFromTree()

	/**
	 * One file's contents at the read's ref, or null when it is absent or unreadable.
	 *
	 * @param GitHubRepoRead $read The repository, ref and identity.
	 * @param string         $path The file path inside the repository.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function file(GitHubRepoRead $read, string $path): ?string {
		$segments = $this->paths->segments(path: $path);
		if ($segments === null) {
			return null;
		}

		return self::decodedContent(answer: $this->get(read: $read, path: self::contentsPath(read: $read, segments: $segments)));
	}//end file()

	/**
	 * The paths of every file in the repository at the read's ref, or null when unreadable.
	 *
	 * @param GitHubRepoRead $read The repository, ref and identity.
	 *
	 * @return array<int, string>|null
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function blobPaths(GitHubRepoRead $read): ?array {
		$answer = $this->get(read: $read, path: '/git/trees/' . rawurlencode($read->treeRef()) . '?recursive=1');
		$tree   = json_decode($answer['body'], true);
		if ($answer['ok'] === false || is_array($tree) === false || is_array($tree['tree'] ?? null) === false) {
			return null;
		}

		return array_values(array_map(static fn (array $entry): string => $entry['path'], array_filter($tree['tree'], self::isBlobEntry(...))));
	}//end blobPaths()

	/**
	 * GET a path below the read's repository: brokered with a credential, anonymously
	 * without one or when the broker refuses.
	 *
	 * @param GitHubRepoRead $read The repository and identity.
	 * @param string         $path The path below `/repos/<owner>/<name>`, with its query string.
	 *
	 * @return array{ok: bool, status: int, body: string, brokerUsed: bool}
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function get(GitHubRepoRead $read, string $path): array {
		$fullPath = $read->apiPath() . $path;
		if ($read->access->credentialId !== null) {
			$brokered = $this->brokeredGet(read: $read, fullPath: $fullPath);
			if ($brokered !== null) {
				return $brokered;
			}
		}

		return $this->anonymousGet(fullPath: $fullPath);
	}//end get()

	/**
	 * Read through the credential broker; null when the broker refused, so the caller retries anonymously.
	 *
	 * @param GitHubRepoRead $read     The read, with its credential and identity.
	 * @param string         $fullPath The API path to read.
	 *
	 * @return array<string, mixed>|null The answer, or null after a refusal.
	 */
	private function brokeredGet(GitHubRepoRead $read, string $fullPath): ?array {
		try {
			return $this->brokerRequest(read: $read, fullPath: $fullPath);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[GitHubRepoReader] broker refused a read, retrying anonymously: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end brokeredGet()

	/**
	 * One GET through the credential broker, named for the read's app and acting user.
	 *
	 * @param GitHubRepoRead $read     The read, with its credential and identity.
	 * @param string         $fullPath The API path to read.
	 *
	 * @return array{ok: bool, status: int, body: string, brokerUsed: bool} The answer.
	 *
	 * @throws Throwable When the broker refuses the read.
	 */
	private function brokerRequest(GitHubRepoRead $read, string $fullPath): array {
		$result = $this->transport->broker->request(
			credentialId: $read->access->credentialId,
			appId: $read->access->identity->appId,
			method: 'GET',
			path: $fullPath,
			headers: ['Accept' => 'application/vnd.github+json'],
			actingUserId: $read->access->identity->actingUserId
		);

		return self::answer(response: ['status' => (int)($result['status'] ?? 0), 'body' => (string)($result['body'] ?? '')], brokerUsed: true);
	}//end brokerRequest()

	/**
	 * Read anonymously from the GitHub API; a transport failure answers status 0.
	 *
	 * @param string $fullPath The API path to read.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function anonymousGet(string $fullPath): array {
		try {
			$response = $this->transport->clientService->newClient()->get(
				(new GitHubApiBase(appConfig: $this->appConfig))->url() . $fullPath,
				['headers' => ['Accept' => 'application/vnd.github+json'], 'http_errors' => false]
			);
			return self::answer(response: ['status' => $response->getStatusCode(), 'body' => (string)$response->getBody()], brokerUsed: false);
		} catch (Throwable $e) {
			return self::answer(response: ['status' => 0, 'body' => ''], brokerUsed: false);
		}
	}//end anonymousGet()

	/**
	 * The wanted files of the repository's tarball, or null when the archive is unavailable.
	 *
	 * @param GitHubRepoRead                          $read   The repository, ref and identity.
	 * @param array{wanted: callable, maxBytes: int} $filter Whether a path is wanted, and the byte bound.
	 *
	 * @return array<string, string>|null
	 */
	private function archive(GitHubRepoRead $read, array $filter): ?array {
		$answer = $this->get(read: $read, path: '/tarball/' . rawurlencode($read->treeRef()));
		if ($answer['ok'] === false) {
			return null;
		}

		return $this->extractor->extract(body: $answer['body'], wanted: $filter['wanted'], maxBytes: $filter['maxBytes']);
	}//end archive()

	/**
	 * Read the given files one contents call each, stopping at the bounds.
	 *
	 * The plan names the wanted file paths, the most bytes the files may hold
	 * together, and the most files.
	 *
	 * @param GitHubRepoRead                                           $read The repository, ref and identity.
	 * @param array{paths: array<int, string>, bytes: int, files: int} $plan The paths and the bounds.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 */
	private function filesOneByOne(GitHubRepoRead $read, array $plan): array {
		sort($plan['paths'], SORT_STRING);
		[$files, $truncated] = $this->readWithinBounds(read: $read, plan: $plan);

		$this->warnWhenTruncated(read: $read, truncated: $truncated);

		return ['files' => $files, 'truncated' => $truncated, 'source' => self::SOURCE_TREE];
	}//end filesOneByOne()

	/**
	 * Read the paths in order, one contents call each, until the file count or the byte total would pass its bound.
	 *
	 * A path whose contents cannot be read is skipped and counts toward neither bound.
	 *
	 * @param GitHubRepoRead                                           $read The repository, ref and identity.
	 * @param array{paths: array<int, string>, bytes: int, files: int} $plan The wanted paths, in reading order, and the bounds.
	 *
	 * @return array{0: array<string, string>, 1: bool} The files read, and whether a bound stopped the read.
	 */
	private function readWithinBounds(GitHubRepoRead $read, array $plan): array {
		$files = [];
		foreach ($plan['paths'] as $path) {
			if (count($files) >= $plan['files']) {
				return [$files, true];
			}

			// An unreadable path comes back null: it counts toward neither bound and is dropped below.
			$next = $files + [$path => $this->file(read: $read, path: $path)];
			if (self::byteTotal(files: $next) > $plan['bytes']) {
				return [$files, true];
			}

			$files = array_filter($next, 'is_string');
		}

		return [$files, false];
	}//end readWithinBounds()

	/**
	 * The bytes the readable files hold together; an unreadable (null) entry holds none.
	 *
	 * @param array<string, string|null> $files The files by path.
	 *
	 * @return int
	 */
	private static function byteTotal(array $files): int {
		return (int)array_sum(array_map('strlen', array_filter($files, 'is_string')));
	}//end byteTotal()

	/**
	 * Warn that a file-by-file read stopped at its bound, when it did.
	 *
	 * @param GitHubRepoRead $read      The repository that was read.
	 * @param bool           $truncated Whether the read stopped at a bound.
	 *
	 * @return void
	 */
	private function warnWhenTruncated(GitHubRepoRead $read, bool $truncated): void {
		if ($truncated === false) {
			return;
		}

		$this->logger->warning(
			message: '[GitHubRepoReader] package read stopped at its bound; the files are incomplete.',
			context: ['repo' => $read->owner . '/' . $read->name, 'file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnWhenTruncated()

	/**
	 * The contents API path of a file at the read's ref.
	 *
	 * @param GitHubRepoRead     $read     The repository and ref.
	 * @param array<int, string> $segments The file's path segments.
	 *
	 * @return string
	 */
	private static function contentsPath(GitHubRepoRead $read, array $segments): string {
		$apiPath = '/contents/' . implode('/', array_map('rawurlencode', $segments));
		if ($read->ref === null) {
			return $apiPath;
		}

		return $apiPath . '?ref=' . rawurlencode($read->ref);
	}//end contentsPath()

	/**
	 * The decoded file of a contents answer, or null when it was refused, malformed or not base64.
	 *
	 * @param array{ok: bool, status: int, body: string, brokerUsed: bool} $answer The contents answer.
	 *
	 * @return string|null
	 */
	private static function decodedContent(array $answer): ?string {
		$content = self::contentField(answer: $answer);
		if ($content === null) {
			return null;
		}

		$decoded = base64_decode(str_replace(["\n", "\r"], '', $content), true);
		if ($decoded === false) {
			return null;
		}

		return $decoded;
	}//end decodedContent()

	/**
	 * The base64 `content` field of an accepted contents answer, or null when refused or malformed.
	 *
	 * @param array{ok: bool, status: int, body: string, brokerUsed: bool} $answer The contents answer.
	 *
	 * @return string|null
	 */
	private static function contentField(array $answer): ?string {
		$meta = json_decode($answer['body'], true);
		if ($answer['ok'] === false || is_array($meta) === false || is_string($meta['content'] ?? null) === false) {
			return null;
		}

		return $meta['content'];
	}//end contentField()

	/**
	 * Whether a tree entry is a blob with a string path.
	 *
	 * @param mixed $entry A tree entry.
	 *
	 * @return bool
	 */
	private static function isBlobEntry(mixed $entry): bool {
		return is_array($entry) === true && ($entry['type'] ?? '') === 'blob' && is_string($entry['path'] ?? null) === true;
	}//end isBlobEntry()

	/**
	 * A read's answer from its status and body.
	 *
	 * @param array{status: int, body: string} $response   The HTTP status (0 when no answer came) and the body.
	 * @param bool                             $brokerUsed Whether the broker carried it.
	 *
	 * @return array{ok: bool, status: int, body: string, brokerUsed: bool}
	 */
	private static function answer(array $response, bool $brokerUsed): array {
		['status' => $status, 'body' => $body] = $response;

		return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => $body, 'brokerUsed' => $brokerUsed];
	}//end answer()
}//end class
