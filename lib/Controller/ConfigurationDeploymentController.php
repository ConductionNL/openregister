<?php

/**
 * ConfigurationDeploymentController — the HTTP surface of the lifecycle.
 *
 * Open a set, draft values into it, read what it would change, approve it,
 * deploy it, read the history, roll one back, and ask why a setting has the
 * value it has.
 *
 * ADMINISTRATOR ONLY, and by the framework rather than by a check in a method
 * body. No route here carries `@NoAdminRequired`, so Nextcloud's middleware
 * refuses everybody else before the method runs. A body check beside a
 * `@NoAdminRequired` attribute is the exact mismatch the semantic-auth gate
 * exists to catch, and there is no case for an ordinary account deploying
 * instance configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ConfigDeploymentControllerServices;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftsInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationExplainer;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationKeyRegistryInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationLayerInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationScope;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentPreviewServiceInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentRefusedException;
use OCA\OpenRegister\Service\ConfigurationDeployment\DeploymentServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationAddress;
use OCA\OpenRegister\Service\ConfigurationDeployment\ConfigurationDraftTarget;

/**
 * Draft, preview, deploy, explain and roll back configuration.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A controller over the four
 * services the lifecycle is made of; each route reaches exactly one of them.
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) Twelve routes plus the
 * constructor. Each public method IS one route in appinfo/routes.php, so
 * splitting the class to get under the threshold would split the route table
 * across two controllers and gain nothing a reader can use.
 */
class ConfigurationDeploymentController extends Controller {

	/**
	 * The pending values.
	 *
	 * @var ConfigurationDraftsInterface
	 */
	private readonly ConfigurationDraftsInterface $drafts;

	/**
	 * The diff.
	 *
	 * @var DeploymentPreviewServiceInterface
	 */
	private readonly DeploymentPreviewServiceInterface $previews;

	/**
	 * The apply and the rollback.
	 *
	 * @var DeploymentServiceInterface
	 */
	private readonly DeploymentServiceInterface $deployments;

	/**
	 * The effective-configuration read.
	 *
	 * @var ConfigurationExplainer
	 */
	private readonly ConfigurationExplainer $explainer;

