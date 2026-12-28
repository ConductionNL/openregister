<?php

/**
 * OpenRegister schema migration and revalidation runs of the schema migration endpoints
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\RevalidationRequest;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The answers of the endpoints that start, preview or roll back a schema run:
 * revalidation, migration preview, migration and rollback. A run that starts is
 * enqueued for the background job and answered as created.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaMigrationRuns {
	/**
	 * The schema, register, plan and run lookups.
	 *
	 * @var SchemaRunGuard
	 */
	private readonly SchemaRunGuard $guard;

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationControllerServices $services The schema migration controller services.
	 * @param IRequest                          $request  The request the plan, options and sample are read from.
	 */
	public function __construct(
		private readonly SchemaMigrationControllerServices $services,
		private readonly IRequest $request,
	) {
		$this->guard = new SchemaRunGuard(services: $services, request: $request);
	}//end __construct()

	/**
	 * Start a revalidation (impact-analysis) run for a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run (201), or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function revalidate(int $id): JSONResponse {
		$registerId = $this->guard->registerIdFor(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		try {
			$run = $this->services->domain->revalidationService->startRevalidation(
				request: new RevalidationRequest(schemaId: $id, registerId: $registerId, proposedDefinition: $this->arrayParam(name: 'proposedDefinition')),
				startedBy: $this->currentUid()
			);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end revalidate()

	/**
	 * Preview a migration plan against a bounded sample, with the rename warnings.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The preview, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function preview(int $id): JSONResponse {
		$plan = $this->validPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->guard->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return $this->previewSample(request: new MigrationRequest(schemaId: $id, registerId: $registerId, plan: $plan));
	}//end preview()

	/**
	 * Start a migration run over a schema's population with the requested options and enqueue it.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run (201), or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function migrate(int $id): JSONResponse {
		$request = $this->migrationRequest(id: $id);
		if ($request instanceof JSONResponse) {
			return $request;
		}

		try {
			$run = $this->services->domain->migrationService->startMigration(request: $request, startedBy: $this->currentUid());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => [$e->getMessage()]], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end migrate()

	/**
	 * Roll a migration run of the schema back.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The rollback result, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function rollback(int $id, int $run): JSONResponse {
		$entity = $this->guard->runOfSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		try {
			$result = $this->services->domain->migrationService->rollback($run, $this->currentUid());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return new JSONResponse($result->jsonSerialize());
	}//end rollback()

	/**
	 * The migration request for an existing schema in a register, with the requested options, or the refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return MigrationRequest|JSONResponse The request or the refusal.
	 */
	private function migrationRequest(int $id): MigrationRequest|JSONResponse {
		$plan = $this->guard->requestedPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->guard->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return new MigrationRequest(schemaId: $id, registerId: $registerId, plan: $plan, options: ($this->arrayParam(name: 'options') ?? []));
	}//end migrationRequest()

	/**
	 * The migration plan the caller sent, or the refusal when the schema is missing or the plan is invalid.
	 *
	 * @param int $id The schema id.
	 *
	 * @return array<string, mixed>|JSONResponse The plan or the refusal.
	 */
	private function validPlan(int $id): array|JSONResponse {
		$plan = $this->guard->requestedPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$problems = $this->services->domain->migrationService->validatePlan($plan);
		if (count($problems) > 0) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => $problems], 422);
		}

		return $plan;
	}//end validPlan()

	/**
	 * The preview of a migration on a sample of the schema's objects, with the rename warnings.
	 *
	 * @param MigrationRequest $request The migration to preview.
	 *
	 * @return JSONResponse The sample results and the warnings.
	 */
	private function previewSample(MigrationRequest $request): JSONResponse {
		$sampleSize = (int)($this->request->getParam('sample') ?? SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE);

		return new JSONResponse(
			[
				'results' => $this->services->domain->migrationService->previewSample(request: $request, sampleSize: $sampleSize),
				'warnings' => $this->renameWarnings(plan: $request->plan),
			]
		);
	}//end previewSample()

	/**
	 * The flows, notification rules and saved views that still name what the plan renames.
	 *
	 * Warnings only: the run does not rewrite them, so the administrator sees
	 * them before running. Empty when the plan renames nothing.
	 *
	 * @param array<string, mixed> $plan The migration plan.
	 *
	 * @return array<int, array<string, mixed>> The warnings.
	 */
	private function renameWarnings(array $plan): array {
		if ($this->services->domain->renameWarnings === null) {
			return [];
		}

		return $this->services->domain->renameWarnings->forPlan(plan: $plan);
	}//end renameWarnings()

	/**
	 * A request parameter that must be an array, or null when the caller sent none or something else.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<string, mixed>|null The array, or null.
	 */
	private function arrayParam(string $name): ?array {
		$value = $this->request->getParam($name);
		if (is_array($value) === false) {
			return null;
		}

		return $value;
	}//end arrayParam()

	/**
	 * Enqueue a created run for background processing and answer it as created.
	 *
	 * @param SchemaRun $run The created run.
	 *
	 * @return JSONResponse The run (201).
	 */
	private function enqueued(SchemaRun $run): JSONResponse {
		$this->services->platform->jobList->add(JobHandles::SCHEMA_RUN, ['run_id' => $run->getId()]);

		return new JSONResponse($run->jsonSerialize(), 201);
	}//end enqueued()

	/**
	 * The current user id, or null.
	 *
	 * @return string|null The user id.
	 */
	private function currentUid(): ?string {
		return $this->services->platform->userSession->getUser()?->getUID();
	}//end currentUid()
}//end class
