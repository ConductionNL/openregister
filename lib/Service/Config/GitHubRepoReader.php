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
 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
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
 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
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
	 * Path segments that would leave the repository or name nothing.
	 *
	 * @var array<int, string>
	 */
	private const FORBIDDEN_SEGMENTS = ['', '.', '..'];

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport The broker and the HTTP client.
	 * @param GitHubArchiveExtractor   $extractor Unpacks a tarball.
	 * @param LoggerInterface          $logger    The logger.
	 * @param IAppConfig|null          $appConfig Names another API base for anonymous reads; GitHub when null.
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly GitHubArchiveExtractor $extractor,
		private readonly LoggerInterface $logger,
		private readonly ?IAppConfig $appConfig = null,
	) {
	}//end __construct()

	/**
	 * The files of a repository a read wants, from one archive or else file by file.
	 *
	 * @param GitHubRepoRead     $read     The repository, ref and identity.
	 * @param array<int, string> $paths    Exact paths, and prefixes ending in `/`; [] wants every file.
	 * @param int                $maxBytes The most bytes the files may hold together.
	 * @param int                $maxFiles The most files a file-by-file read fetches.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function files(GitHubRepoRead $read, array $paths, int $maxBytes, int $maxFiles): array {
		$wanted = self::matcher(paths: $paths);

		$archive = $this->archive(read: $read, wanted: $wanted, maxBytes: $maxBytes);
		if ($archive !== null) {
			return ['files' => $archive, 'truncated' => false, 'source' => self::SOURCE_ARCHIVE];
		}

		$blobs = $this->blobPaths(read: $read);
		if ($blobs === null) {
			return ['files' => [], 'truncated' => false, 'source' => self::SOURCE_NONE];
		}

		return $this->filesOneByOne(read: $read, paths: array_values(array_filter($blobs, $wanted)), maxBytes: $maxBytes, maxFiles: $maxFiles);
	}//end files()

	/**
	 * One file's contents at the read's ref, or null when it is absent or unreadable.
	 *
	 * @param GitHubRepoRead $read The repository, ref and identity.
	 * @param string         $path The file path inside the repository.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function file(GitHubRepoRead $read, string $path): ?string {
		$segments = self::pathSegments(path: $path);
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
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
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
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 * @spec openspec/changes/store-over-federated-config/specs/apphost-store-plane/spec.md
	 */
	public function get(GitHubRepoRead $read, string $path): array {
		$fullPath = $read->apiPath() . $path;
		if ($read->credentialId !== null) {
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
			$result = $this->transport->broker->request(
				credentialId: $read->credentialId,
				appId: $read->identity->appId,
				method: 'GET',
				path: $fullPath,
				headers: ['Accept' => 'application/vnd.github+json'],
				actingUserId: $read->identity->actingUserId
			);
			return self::answer(status: (int)($result['status'] ?? 0), body: (string)($result['body'] ?? ''), brokerUsed: true);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[GitHubRepoReader] broker refused a read, retrying anonymously: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end brokeredGet()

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
			return self::answer(status: $response->getStatusCode(), body: (string)$response->getBody(), brokerUsed: false);
		} catch (Throwable $e) {
			return self::answer(status: 0, body: '', brokerUsed: false);
		}
	}//end anonymousGet()

	/**
	 * The wanted files of the repository's tarball, or null when the archive is unavailable.
	 *
	 * @param GitHubRepoRead $read     The repository, ref and identity.
	 * @param callable       $wanted   Whether a path is wanted.
	 * @param int            $maxBytes The byte bound.
	 *
	 * @return array<string, string>|null
	 */
	private function archive(GitHubRepoRead $read, callable $wanted, int $maxBytes): ?array {
		$answer = $this->get(read: $read, path: '/tarball/' . rawurlencode($read->treeRef()));
		if ($answer['ok'] === false) {
			return null;
		}

		return $this->extractor->extract(body: $answer['body'], wanted: $wanted, maxBytes: $maxBytes);
	}//end archive()

	/**
	 * Read the given files one contents call each, stopping at the bounds.
	 *
	 * @param GitHubRepoRead     $read     The repository, ref and identity.
	 * @param array<int, string> $paths    The wanted file paths.
	 * @param int                $maxBytes The byte bound.
	 * @param int                $maxFiles The file bound.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 */
	private function filesOneByOne(GitHubRepoRead $read, array $paths, int $maxBytes, int $maxFiles): array {
		sort($paths, SORT_STRING);
		$files     = [];
		$bytes     = 0;
		$truncated = false;
		foreach ($paths as $path) {
			if (count($files) >= $maxFiles) {
				$truncated = true;
				break;
			}

			$contents = $this->file(read: $read, path: $path);
			if ($contents === null) {
				continue;
			}

			if ($bytes + strlen($contents) > $maxBytes) {
				$truncated = true;
				break;
			}

			$bytes += strlen($contents);
			$files[$path] = $contents;
		}//end foreach

		$this->warnWhenTruncated(read: $read, truncated: $truncated);

		return ['files' => $files, 'truncated' => $truncated, 'source' => self::SOURCE_TREE];
	}//end filesOneByOne()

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
	 * A predicate over repository paths: exact paths, and prefixes ending in `/`; [] matches all.
	 *
	 * @param array<int, string> $paths The wanted paths and prefixes.
	 *
	 * @return callable(string): bool
	 */
	private static function matcher(array $paths): callable {
		$wanted = array_values(array_filter(array_map(static fn ($path): string => ltrim(trim((string)$path), '/'), $paths)));

		return static function (string $path) use ($wanted): bool {
			if (self::pathSegments(path: $path) === null) {
				return false;
			}

			return $wanted === [] || self::matchesAny(path: $path, wanted: $wanted);
		};
	}//end matcher()

	/**
	 * Whether a path equals one of the wanted paths or lies below one of the wanted prefixes.
	 *
	 * @param string             $path   The repository path.
	 * @param array<int, string> $wanted Exact paths, and prefixes ending in `/`.
	 *
	 * @return bool
	 */
	private static function matchesAny(string $path, array $wanted): bool {
		foreach ($wanted as $entry) {
			if ($path === $entry || self::isBelowPrefix(path: $path, prefix: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end matchesAny()

	/**
	 * Whether a wanted entry is a prefix (it ends in `/`) and the path lies below it.
	 *
	 * @param string $path   The repository path.
	 * @param string $prefix The wanted entry.
	 *
	 * @return bool
	 */
	private static function isBelowPrefix(string $path, string $prefix): bool {
		return str_ends_with($prefix, '/') === true && str_starts_with($path, $prefix) === true;
	}//end isBelowPrefix()

	/**
	 * The segments of a repository-relative path, or null when it is empty or leaves the repository.
	 *
	 * @param string $path The path.
	 *
	 * @return array<int, string>|null
	 */
	private static function pathSegments(string $path): ?array {
		if (self::hasForbiddenCharacters(path: $path) === true) {
			return null;
		}

		$segments = explode('/', ltrim($path, '/'));
		foreach ($segments as $segment) {
			if (in_array($segment, self::FORBIDDEN_SEGMENTS, true) === true) {
				return null;
			}
		}

		return $segments;
	}//end pathSegments()

	/**
	 * Whether a path is empty or carries a NUL byte or a backslash.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function hasForbiddenCharacters(string $path): bool {
		return $path === '' || str_contains($path, "\0") === true || str_contains($path, '\\') === true;
	}//end hasForbiddenCharacters()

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
	 * @param int    $status     The HTTP status, 0 when no answer came.
	 * @param string $body       The body.
	 * @param bool   $brokerUsed Whether the broker carried it.
	 *
	 * @return array{ok: bool, status: int, body: string, brokerUsed: bool}
	 */
	private static function answer(int $status, string $body, bool $brokerUsed): array {
		return ['ok' => ($status >= 200 && $status < 300), 'status' => $status, 'body' => $body, 'brokerUsed' => $brokerUsed];
	}//end answer()
}//end class
