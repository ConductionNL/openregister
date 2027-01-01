<?php

/**
 * SchemaMigrationActions — starts, previews and rolls back schema migration runs.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\RevalidationRequest;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The write side of the schema migration API.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaMigrationActions {

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationDomain $domain   Revalidation, migration, value reading and type conversion.
	 * @param RetentionPlatform     $platform Job list, current user and logger.
	 * @param SchemaMigrationInput  $input    What the request names: schema, register, plan and options.
	 * @param SchemaRunReads        $reads    The run lookup that rollback checks against.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMigrationDomain $domain,
		private readonly RetentionPlatform $platform,
		private readonly SchemaMigrationInput $input,
		private readonly SchemaRunReads $reads,
	) {
	}//end __construct()

	/**
	 * Start a revalidation (impact-analysis) run for a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run, or an error.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function revalidate(int $id): JSONResponse {
		$registerId = $this->input->registerIdFor(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		try {
			$run = $this->domain->revalidationService->startRevalidation(
				request: new RevalidationRequest(schemaId: $id, registerId: $registerId, proposedDefinition: $this->input->proposedDefinition()),
				startedBy: $this->currentUid()
			);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end revalidate()

	/**
	 * Preview a migration plan over a sample of the schema's objects, without changing anything.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The sample results and rename warnings, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function previewMigration(int $id): JSONResponse {
		$request = $this->requestOf(id: $id, plan: $this->input->validPlan(id: $id));
		if ($request instanceof JSONResponse) {
			return $request;
		}

		return $this->preview(request: $request);
	}//end previewMigration()

	/**
	 * The migration request for a schema and its plan, without options, or the refusal of the plan or the register.
	 *
	 * @param int                $id   The schema id.
	 * @param array|JSONResponse $plan The plan, or its refusal.
	 *
	 * @return MigrationRequest|JSONResponse The request, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function requestOf(int $id, array|JSONResponse $plan): MigrationRequest|JSONResponse {
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->input->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return new MigrationRequest(schemaId: $id, registerId: $registerId, plan: $plan);
	}//end requestOf()

	/**
	 * The dry-run result of a migration on a sample of objects, with the plan's rename warnings.
	 *
	 * @param MigrationRequest $request The schema, register and plan.
	 *
	 * @return JSONResponse The sample results and the warnings.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function preview(MigrationRequest $request): JSONResponse {
		return new JSONResponse(
			[
				'results' => $this->domain->migrationService->previewSample(request: $request, sampleSize: $this->input->sampleSize()),
				'warnings' => $this->renameWarnings(plan: $request->plan),
			]
		);
	}//end preview()

	/**
	 * Start a migration run for a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function migrate(int $id): JSONResponse {
		$request = $this->requestOf(id: $id, plan: $this->input->requestedPlan(id: $id));
		if ($request instanceof JSONResponse) {
			return $request;
		}

		$run = $this->start(
			request: new MigrationRequest(schemaId: $id, registerId: $request->registerId, plan: $request->plan, options: $this->input->options())
		);
		if ($run instanceof JSONResponse) {
			return $run;
		}

		return $this->enqueued(run: $run);
	}//end migrate()

	/**
	 * Start a migration run, or the refusal: 422 for an invalid plan, 409 while another run holds the schema.
	 *
	 * @param MigrationRequest $request The schema, register, plan and options.
	 *
	 * @return SchemaRun|JSONResponse The started run, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function start(MigrationRequest $request): SchemaRun|JSONResponse {
		try {
			return $this->domain->migrationService->startMigration(request: $request, startedBy: $this->currentUid());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => [$e->getMessage()]], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}
	}//end start()

	/**
	 * Roll a finished migration run back.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The rollback result, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function rollback(int $id, int $run): JSONResponse {
		$entity = $this->reads->ofSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		try {
			$result = $this->domain->migrationService->rollback($run, $this->currentUid());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return new JSONResponse($result->jsonSerialize());
	}//end rollback()

	/**
	 * The warnings about properties a plan renames, when the rename check is configured.
	 *
	 * @param array<mixed> $plan The migration plan.
	 *
	 * @return array<mixed> The warnings.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function renameWarnings(array $plan): array {
		if ($this->domain->renameWarnings === null) {
			return [];
		}

		return $this->domain->renameWarnings->forPlan(plan: $plan);
	}//end renameWarnings()

	/**
	 * Queue the background job of a run and answer it as created.
	 *
	 * @param SchemaRun $run The started run.
	 *
	 * @return JSONResponse The run, 201.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function enqueued(SchemaRun $run): JSONResponse {
		$this->platform->jobList->add(JobHandles::SCHEMA_RUN, ['run_id' => $run->getId()]);

		return new JSONResponse($run->jsonSerialize(), 201);
	}//end enqueued()

	/**
	 * The signed-in user's id, or null without one.
	 *
	 * @return string|null The uid.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	private function currentUid(): ?string {
		$user = $this->platform->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return null;
	}//end currentUid()
}//end class
