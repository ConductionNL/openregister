<?php

/**
 * Moving runs in flight onto another version of their flow.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FlowRunMigrationControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Flow\FlowRunMigrationServiceInterface;
use OCA\OpenRegister\Service\Flow\VersionRunsMigration;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuardInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;

/**
 * REST surface for moving runs between versions of their flow.
 *
 * 🔴 NEVER AUTOMATIC, AND THAT IS THE POINT. Publishing a new version of a
 * flow moves nothing. A migration is a deliberate act by a named person with
 * a reason, validated first and refused when the run has nowhere to land, so
 * it is its own endpoint pair and its own controller rather than two more
 * verbs on the read surface for runs.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class FlowRunMigrationController extends Controller {

	/**
	 * The controller's collaborators; find a run and read the migration target.
	 *
	 * @var FlowRunMigrationControllerServices
	 */
	private readonly FlowRunMigrationControllerServices $services;

	/**
	 * Who is asking.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Whether the caller may run this flow at all.
	 *
	 * @var FlowRunnableGuardInterface
	 */
	private readonly FlowRunnableGuardInterface $guard;

	/**
	 * Moves runs onto another version. Nullable; absent, the endpoints report
	 * the surface unavailable rather than migrating unvalidated.
	 *
	 * @var ?FlowRunMigrationServiceInterface
	 */
	private readonly ?FlowRunMigrationServiceInterface $migrations;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request     The request.
	 * @param FlowRunMigrationControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		FlowRunMigrationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->userSession = $services->userSession;
		$this->guard = $services->guard;
		$this->migrations = $services->migrations;
	}//end __construct()

	/**
	 * Move one run onto another version of its flow, or say what that would do.
	 *
	 * 🔴 NEVER AUTOMATIC. Publishing a version moves nothing; this is the
	 * deliberate exception, and it needs a reason, a named actor and a marking
	 * that fits. `dryRun` answers the same verdict without writing, so a UI can
	 * show an administrator what would happen before they commit.
	 *
	 * The guard is the flow's `run` right, the same one `retry` and `resume`
	 * take, because moving a run in flight is at least as consequential as
	 * re-running it.
	 *
	 * @param string $uuid The run uuid.
	 *
	 * @return JSONResponse The outcome, or a 4xx naming what stood in the way.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	#[NoAdminRequired]
	public function migrate(string $uuid): JSONResponse {
		if ($this->migrations === null) {
			// Fail CLOSED, like `refuseUnlessRunnable`: without the collaborator
			// there is no validator, and a migration that skipped validation is
			// the silent move this whole change exists to prevent.
			return $this->migrationUnavailable();
		}

		$flowId = $this->services->flowIdOfRun(uuid: $uuid);
		if ($flowId === null) {
			return new JSONResponse(['error' => 'No such run'], Http::STATUS_NOT_FOUND);
		}

		$actor = $this->authorisedActor(flowId: $flowId);
		if ($actor instanceof JSONResponse) {
			return $actor;
		}

		$outcome = $this->outcomeFor(uuid: $uuid, actorUid: $actor->getUID());

		return $this->outcomeResponse(outcome: $outcome);
	}//end migrate()


	/**
	 * The signed-in caller, once the runnable guard lets them act on the flow.
	 *
	 * @param string $flowId The flow the runs belong to.
	 *
	 * @return IUser|JSONResponse The caller, or the guard's refusal, or 401.
	 */
	private function authorisedActor(string $flowId): IUser|JSONResponse {
		$refusal = $this->guard->refusalUnlessRunnable(flowId: $flowId);
		if ($refusal !== null) {
			return $refusal;
		}

		$actor = $this->userSession->getUser();
		if ($actor === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return $actor;
	}//end authorisedActor()


	/**
	 * The answer to a single-run migration.
	 *
	 * A dry run is not a refusal even though it did not migrate, so the two
	 * are told apart before the status is chosen: answering 422 for a
	 * successful preview would make every UI treat it as a failure.
	 *
	 * @param array $outcome The preview or migration outcome.
	 *
	 * @return JSONResponse 200, or 422 when the run was not migrated.
	 */
	private function outcomeResponse(array $outcome): JSONResponse {
		if ($outcome['dryRun'] === true) {
			return new JSONResponse($outcome);
		}

		if ($outcome['migrated'] === false) {
			return new JSONResponse($outcome, Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($outcome);
	}//end outcomeResponse()

	/**
	 * Move every run pinned to one version of a flow onto another.
	 *
	 * Reports PER RUN. A bulk migration that answered only a count would leave
	 * an administrator believing every run moved, and the ones that did not are
	 * exactly the ones somebody has to go and look at.
	 *
	 * @param string $flow The flow uuid.
	 *
	 * @return JSONResponse The report, or a 4xx naming what stood in the way.
	 *
	 * @NoAdminRequired
	 *
	 * @psalm-suppress PossiblyUnusedMethod
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-runs-can-be-migrated-in-bulk-per-version
	 */
	#[NoAdminRequired]
	public function migrateRuns(string $flow): JSONResponse {
		if ($this->migrations === null) {
			return $this->migrationUnavailable();
		}

		$actor = $this->authorisedActor(flowId: $flow);
		if ($actor instanceof JSONResponse) {
			return $actor;
		}

		if (trim((string)$this->request->getParam('reason', '')) === '') {
			return self::reasonMissing();
		}

		return new JSONResponse($this->migrations->migrateRunsOfVersion(request: $this->runsMigration(flow: $flow, actor: $actor)));
	}//end migrateRuns()

	/**
	 * The 422 for a move of runs that does not say why.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-runs-can-be-migrated-in-bulk-per-version
	 */
	private static function reasonMissing(): JSONResponse {
		return new JSONResponse(
			['error' => 'Say why these runs are being moved. The reason is kept on each of them.'],
			Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end reasonMissing()

	/**
	 * The move the request asks for: the flow's runs on the source version, to the requested target.
	 *
	 * @param string $flow  The flow id.
	 * @param IUser  $actor The authorised user moving them.
	 *
	 * @return VersionRunsMigration
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-runs-can-be-migrated-in-bulk-per-version
	 */
	private function runsMigration(string $flow, IUser $actor): VersionRunsMigration {
		return new VersionRunsMigration(
			flowId: $flow,
			sourceVersion: (int)$this->request->getParam('sourceVersion', 0),
			target: $this->services->versionMigrationTarget(request: $this->request, actorUid: $actor->getUID()),
		);
	}//end runsMigration()


	/**
	 * The answer when run migration is not wired on this instance.
	 *
	 * @return JSONResponse 503
	 */
	private function migrationUnavailable(): JSONResponse {
		return new JSONResponse(
			['error' => 'Run migration is not available on this instance.'],
			Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end migrationUnavailable()
	/**
	 * Ask the service for a preview or for the write, as the request says.
	 *
	 * 🔴 THE PREVIEW AND THE WRITE ARE SEPARATE CALLS, and the branch is here
	 * rather than inside the service behind a flag. `dryRun: true` lost
	 * anywhere in the middle of a chain is a migration nobody asked for, and
	 * the answer still carries the caller's own `dryRun` back, so it reads
	 * like the preview they wanted.
	 *
	 * The node mapping (old node id to new node id) is the request's `mapping`.
	 *
	 * @param string $uuid     The run.
	 * @param string $actorUid Who asked.
	 *
	 * @return array<string, mixed> What the service answered.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md#requirement-a-run-can-be-migrated-to-another-version-explicitly-and-validated
	 */
	private function outcomeFor(string $uuid, string $actorUid): array {
		$target = $this->services->migrationTarget(request: $this->request, actorUid: $actorUid);

		if ($this->request->getParam('dryRun', false) === true) {
			return $this->migrations->preview(runUuid: $uuid, target: $target);
		}

		return $this->migrations->migrate(runUuid: $uuid, target: $target);
	}//end outcomeFor()

}//end class
