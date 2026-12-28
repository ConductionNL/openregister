<?php

/**
 * OpenRegister GitHubDiscovery
 *
 * Searches GitHub for repositories that carry a shareable type's discovery
 * topic and turns the answer into browse cards, and reads single API paths for
 * the bundle fetch. A read goes through the credential broker when a credential
 * is given and anonymously otherwise.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * GitHub repository discovery and API reads for federated config sharing.
 *
 * The warnings keep the service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class GitHubDiscovery {
	/**
	 * The org settings store, read for the GitHub API base URL.
	 *
	 * @var IAppConfig
	 */
	private readonly IAppConfig $appConfig;

	/**
	 * Where a failed search is noted.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Bundle the collaborators.
	 *
	 * @param FederatedConfigTransport $transport The credential broker and the HTTP client service.
	 * @param FederatedConfigRuntime   $runtime   The org settings store and the logger.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		FederatedConfigRuntime $runtime,
	) {
		$this->appConfig = $runtime->appConfig;
		$this->logger    = $runtime->logger;
	}//end __construct()

	/**
	 * The discovery cards of a non-empty topic; [] when the search fails.
	 *
	 * @param string           $topic  The trimmed discovery topic.
	 * @param GitHubReadAccess $access How the search is read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function cards(string $topic, GitHubReadAccess $access): array {
		$path = '/search/repositories?q=' . rawurlencode('topic:' . $topic) . '&sort=updated&per_page=50';

		try {
			$body = $this->get(path: $path, access: $access);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FederatedConfigService] discovery failed for topic ' . $topic . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}

		return $this->repoCards(body: $body);
	}//end cards()

	/**
	 * The ok answer with no cards, for an empty topic.
	 *
	 * @return array{outcome: string, cards: array<int, array<string, mixed>>, brokerUsed: bool, rateLimited: bool, status: int}
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function emptyAnswer(): array {
		return $this->answer(read: self::readResult(status: 200, body: ''), cards: []);
	}//end emptyAnswer()

	/**
	 * The repository-search path for a topic, with the free-text term beside it.
	 *
	 * @param string $topic The discovery topic.
	 * @param string $term  The trimmed term, '' for none.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function searchPath(string $topic, string $term): string {
		return self::path(topic: $topic, term: $term);
	}//end searchPath()

	/**
	 * The answer of discoverOutcome() for a search read; a failed read is logged and answers no cards.
	 *
	 * @param string                                                                         $topic The trimmed discovery topic.
	 * @param array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool} $read  The search read.
	 *
	 * @return array{outcome: string, cards: array<int, array<string, mixed>>, brokerUsed: bool, rateLimited: bool, status: int}
	 */
	public function searchAnswer(string $topic, array $read): array {
		if ($read['ok'] === false) {
			$this->logger->warning(
				message: '[FederatedConfigService] discovery failed for topic ' . $topic . ' with HTTP ' . $read['status'],
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $this->answer(read: $read, cards: []);
		}

		return $this->answer(read: $read, cards: $this->repoCards(body: $read['body']));
	}//end searchAnswer()

	/**
	 * The repository-search path for a topic, with the free-text term beside it.
	 *
	 * @param string $topic The discovery topic.
	 * @param string $term  The trimmed term, '' for none.
	 *
	 * @return string
	 */
	private static function path(string $topic, string $term): string {
		$query = 'topic:' . $topic;
		if ($term !== '') {
			$query .= ' ' . $term;
		}

		return '/search/repositories?q=' . rawurlencode($query) . '&sort=updated&per_page=50';
	}//end path()

	/**
	 * The answer of discoverOutcome() for a read and the cards built from it.
	 *
	 * @param array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool} $read  The read.
	 * @param array<int, array<string, mixed>>                                               $cards The cards.
	 *
	 * @return array{outcome: string, cards: array<int, array<string, mixed>>, brokerUsed: bool, rateLimited: bool, status: int}
	 */
	private function answer(array $read, array $cards): array {
		$outcome = FederatedConfigService::DISCOVERY_OK;
		if ($read['rateLimited'] === true) {
			$outcome = FederatedConfigService::DISCOVERY_RATE_LIMITED;
		} else if ($read['ok'] === false) {
			$outcome = FederatedConfigService::DISCOVERY_UNREACHABLE;
		}

		return [
			'outcome' => $outcome,
			'cards' => $cards,
			'brokerUsed' => $read['brokerUsed'],
			'rateLimited' => $read['rateLimited'],
			'status' => $read['status'],
		];
	}//end answer()

	/**
	 * GET a GitHub API path with its status: through the broker with a
	 * credential, and anonymously without one or when the broker refuses.
	 *
	 * @param string           $path   The API path (with query string).
	 * @param GitHubReadAccess $access Brokered with a credential, anonymous without one.
	 *
	 * @return array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool}
	 */
	public function read(string $path, GitHubReadAccess $access): array {
		if ($access->isBrokered() === true) {
			try {
				return $this->brokeredRead(path: $path, access: $access);
			} catch (Throwable $e) {
				$this->logger->debug(
					message: '[FederatedConfigService] broker refused a read, retrying anonymously: ' . $e->getMessage(),
					context: ['file' => __FILE__, 'line' => __LINE__]
				);
			}
		}

		return $this->anonymousRead(path: $path);
	}//end read()

	/**
	 * GET a GitHub API path through the broker, with its status.
	 *
	 * @param string           $path   The API path (with query string).
	 * @param GitHubReadAccess $access A brokered access.
	 *
	 * @return array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool}
	 */
	private function brokeredRead(string $path, GitHubReadAccess $access): array {
		$result = $this->brokeredGet(path: $path, access: $access);
		$read   = self::readResult(status: (int)($result['status'] ?? 0), body: (string)($result['body'] ?? ''));
		$read['brokerUsed'] = true;

		return $read;
	}//end brokeredRead()

	/**
	 * GET a GitHub API path anonymously, with its status; status 0 when the request failed.
	 *
	 * @param string $path The API path (with query string).
	 *
	 * @return array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool}
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	private function anonymousRead(string $path): array {
		try {
			$response = $this->transport->clientService->newClient()->get(
				(new GitHubApiBase(appConfig: $this->appConfig))->url() . $path,
				['headers' => ['Accept' => 'application/vnd.github+json'], 'http_errors' => false]
			);
			return self::readResult(status: $response->getStatusCode(), body: (string)$response->getBody());
		} catch (Throwable $e) {
			return self::readResult(status: 0, body: '');
		}
	}//end anonymousRead()

	/**
	 * A read's result from its status and body; `brokerUsed` is false until the broker path sets it.
	 *
	 * @param int    $status The HTTP status, 0 when no answer came.
	 * @param string $body   The response body.
	 *
	 * @return array{ok: bool, status: int, body: string, rateLimited: bool, brokerUsed: bool}
	 */
	private static function readResult(int $status, string $body): array {
		return [
			'ok' => ($status >= 200 && $status < 300),
			'status' => $status,
			'body' => $body,
			'rateLimited' => ($status === 403 || $status === 429),
			'brokerUsed' => false,
		];
	}//end readResult()

	/**
	 * The discovery cards of a repository-search response body; non-array items are skipped.
	 *
	 * @param string $body The response body.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function repoCards(string $body): array {
		$cards = [];
		foreach ($this->searchItems(body: $body) as $item) {
			if (is_array($item) === false) {
				continue;
			}

			$cards[] = $this->repoCard(item: $item);
		}

		return $cards;
	}//end repoCards()

	/**
	 * GET a GitHub API path: through the broker with a credential, anonymously otherwise.
	 *
	 * @param string           $path   The API path (with query string).
	 * @param GitHubReadAccess $access Brokered with a credential, anonymous without one.
	 *
	 * @return string The response body.
	 *
	 * @spec openspec/changes/federated-store-api-base/specs/federated-config-sharing/spec.md
	 */
	public function get(string $path, GitHubReadAccess $access): string {
		if ($access->isBrokered() === true) {
			return (string)($this->brokeredGet(path: $path, access: $access)['body'] ?? '');
		}

		$response = $this->transport->clientService->newClient()->get(
			(new GitHubApiBase(appConfig: $this->appConfig))->url() . $path,
			['headers' => ['Accept' => 'application/vnd.github+json'], 'http_errors' => false]
		);
		return (string)$response->getBody();
	}//end get()

	/**
	 * GET a GitHub API path through the broker, as the access's identity.
	 *
	 * @param string           $path   The API path (with query string).
	 * @param GitHubReadAccess $access A brokered access.
	 *
	 * @return array The broker's answer: status, headers and body.
	 */
	private function brokeredGet(string $path, GitHubReadAccess $access): array {
		return $this->transport->broker->request(
			credentialId: (string)$access->credentialId,
			appId: $access->identity->appId,
			method: 'GET',
			path: $path,
			headers: ['Accept' => 'application/vnd.github+json'],
			actingUserId: $access->identity->actingUserId
		);
	}//end brokeredGet()

	/**
	 * The `items` list of a repository-search response body, or [].
	 *
	 * @param string $body The response body.
	 *
	 * @return array<mixed>
	 */
	private function searchItems(string $body): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === true && isset($decoded['items']) === true && is_array($decoded['items']) === true) {
			return $decoded['items'];
		}

		return [];
	}//end searchItems()

	/**
	 * One discovery card from a repository-search item.
	 *
	 * @param array<string, mixed> $item The search item.
	 *
	 * @return array<string, mixed>
	 */
	private function repoCard(array $item): array {
		return array_merge($this->repoIdentity(item: $item), $this->repoActivity(item: $item));
	}//end repoCard()

	/**
	 * The card's naming fields: repository, name, description and link.
	 *
	 * @param array<string, mixed> $item The search item.
	 *
	 * @return array<string, mixed>
	 */
	private function repoIdentity(array $item): array {
		return [
			'repo' => (string)($item['full_name'] ?? ''),
			'name' => (string)($item['name'] ?? ''),
			'description' => (string)($item['description'] ?? ''),
			'url' => (string)($item['html_url'] ?? ''),
		];
	}//end repoIdentity()

	/**
	 * The card's activity fields: stars, last update and topics.
	 *
	 * @param array<string, mixed> $item The search item.
	 *
	 * @return array<string, mixed>
	 */
	private function repoActivity(array $item): array {
		return [
			'stars' => (int)($item['stargazers_count'] ?? 0),
			'updated' => (string)($item['updated_at'] ?? ''),
			'topics' => array_values(array_filter((array)($item['topics'] ?? []), 'is_string')),
		];
	}//end repoActivity()
}//end class
