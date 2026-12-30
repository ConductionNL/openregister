<?php

/**
 * Publishing configuration bundles and files to a repository.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;

/**
 * Pushes a bundle or a set of files to a publish target.
 *
 * Every method is described on the implementation of FederatedConfigServiceInterface.
 */
interface ConfigPublishingInterface {

	/**
	 * Publish a bundle to a GitHub repository, with the token supplied by the
	 * broker (Doriath). One file per bundle path via the contents API.
	 *
	 * @param string $typeId The shareable type id.
	 * @param array $selection What to share.
	 * @param ConfigPublishTarget $target Where to publish: repo, path, branch and visibility of a created repo.
	 * @param string $credentialId The broker credential id custodying the GitHub token.
	 * @param string|null $appId The app the broker calls are made for; OpenRegister when null.
	 * @param string|null $actingUserId The acting user for a sessionless call, or null.
	 *
	 * @return array `{published: true, path, status}`.
	 *
	 * @throws RuntimeException When the push fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 *
	 * @deprecated Since this release; removed in the next major. Call publishBundle() with a ConfigPublishRequest instead.
	 */
	public function publish(
		string $typeId,
		array $selection,
		ConfigPublishTarget $target,
		string $credentialId,
		?string $appId = null,
		?string $actingUserId = null
	): array;

	/**
	 * Publish one bundle as its request describes.
	 *
	 * @param ConfigPublishRequest $request The type, the selection and the brokered target.
	 *
	 * @return array `{published: true, repo, path, topic, status}`.
	 *
	 * @throws RuntimeException When the push fails.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publishBundle(ConfigPublishRequest $request): array;

	/**
	 * Publish many files into a GitHub repository as one Git Data commit on the
	 * branch tip's tree, creating the repository when absent, and return the
	 * commit sha. A request made only-into-a-new-repository refuses one that exists.
	 *
	 * @param RepoFilesPublish $request The files, the message, the target and the broker credential.
	 *
	 * @return array{published: true, repo: string, branch: string, commit: string, files: int}
	 *
	 * @throws RuntimeException When the publish cannot be made.
	 */
	public function publishFiles(RepoFilesPublish $request): array;
}//end interface
