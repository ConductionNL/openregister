<?php

/**
 * A publish of configuration to a store repository, as one request asks for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use Throwable;
use UnexpectedValueException;

/**
 * Reads a publish from the request, adds the user's chosen store credential and runs it.
 *
 * The credential is NOT taken from the request: it is the one the user selected in
 * the Configuration store settings pane, so a caller can never publish with a
 * credential they did not choose. The publish gate stays with the controller.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigPublish {

	/**
	 * User-preference key holding the chosen store GitHub credential (written by
	 * the nc-vue Configuration store settings pane via /api/preferences).
	 */
	public const CREDENTIAL_PREF = 'pref_federated-config-credential';

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigControllerServices $services The controller's collaborators.
	 * @param IRequest                          $request  The publish request.
	 */
	public function __construct(
		private readonly FederatedConfigControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Publish what the request asks for, as a user the gate already let through.
	 *
	 * @param IUser|null $user The publishing user.
	 *
	 * @return JSONResponse `{published, path, status}`, or a 4xx/5xx.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function publishAs(?IUser $user): JSONResponse {
		$publish = $this->publishRequest();
		if ($publish->isIncomplete() === true) {
			return new JSONResponse(['error' => 'A publish needs a type, repo and path.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->publishWithStoredCredential(user: $user, publish: $publish);
	}//end publishAs()

	/**
	 * The type, repo and path of a publish, as the request gives them.
	 *
	 * @return ConfigPublishRequest
	 */
	private function publishRequest(): ConfigPublishRequest {
		return new ConfigPublishRequest(
			type: trim((string)$this->request->getParam('type', '')),
			target: new ConfigPublishTarget(
				repo: trim((string)$this->request->getParam('repo', '')),
				path: trim((string)$this->request->getParam('path', ''))
			)
		);
	}//end publishRequest()

	/**
	 * Publish with the store credential the user selected, or refuse when they chose none.
	 *
	 * @param IUser|null           $user    The publishing user.
	 * @param ConfigPublishRequest $publish The type and the repo and path to publish to.
	 *
	 * @return JSONResponse The publish result, or a 4xx/5xx.
	 */
	private function publishWithStoredCredential(?IUser $user, ConfigPublishRequest $publish): JSONResponse {
		$credentialId = $this->services->config->getUserValue($user->getUID(), AppIdentity::APP_ID, self::CREDENTIAL_PREF, '');
		if ($credentialId === '') {
			return new JSONResponse(
				['error' => 'No store credential selected. Choose a GitHub credential in the Configuration store settings.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$target = $this->withRequestedBranchAndVisibility(target: $publish->target);
		return $this->runPublish(publish: new ConfigPublishRequest(type: $publish->type, target: $target), credentialId: $credentialId);
	}//end publishWithStoredCredential()

	/**
	 * The target with the requested branch (main when none) and visibility.
	 *
	 * A newly created store repo is public by default; `visibility: private`
	 * makes it private (the token must have rights to create private repos).
	 *
	 * @param ConfigPublishTarget $target The repo and path.
	 *
	 * @return ConfigPublishTarget The complete target.
	 */
	private function withRequestedBranchAndVisibility(ConfigPublishTarget $target): ConfigPublishTarget {
		$branch = trim((string)$this->request->getParam('branch', ''));
		if ($branch === '') {
			$branch = 'main';
		}

		$private = (trim((string)$this->request->getParam('visibility', 'public')) === 'private');
		return new ConfigPublishTarget(repo: $target->repo, path: $target->path, branch: $branch, private: $private);
	}//end withRequestedBranchAndVisibility()

	/**
	 * Publish the requested selection and map a failure to its status.
	 *
	 * @param ConfigPublishRequest $publish      The type and the complete target.
	 * @param string               $credentialId The user's chosen store credential.
	 *
	 * @return JSONResponse `{published, path, status}`, 404 unknown type, or 500.
	 */
	private function runPublish(ConfigPublishRequest $publish, string $credentialId): JSONResponse {
		try {
			$result = $this->services->service->publish(
				typeId: $publish->type,
				selection: (array)$this->request->getParam('selection', []),
				target: $publish->target,
				credentialId: $credentialId
			);
		} catch (UnexpectedValueException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($result);
	}//end runPublish()
}//end class
