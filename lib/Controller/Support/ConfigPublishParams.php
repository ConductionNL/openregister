<?php

/**
 * OpenRegister config publish parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCP\IRequest;

/**
 * The publish a request asks for: type, repo, path, branch and visibility.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class ConfigPublishParams {
	/**
	 * Build the reader.
	 *
	 * @param IRequest $request The publish request.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The type, repo and path of a publish, as the request gives them.
	 *
	 * @return ConfigPublishRequest
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publishRequest(): ConfigPublishRequest {
		return new ConfigPublishRequest(
			type: trim((string)$this->request->getParam('type', '')),
			target: new ConfigPublishTarget(
				repo: trim((string)$this->request->getParam('repo', '')),
				path: trim((string)$this->request->getParam('path', ''))
			)
		);
	}//end publishRequest()

	/**
	 * The target with the requested branch (main when none) and visibility.
	 *
	 * A newly created store repo is public by default; `visibility: private`
	 * makes it private (the token must have rights to create private repos).
	 *
	 * @param ConfigPublishTarget $target The repo and path.
	 *
	 * @return ConfigPublishTarget The complete target.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function withRequestedBranchAndVisibility(ConfigPublishTarget $target): ConfigPublishTarget {
		$branch = trim((string)$this->request->getParam('branch', ''));
		if ($branch === '') {
			$branch = 'main';
		}

		$private = (trim((string)$this->request->getParam('visibility', 'public')) === 'private');
		return new ConfigPublishTarget(repo: $target->repo, path: $target->path, branch: $branch, private: $private);
	}//end withRequestedBranchAndVisibility()
}//end class
