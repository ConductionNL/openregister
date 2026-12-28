<?php

/**
 * What one multi-file publish writes, where, and as whom.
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

/**
 * The files of one commit and the brokered target they are written to, for
 * {@see FederatedConfigService::publishFiles()}.
 *
 * The target's path is not used: every file carries its own path. A request
 * that must create its repository, and refuse one that already exists, says so
 * with {@see onlyIntoANewRepository()}.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class RepoFilesPublish {

	/**
	 * Whether an existing repository is refused instead of written into.
	 *
	 * @var bool
	 */
	private bool $newRepositoryOnly = false;

	/**
	 * Topics to add to the repository, keeping its own.
	 *
	 * @var array<int, string>
	 */
	private array $topics = [];

	/**
	 * Constructor.
	 *
	 * @param BrokeredPublishTarget $destination The target, the broker credential and the identity the calls name.
	 * @param RepoCommitFiles       $commit      The files and the message of the commit.
	 */
	public function __construct(
		public readonly BrokeredPublishTarget $destination,
		public readonly RepoCommitFiles $commit,
	) {
	}//end __construct()

	/**
	 * This request, refusing a repository that already exists.
	 *
	 * @return self A copy that only publishes into a repository it creates.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function onlyIntoANewRepository(): self {
		$copy = clone $this;
		$copy->newRepositoryOnly = true;

		return $copy;
	}//end onlyIntoANewRepository()

	/**
	 * This request, adding topics to the repository.
	 *
	 * @param array<int, string> $topics Topics to add, keeping the repository's own.
	 *
	 * @return self A copy that adds the topics.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function withTopics(array $topics): self {
		$copy = clone $this;
		$copy->topics = $topics;

		return $copy;
	}//end withTopics()

	/**
	 * Whether an existing repository is refused.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function requiresNewRepository(): bool {
		return $this->newRepositoryOnly;
	}//end requiresNewRepository()

	/**
	 * The topics to add to the repository.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function topics(): array {
		return $this->topics;
	}//end topics()

	/**
	 * The brokered target the calls are made against.
	 *
	 * @return BrokeredPublishTarget
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function destination(): BrokeredPublishTarget {
		return $this->destination;
	}//end destination()
}//end class
