<?php

/**
 * OpenRegister BrokeredRepoSetup
 *
 * Before a config bundle is published into a GitHub repository through the
 * credential broker, the repository has to exist and carry the type's
 * discovery topic. Both steps are best-effort: a failure is logged and the
 * contents write that follows reports a missing repository clearly.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Ensures a publish target's repository and its discovery topics, through the broker.
 *
 * The warnings keep the service's prefix, so the logs read as before.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class BrokeredRepoSetup {
	/**
	 * Bundle the collaborators.
	 *
	 * @param FederatedConfigTransport $transport The credential broker.
	 * @param LoggerInterface          $logger    Where a best-effort step that failed is noted.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One GitHub call through the credential broker, as the destination's app and user.
	 *
	 * @param BrokeredPublishTarget $destination The broker credential and the identity to call as.
	 * @param GitHubApiCall         $call        The method, path and body of the request.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The broker's answer.
	 */
	private function brokerCall(BrokeredPublishTarget $destination, GitHubApiCall $call): array {
		return $this->transport->broker->request(
			credentialId: $destination->credentialId,
			appId: $destination->identity->appId,
			method: $call->method,
			path: $call->path,
			headers: ['Accept' => 'application/vnd.github+json'],
			body: $call->body,
			actingUserId: $destination->identity->actingUserId
		);
	}//end brokerCall()

	/**
	 * Ensure a GitHub repository exists, creating it when absent.
	 *
	 * A config store is often published into a fresh, per-set repo. Creation is
	 * best-effort: when the owner is an organisation the org-repo endpoint is
	 * used, otherwise the authenticated user's; a failure is logged, not fatal
	 * (the subsequent contents write reports a missing repo clearly).
	 *
	 * @param BrokeredPublishTarget $destination The target (its `owner/repo`, and whether a freshly created repo
	 *                                           should be private) and the broker credential.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function ensureRepo(BrokeredPublishTarget $destination): void {
		[$owner, $name] = $destination->ownerAndName();
		if ($owner === '' || $name === '') {
			return;
		}

		if ($this->repoExists(destination: $destination) === true
			|| $this->createRepo(destination: $destination) === true
		) {
			return;
		}

		$this->logger->warning(
			message: '[FederatedConfigService] could not ensure repo ' . $destination->target->repo . ' exists; relying on the write to report it.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

	}//end ensureRepo()

	/**
	 * Whether the repo answers 200; a failed lookup counts as absent.
	 *
	 * @param BrokeredPublishTarget $destination The target (`owner/repo`) and the broker credential.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function repoExists(BrokeredPublishTarget $destination): bool {
		[$owner, $name] = $destination->ownerAndName();
		try {
			$existing = $this->brokerCall(destination: $destination, call: GitHubApiCall::get(path: sprintf('/repos/%s/%s', $owner, $name)));
			return (int)($existing['status'] ?? 0) === 200;
		} catch (Throwable $e) {
			// Fall through to creation.
			return false;
		}
	}//end repoExists()

	/**
	 * Create the repo: as an org repo first, then in the authenticated user's namespace
	 * unless the target switched that fallback off.
	 *
	 * @param BrokeredPublishTarget $destination The target (`owner/repo`, privacy) and the broker credential.
	 *
	 * @return bool Whether one of the create calls answered 2xx.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function createRepo(BrokeredPublishTarget $destination): bool {
		$owner = $destination->ownerAndName()[0];
		$createPaths = [sprintf('/orgs/%s/repos', $owner)];
		if ($destination->target->allowsUserNamespaceFallback() === true) {
			$createPaths[] = '/user/repos';
		}

		foreach ($createPaths as $createPath) {
			if ($this->tryCreateRepo(createPath: $createPath, destination: $destination) === true) {
				return true;
			}
		}

		return false;
	}//end createRepo()

	/**
	 * Try one repo-create endpoint; true on a 2xx, false on any other answer or failure.
	 *
	 * @param string                $createPath  The create endpoint path.
	 * @param BrokeredPublishTarget $destination The target (name, privacy) and the broker credential.
	 *
	 * @return bool
	 */
	private function tryCreateRepo(string $createPath, BrokeredPublishTarget $destination): bool {
		try {
			$created = $this->brokerCall(destination: $destination, call: GitHubApiCall::post(path: $createPath, body: $destination->createBody()));
			$status = (int)($created['status'] ?? 0);
			return $status >= 200 && $status < 300;
		} catch (Throwable $e) {
			return false;
		}
	}//end tryCreateRepo()

	/**
	 * Add discovery topics to a repository, keeping the topics it already has (best-effort).
	 *
	 * GitHub's PUT /topics replaces the whole list, so the existing topics are
	 * read first and the union is written: publishing into an existing
	 * repository must not drop that repository's own discovery topics. A list
	 * that cannot be read counts as empty.
	 *
	 * @param BrokeredPublishTarget $destination The target (`owner/repo`) and the broker credential.
	 * @param array<int, string>    $topics      The topics to add.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function setTopics(BrokeredPublishTarget $destination, array $topics): void {
		$repo = $destination->target->repo;
		$names = array_values(array_filter(array_map('trim', $topics)));
		if ($names === []) {
			return;
		}

		try {
			$this->putTopics(destination: $destination, names: $names);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FederatedConfigService] could not set topics on ' . $repo . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

	}//end setTopics()

	/**
	 * Write the union of the new and the existing topics to the repository.
	 *
	 * @param BrokeredPublishTarget $destination The target (`owner/repo`) and the broker credential.
	 * @param array<int, string>    $names       The trimmed, non-empty new topics.
	 *
	 * @return void
	 */
	private function putTopics(BrokeredPublishTarget $destination, array $names): void {
		$merged = self::mergedTopics(topics: $names, existing: $this->existingTopics(destination: $destination));
		$this->brokerCall(
			destination: $destination,
			call: GitHubApiCall::put(
				path: sprintf('/repos/%s/topics', $destination->target->repo),
				body: (string)json_encode(['names' => $merged])
			)
		);
	}//end putTopics()

	/**
	 * The repository's current topic names, [] when they cannot be read.
	 *
	 * @param BrokeredPublishTarget $destination The target (`owner/repo`) and the broker credential.
	 *
	 * @return array<int, mixed>
	 */
	private function existingTopics(BrokeredPublishTarget $destination): array {
		try {
			$answer = $this->brokerCall(destination: $destination, call: GitHubApiCall::get(path: sprintf('/repos/%s/topics', $destination->target->repo)));
		} catch (Throwable $e) {
			return [];
		}

		$decoded = json_decode((string)($answer['body'] ?? ''), true);
		if ((int)($answer['status'] ?? 0) !== 200 || is_array($decoded['names'] ?? null) === false) {
			return [];
		}

		return $decoded['names'];
	}//end existingTopics()

	/**
	 * The new topics plus every other non-empty existing topic, once each, sorted.
	 *
	 * @param array<int, string> $topics   The topics to add.
	 * @param array<int, mixed>  $existing The repository's existing topic names.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	private static function mergedTopics(array $topics, array $existing): array {
		$names = [];
		foreach (array_merge($topics, $existing) as $name) {
			$name = trim((string)$name);
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}

		sort($names);
		return $names;
	}//end mergedTopics()
}//end class
