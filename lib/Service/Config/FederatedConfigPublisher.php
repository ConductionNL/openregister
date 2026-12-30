<?php

/**
 * Publishes bundles and file sets to GitHub through the credential broker.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Writes signed bundles and whole file sets into GitHub repositories.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
class FederatedConfigPublisher {

	/**
	 * Makes sure a target repository exists and carries the discovery topics.
	 *
	 * @var BrokeredRepoSetup
	 */
	private readonly BrokeredRepoSetup $repoSetup;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport     The credential, signing and HTTP collaborators.
	 * @param LoggerInterface          $logger        The logger.
	 * @param GitHubTreeCommitter|null $treeCommitter Commits many files at once; built from the transport when null.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly LoggerInterface $logger,
		private readonly ?GitHubTreeCommitter $treeCommitter = null,
	) {
		$this->repoSetup = new BrokeredRepoSetup(transport: $transport, logger: $logger);
	}//end __construct()

	/**
	 * Publish a type's selection to a target through the broker.
	 *
	 * @param IShareableConfigType $type         The resolved type.
	 * @param array                $selection    What to share, in the type's own terms.
	 * @param ConfigPublishTarget  $target       The repository, path and branch to write.
	 * @param string               $credentialId The broker credential that holds the GitHub token.
	 * @param BrokerIdentity       $identity     The app and acting user the broker acts for.
	 *
	 * @return array The publish result.
	 *
	 * @throws RuntimeException When GitHub refuses the write.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publish(
		IShareableConfigType $type,
		array $selection,
		ConfigPublishTarget $target,
		string $credentialId,
		BrokerIdentity $identity
	): array {
		return $this->publishBundle(
			request: new ConfigPublishRequest(
				typeId: $type->getId(),
				selection: $selection,
				destination: new BrokeredPublishTarget(target: $target, credentialId: $credentialId, identity: $identity)
			),
			type: $type
		);
	}//end publish()

	/**
	 * Publish one bundle as its request describes.
	 *
	 * @param ConfigPublishRequest $request The type, the selection and the brokered target.
	 * @param IShareableConfigType $type    The resolved type of the request.
	 *
	 * @return array `{published: true, repo, path, topic, status}`.
	 *
	 * @throws RuntimeException When the push fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publishBundle(ConfigPublishRequest $request, IShareableConfigType $type): array {
		// Make the target repo exist and carry the type's discovery topic, so a
		// freshly published config is findable via discover() (both single-config
		// and config-set repos rely on this). Best-effort: a failure here still
		// lets the contents write surface a clear error.
		$this->repoSetup->ensureRepo(destination: $request->destination);
		$this->repoSetup->setTopics(destination: $request->destination, topics: [$type->getTopic()]);

		$bundle = $this->transport->signer->sign(bundle: $type->serialise(selection: $request->selection));
		$status = $this->writeBundle(request: $request, bundle: $bundle);
		$target = $request->destination->target;

		return ['published' => true, 'repo' => $target->repo, 'path' => $target->path, 'topic' => $type->getTopic(), 'status' => $status];
	}//end publishBundle()

	/**
	 * Write the signed bundle into the target repo through the broker.
	 *
	 * The broker makes the call with the token it custodies (Doriath/NC
	 * vault); this service never sees the token. A path, never a full URL.
	 *
	 * @param ConfigPublishRequest $request The type and the brokered target.
	 * @param array                $bundle  The signed bundle.
	 *
	 * @return int The HTTP status of the write.
	 *
	 * @throws RuntimeException When the push fails.
	 */
	private function writeBundle(ConfigPublishRequest $request, array $bundle): int {
		$target = $request->destination->target;
		$result = $this->brokerCall(
			destination: $request->destination,
			call: GitHubApiCall::put(
				path: sprintf('/repos/%s/contents/%s', $target->repo, ltrim($target->path, '/')),
				body: $this->contentsBody(request: $request, bundle: $bundle)
			)
		);

		$status = (int)($result['status'] ?? 0);
		if ($status < 200 || $status >= 300) {
			throw new RuntimeException(sprintf('GitHub publish failed (%d).', $status));
		}

		return $status;
	}//end writeBundle()

	/**
	 * The contents-API request body that commits the bundle file.
	 *
	 * @param ConfigPublishRequest $request The type and the brokered target.
	 * @param array                $bundle  The signed bundle.
	 *
	 * @return string The JSON body.
	 */
	private function contentsBody(ConfigPublishRequest $request, array $bundle): string {
		return (string)json_encode(
			[
				'message' => sprintf('Publish %s configuration', $request->typeId),
				'content' => base64_encode((string)json_encode($bundle, JSON_PRETTY_PRINT)),
				'branch' => $request->destination->target->branch,
			]
		);
	}//end contentsBody()

	/**
	 * Commit a whole file set to a repository.
	 *
	 * @param RepoFilesPublish $request The files, the message and the brokered target.
	 *
	 * @return array The published repository, branch, commit and file count.
	 *
	 * @throws RuntimeException When the repository cannot be prepared or the commit fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publishFiles(RepoFilesPublish $request): array {
		$destination = $request->destination();
		$this->prepareRepository(request: $request, destination: $destination);
		$this->repoSetup->setTopics(destination: $destination, topics: $request->topics);

		$written = $this->treeCommitter()->commit(destination: $destination, files: $request->files, message: $request->message);

		return [
			'published' => true,
			'repo' => $destination->target->repo,
			'branch' => $destination->target->branch,
			'commit' => $written['commit'],
			'files' => $written['files'],
		];
	}//end publishFiles()

	/**
	 * Make sure the target repository is there: create it for a new-only request, else ensure it.
	 *
	 * @param RepoFilesPublish      $request     The publish request.
	 * @param BrokeredPublishTarget $destination Its target and broker credential.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a new-only request meets an existing repository or cannot create one.
	 */
	private function prepareRepository(RepoFilesPublish $request, BrokeredPublishTarget $destination): void {
		if ($request->requiresNewRepository() === false) {
			$this->repoSetup->ensureRepo(destination: $destination);
			return;
		}

		$repo = $destination->target->repo;
		if ($this->repoSetup->repoExists(destination: $destination) === true) {
			throw new RuntimeException(sprintf('The repository %s already exists.', $repo));
		}

		if ($this->repoSetup->createRepo(destination: $destination) === false) {
			throw new RuntimeException(sprintf('The repository %s could not be created.', $repo));
		}
	}//end prepareRepository()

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
	 * The tree committer: the injected one, else one over the transport.
	 *
	 * @return GitHubTreeCommitter
	 */
	private function treeCommitter(): GitHubTreeCommitter {
		return ($this->treeCommitter ?? new GitHubTreeCommitter(transport: $this->transport, logger: $this->logger));
	}//end treeCommitter()
}//end class