	/**
	 * Constructor.
	 *
	 * @param string                    $appName    The app name.
	 * @param IRequest                  $request    The request.
	 * @param ConfigDeploymentControllerServices $services The configuration deployment controller services.
	 * @param ConfigurationKeyRegistryInterface $registry   The draftable vocabulary.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		ConfigDeploymentControllerServices $services,
		private readonly ConfigurationKeyRegistryInterface $registry,
	) {
		parent::__construct(appName: $appName, request: $request);
		$this->drafts = $services->drafts;
		$this->previews = $services->previews;
		$this->deployments = $services->deployments;
		$this->explainer = $services->explainer;

	}//end __construct()

	/**
	 * GET /api/configuration/draft-sets — the sets, newest first.
	 *
	 * @return JSONResponse The sets.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function index(): JSONResponse {
		$state = $this->optional(key: 'state');
		$sets = $this->drafts->listSets(state: $state);

		return new JSONResponse(
			data: [
				'results' => array_map(static fn ($set) => $set->jsonSerialize(), $sets),
				'total' => count($sets),
				'fourEyesRequired' => $this->drafts->requiresFourEyes(),
				// Which addresses may be drafted at all. Served here so a
				// caller reads the vocabulary once instead of discovering it
				// one refusal at a time.
				'vocabulary' => $this->registry->vocabulary(),
			]
		);

	}//end index()

	/**
	 * POST /api/configuration/draft-sets — open a set.
	 *
	 * Body: `name` (required), `description` (optional).
	 *
	 * @return JSONResponse The opened set, or the refusal.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function create(): JSONResponse {
		try {
			$set = $this->drafts->openSet(
				name: (string)($this->request->getParam(key: 'name') ?? ''),
				description: $this->optional(key: 'description')
			);
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(data: $set->jsonSerialize(), statusCode: Http::STATUS_CREATED);

	}//end create()

	/**
	 * GET /api/configuration/draft-sets/{id} — one set and its pending values.
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The set, or the refusal.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function show(string $id): JSONResponse {
		try {
			$set = $this->drafts->loadSet(uuid: $id);
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(
			data: [
				'set' => $set->jsonSerialize(),
				'drafts' => $this->draftsOfSet(setUuid: $id),
			]
		);

	}//end show()

	/**
	 * The drafts of one set, serialised for the answer.
	 *
	 * @param string $setUuid The set's UUID
	 *
	 * @return array<int, mixed> The serialised drafts
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function draftsOfSet(string $setUuid): array {
		return array_map(
			static fn ($draft) => $draft->jsonSerialize(),
			$this->drafts->draftsIn(setUuid: $setUuid)
		);

	}//end draftsOfSet()

	/**
	 * POST /api/configuration/draft-sets/{id}/values — draft one value.
	 *
	 * Body: `key` (required), `value`, `layer` (defaults to instance),
	 * `layerRef`, `removes`.
	 *
	 * The live value is unchanged: REQ-CAD-001's first scenario is exactly
	 * that reading the setting after this call still returns the old value.
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The pending value, or the refusal.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function draftValue(string $id): JSONResponse {
		$target = $this->requestedDraftTarget(setUuid: $id);

		try {
			if (((bool)($this->request->getParam(key: 'removes') ?? false)) === true) {
				return new JSONResponse(
					data: $this->drafts->draftRemoval(target: $target)->jsonSerialize(),
					statusCode: Http::STATUS_CREATED
				);
			}

			$draft = $this->drafts->draftValue(target: $target, value: $this->request->getParam(key: 'value'));
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(data: $draft->jsonSerialize(), statusCode: Http::STATUS_CREATED);

	}//end draftValue()

	/**
	 * The draft target the request names: the set, plus the layer, layer reference and key.
	 *
	 * @param string $setUuid The set uuid.
	 *
	 * @return ConfigurationDraftTarget The target of the draft.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function requestedDraftTarget(string $setUuid): ConfigurationDraftTarget {
		$address = new ConfigurationAddress(
			layer: (string)($this->request->getParam(key: 'layer') ?? ConfigurationLayerInterface::INSTANCE),
			layerRef: $this->optional(key: 'layerRef'),
			configKey: (string)($this->request->getParam(key: 'key') ?? '')
		);

		return new ConfigurationDraftTarget(setUuid: $setUuid, address: $address);

	}//end requestedDraftTarget()

	/**
	 * GET /api/configuration/draft-sets/{id}/preview — what it would change.
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The diff, the refusals and the counts.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function preview(string $id): JSONResponse {
		try {
			$set = $this->drafts->loadSet(uuid: $id);
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(data: $this->previews->preview(set: $set));

	}//end preview()

	/**
	 * POST /api/configuration/draft-sets/{id}/approve — clear it for deployment.
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The approved set, or the refusal.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function approve(string $id): JSONResponse {
		try {
			return new JSONResponse(data: $this->drafts->approveSet(setUuid: $id)->jsonSerialize());
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

	}//end approve()

	/**
	 * POST /api/configuration/draft-sets/{id}/deploy — publish it as one unit.
	 *
	 * Body: `name` (optional; the set's own name is used otherwise).
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The recorded deployment, or the refusal naming the value.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function deploy(string $id): JSONResponse {
		try {
			$deployment = $this->deployments->deploy(setUuid: $id, name: $this->optional(key: 'name'));
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(data: $deployment->jsonSerialize(), statusCode: Http::STATUS_CREATED);

	}//end deploy()

	/**
	 * DELETE /api/configuration/draft-sets/{id} — abandon a set.
	 *
	 * @param string $id The set uuid.
	 *
	 * @return JSONResponse The discarded set, or the refusal.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function discard(string $id): JSONResponse {
		try {
			return new JSONResponse(data: $this->drafts->discardSet(setUuid: $id)->jsonSerialize());
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

	}//end discard()

	/**
	 * GET /api/configuration/deployments — the history, newest first.
	 *
	 * @return JSONResponse The deployments.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function deployments(): JSONResponse {
		$history = $this->deployments->history();

		return new JSONResponse(
			data: [
				'results' => array_map(static fn ($item) => $item->jsonSerialize(), $history),
				'total' => count($history),
			]
		);

	}//end deployments()

	/**
	 * GET /api/configuration/deployments/{id} — one deployment, with its values.
	 *
	 * @param string $id The deployment uuid.
	 *
	 * @return JSONResponse The deployment, or the refusal.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function deployment(string $id): JSONResponse {
		try {
			return new JSONResponse(data: $this->deployments->loadDeployment(uuid: $id)->jsonSerialize());
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

	}//end deployment()

	/**
	 * POST /api/configuration/deployments/{id}/rollback — restore its earlier values.
	 *
	 * Recorded as a NEW deployment naming the one it restores, so the history
	 * stays append-only and the broken weekend is still in it.
	 *
	 * @param string $id The deployment uuid to restore the values of.
	 *
	 * @return JSONResponse The recorded rollback, or the refusal.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function rollback(string $id): JSONResponse {
		try {
			$rollback = $this->deployments->rollback(
				deploymentUuid: $id,
				name: $this->optional(key: 'name')
			);
		} catch (DeploymentRefusedException $exception) {
			return $this->refused(exception: $exception);
		}

		return new JSONResponse(data: $rollback->jsonSerialize(), statusCode: Http::STATUS_CREATED);

	}//end rollback()

	/**
	 * GET /api/configuration/effective — which value is in effect, and why.
	 *
	 * Query: `key` (required), and optionally `register`, `bundle`, `subject`
	 * to read within a lower layer.
	 *
	 * @return JSONResponse The effective value, its layer and its deployment.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function effective(): JSONResponse {
		$configKey = trim((string)($this->request->getParam(key: 'key') ?? ''));
		if ($configKey === '') {
			return new JSONResponse(
				data: ['error' => 'invalid', 'message' => 'key is required'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new JSONResponse(
			data: $this->explainer->explain(configKey: $configKey, scope: $this->requestedScope())
		);

	}//end effective()

	/**
	 * The lower layer the request reads within: its register, bundle and subject, each optional.
	 *
	 * @return ConfigurationScope The scope to explain the value in.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function requestedScope(): ConfigurationScope {
		return new ConfigurationScope(
			register: $this->optional(key: 'register'),
			bundle: $this->optional(key: 'bundle'),
			subject: $this->optional(key: 'subject')
		);

	}//end requestedScope()

	/**
	 * A request parameter, normalised to null when absent or empty.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return string|null The value, or null.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function optional(string $key): ?string {
		$value = trim((string)($this->request->getParam(key: $key) ?? ''));
		if ($value === '') {
			return null;
		}

		return $value;

	}//end optional()

	/**
	 * The answer to a refused deployment act: the refusal's own body and status.
	 *
	 * @param DeploymentRefusedException $exception The refusal
	 *
	 * @return JSONResponse The refusal
	 */
	private function refused(DeploymentRefusedException $exception): JSONResponse {
		return new JSONResponse(
			data: $exception->toResponseBody(),
			statusCode: $exception->getStatusCode()
		);
	}//end refused()
}//end class
