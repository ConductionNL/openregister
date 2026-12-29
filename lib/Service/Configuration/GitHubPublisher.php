<?php

/**
 * OpenRegister GitHub configuration publisher
 *
 * Publishes a configuration file to a GitHub repository and reads a file's SHA.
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

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use OCP\Http\Client\IClient;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;

/**
 * Writes a configuration file to GitHub, creating or updating it, and reads a file's SHA.
 *
 * Split from GitHubHandler, which delegates its publish methods here.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubPublisher
{
	/**
	 * Constructor.
	 *
	 * @param IClient          $client  HTTP client.
	 * @param GitHubTokens     $tokens  The tokens, for the API request headers.
	 * @param LoggerInterface  $logger  Logger.
	 */
	public function __construct(
		private readonly IClient $client,
		private readonly GitHubTokens $tokens,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish a configuration file to GitHub
	 *
	 * Creates or updates a file in the specified repository, branch, and path.
	 * Uses the GitHub Contents API which requires the file SHA for updates.
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch to write.
	 * @param GitHubFileWrite    $write    The content, commit message and, for an update, the current file SHA.
	 *
	 * @return (mixed|null|true)[] Response with commit SHA, file SHA, and commit info
	 *
	 * @throws \Exception If publish fails
	 *
	 * @psalm-return array{
	 *     success: true, commit_sha: mixed|null, file_sha: mixed|null,
	 *     commit_url: mixed|null, file_url: mixed|null
	 * }
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function publishConfiguration(GitHubFileLocation $location, GitHubFileWrite $write): array {
		$payload = ['message' => $write->commitMessage, 'content' => base64_encode($write->content), 'branch' => $location->branch];
		$payload += self::shaField(fileSha: $write->fileSha);

		return $this->publish(location: $location, payload: $payload);
	}//end publishConfiguration()

	/**
	 * The `sha` field of a Contents API body: present only when the publish updates a file.
	 *
	 * @param string|null $fileSha SHA of the existing file, or null for a new file.
	 *
	 * @return array<string, string>
	 */
	private static function shaField(?string $fileSha): array {
		if ($fileSha === null) {
			return [];
		}

		return ['sha' => $fileSha];
	}//end shaField()

	/**
	 * Publish a file and describe the commit, or turn the failure into a readable exception.
	 *
	 * @param GitHubFileLocation    $location The file.
	 * @param array<string, string> $payload  The Contents API body.
	 *
	 * @return array{success: true, commit_sha: mixed, file_sha: mixed, commit_url: mixed, file_url: mixed}
	 *
	 * @throws Exception If the publish fails.
	 */
	private function publish(GitHubFileLocation $location, array $payload): array {
		try {
			$context = ['owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path, 'branch' => $location->branch];
			$context['is_update'] = isset($payload['sha']);
			$this->logger->info(message: '[GitHubHandler] Publishing configuration to GitHub', context: ['file' => __FILE__, 'line' => __LINE__] + $context);

			return $this->published(result: $this->putContents(location: $location, payload: $payload));
		} catch (GuzzleException $e) {
			throw $this->publishFailure(exception: $e, location: $location);
		}
	}//end publish()

	/**
	 * Log a successful publish and describe the commit and the file.
	 *
	 * @param mixed $result The decoded Contents API response.
	 *
	 * @return array{success: true, commit_sha: mixed, file_sha: mixed, commit_url: mixed, file_url: mixed}
	 */
	private function published(mixed $result): array {
		$commitSha = $result['commit']['sha'] ?? null;
		$fileSha = $result['content']['sha'] ?? null;
		$context = ['file' => __FILE__, 'line' => __LINE__, 'commit_sha' => $commitSha, 'file_sha' => $fileSha];
		$this->logger->info(message: '[GitHubHandler] Configuration published successfully', context: $context);

		return [
			'success' => true,
			'commit_sha' => $commitSha,
			'file_sha' => $fileSha,
			'commit_url' => $result['commit']['html_url'] ?? null,
			'file_url' => $result['content']['html_url'] ?? null,
		];
	}//end published()

	/**
	 * Create or update a file through the GitHub Contents API.
	 *
	 * @param GitHubFileLocation   $location The file.
	 * @param array<string, mixed> $payload  The request body.
	 *
	 * @return mixed The decoded response.
	 *
	 * @throws GuzzleException If the request fails.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function putContents(GitHubFileLocation $location, array $payload): mixed {
		$encodedPath = $location->encodedPath();
		$apiUrl = GitHubTokens::API_BASE."/repos/{$location->owner}/{$location->repo}/contents/{$encodedPath}";

		$context = ['url' => $apiUrl, 'path' => $location->path, 'encoded_path' => $encodedPath, 'branch' => $location->branch];
		$this->logger->debug(message: '[GitHubHandler] GitHub API publish request', context: ['file' => __FILE__, 'line' => __LINE__] + $context);

		$response = $this->client->request('PUT', $apiUrl, ['headers' => $this->tokens->headers(), 'json' => $payload]);
		return json_decode($response->getBody(), true);
	}//end putContents()

	/**
	 * Log a failed publish and turn it into an exception with a readable message.
	 *
	 * @param GuzzleException    $exception The request failure.
	 * @param GitHubFileLocation $location  The file that was being published.
	 *
	 * @return Exception
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function publishFailure(GuzzleException $exception, GitHubFileLocation $location): Exception {
		$statusCode = null;
		$errorMessage = $exception->getMessage();
		if ($exception instanceof RequestException && $exception->hasResponse() === true) {
			$statusCode = $exception->getResponse()->getStatusCode();
			$errorMessage = $this->publishErrorMessage(exception: $exception, location: $location) ?? $errorMessage;
		}

		$context = ['error' => $errorMessage, 'status_code' => $statusCode, 'owner' => $location->owner, 'repo' => $location->repo];
		$context += ['path' => $location->path, 'branch' => $location->branch];
		$this->logger->error(message: '[GitHubHandler] GitHub API publish failed', context: ['file' => __FILE__, 'line' => __LINE__] + $context);

		return new Exception('Failed to publish configuration: '.$errorMessage);
	}//end publishFailure()

	/**
	 * GitHub's own error message, with context for the common failures, or null when it sent none.
	 *
	 * @param RequestException   $exception The failure, with a response.
	 * @param GitHubFileLocation $location  The file that was being published.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	private function publishErrorMessage(RequestException $exception, GitHubFileLocation $location): mixed {
		$response = $exception->getResponse();
		$errorData = json_decode($response->getBody()->getContents(), true);
		$message = ($errorData['message'] ?? null);
		if ($message === null) {
			return null;
		}

		if ($response->getStatusCode() === 422) {
			return self::validationMessage(message: $message, location: $location);
		}

		return self::accessMessage(statusCode: $response->getStatusCode(), location: $location) ?? $message;
	}//end publishErrorMessage()

	/**
	 * The message for a publish refused with a 404 or 403, or null for any other status.
	 *
	 * @param int                $statusCode The HTTP status.
	 * @param GitHubFileLocation $location   The file that was being published.
	 *
	 * @return string|null
	 */
	private static function accessMessage(int $statusCode, GitHubFileLocation $location): ?string {
		$repoPath = $location->repoPath();
		return match ($statusCode) {
			404 => "Not Found - Repository '{$repoPath}', branch '{$location->branch}', "
				."or path '{$location->path}' may not exist or you may not have access",
			403 => 'Forbidden - You may not have write access to repository '
				."'{$repoPath}' or the branch '{$location->branch}' is protected",
			default => null,
		};
	}//end accessMessage()

	/**
	 * GitHub's message for a publish refused with a 422, with the branch and path to check.
	 *
	 * @param mixed              $message  GitHub's own message.
	 * @param GitHubFileLocation $location The file that was being published.
	 *
	 * @return string
	 */
	private static function validationMessage(mixed $message, GitHubFileLocation $location): string {
		return "Validation Error - {$message}. Check that the branch "
			."'{$location->branch}' exists and the path '{$location->path}' is valid";
	}//end validationMessage()

	/**
	 * Get file SHA for a specific file (needed for updates)
	 *
	 * @param GitHubFileLocation $location The repository, file path and branch.
	 *
	 * @return string|null File SHA or null if file doesn't exist
	 * @throws \Exception If API request fails
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getFileSha(GitHubFileLocation $location): ?string {
		try {
			// The path is URL-encoded per segment (it may contain slashes, spaces, etc.).
			$url = GitHubTokens::API_BASE."/repos/{$location->owner}/{$location->repo}/contents/{$location->encodedPath()}";
			$response = $this->client->request('GET', $url, ['query' => ['ref' => $location->branch], 'headers' => $this->tokens->headers()]);

			$fileInfo = json_decode($response->getBody(), true);
			return $fileInfo['sha'] ?? null;
		} catch (GuzzleException $e) {
			// A file that does not exist yet is fine: it is a new file.
			$this->requireMissingFile(exception: $e, location: $location);
			return null;
		}
	}//end getFileSha()

	/**
	 * Accept a 404 (the file does not exist yet); log and throw every other failure.
	 *
	 * @param GuzzleException    $exception The request failure.
	 * @param GitHubFileLocation $location  The file.
	 *
	 * @return void
	 *
	 * @throws Exception For every failure but a 404.
	 */
	private function requireMissingFile(GuzzleException $exception, GitHubFileLocation $location): void {
		if ($exception instanceof RequestException && $exception->hasResponse() === true && $exception->getResponse()->getStatusCode() === 404) {
			return;
		}

		$context = ['error' => $exception->getMessage(), 'owner' => $location->owner, 'repo' => $location->repo, 'path' => $location->path];
		$this->logger->error(message: '[GitHubHandler] GitHub API get file SHA failed', context: ['file' => __FILE__, 'line' => __LINE__] + $context);
		throw new Exception('Failed to get file SHA: '.$exception->getMessage());
	}//end requireMissingFile()
}//end class
