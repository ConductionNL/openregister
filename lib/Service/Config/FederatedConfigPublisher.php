<?php

/**
 * Publishes shared configuration to GitHub through the credential broker.
 *
 * The federated config engine hands this class a resolved type and a
 * destination; it makes the repository exist with the right topics, signs and
 * writes a single bundle, or commits a set of files in one tree. GitHub
 * tokens never enter it: every call goes through the broker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Writes bundles and file sets into GitHub repositories through the broker.
 *
 * @spec openspec/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigPublisher {
	/**
	 * Makes the target repository exist and carry its topics.
	 *
	 * @var BrokeredRepoSetup
	 */
	private readonly BrokeredRepoSetup $repoSetup;

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigTransport $transport     The broker and the bundle signer.
	 * @param LoggerInterface          $logger        Logs repository setup failures.
	 * @param GitHubTreeCommitter|null $treeCommitter Commits a file set; built on first use when null.
	 */
	public function __construct(
		private readonly FederatedConfigTransport $transport,
		private readonly LoggerInterface $logger,
		private readonly ?GitHubTreeCommitter $treeCommitter = null,
	) {
		$this->repoSetup = new BrokeredRepoSetup(transport: $transport, logger: $logger);
	}//end __construct()

	/**
	 * Publish many files into a GitHub repository as ONE commit (G4).
	 *
	 * Unlike {@see publish()}, which writes one bundle file with the contents
	 * API, this builds a Git Data commit on the branch tip's tree, so files
	 * outside the package survive, an existing repository can be updated
	 * (a republish, a bundle re-sync), and the new commit's sha comes back.
	 * The repository is created when absent, with the target's visibility and
	 * description; the request's topics are added to the repository's own.
	 * A request made {@see RepoFilesPublish::onlyIntoANewRepository()} refuses a
	 * repository that exists, and fails when it cannot create one, so it never
	 * writes into a repository it did not create.
	 *
	 * @param RepoFilesPublish $request The files, the message, the target and the broker credential.
	 *
	 * @return array{published: true, repo: string, branch: string, commit: string, files: int}
	 *
	 * @throws RuntimeException When the repository exists for a new-only request, cannot be created
	 *                          for one, no file is publishable, or a GitHub call fails.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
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
	 * Publish a type's selection, signed, to a target through the broker.
	 *
	 * @param IShareableConfigType $type         The type that serialises the selection.
	 * @param array                $selection    What to publish.
	 * @param ConfigPublishTarget  $target       The repository, path and branch.
	 * @param string               $credentialId The broker credential that makes the calls.
	 * @param BrokerIdentity       $identity     The app and acting user the calls are made for.
	 *
	 * @return array{published: bool, repo: string, path: string, topic: string, status: int}
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function publishTo(
		IShareableConfigType $type,
		array $selection,
		ConfigPublishTarget $target,
		string $credentialId,
		BrokerIdentity $identity
	): array {
		$destination = new BrokeredPublishTarget(target: $target, credentialId: $credentialId, identity: $identity);

		return $this->publishBundle(
			type: $type,
			request: new ConfigPublishRequest(typeId: $type->getId(), selection: $selection, destination: $destination)
		);
	}//end publishTo()

	/**
	 * Publish one bundle as its request describes.
	 *
	 * @param IShareableConfigType $type    The type that serialises the selection.
	 * @param ConfigPublishRequest $request The type, the selection and the brokered target.
	 *
	 * @return array `{published: true, repo, path, topic, status}`.
	 *
	 * @throws RuntimeException When the push fails.
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md
	 */
	public function publishBundle(IShareableConfigType $type, ConfigPublishRequest $request): array {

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
	 * The tree committer: the injected one, else one over this service's transport.
	 *
	 * @return GitHubTreeCommitter
	 */
	private function treeCommitter(): GitHubTreeCommitter {
		return ($this->treeCommitter ?? new GitHubTreeCommitter(transport: $this->transport, logger: $this->logger));
	}//end treeCommitter()
}//end class
