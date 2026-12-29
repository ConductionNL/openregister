<?php

/**
 * OpenRegister schema migration runs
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

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\RevalidationRequest;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Starts, previews and rolls back the runs of a schema: revalidation and
 * migration, each answered as the response the controller sends.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaMigrationRuns {

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationMappers $mappers  Schema and run lookups.
	 * @param SchemaMigrationDomain  $domain   Revalidation, migration and value reading.
	 * @param RetentionPlatform      $platform Job list and current user.
	 */
	public function __construct(
		private readonly SchemaMigrationMappers $mappers,
		private readonly SchemaMigrationDomain $domain,
		private readonly RetentionPlatform $platform,
	) {
	}//end __construct()

	/**
	 * Queue a revalidation of a schema against an optional proposed definition.
	 *
	 * @param int        $id       The schema id.
	 * @param array|null $proposed The proposed definition, or null for the current one.
	 *
	 * @return JSONResponse The queued run, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function revalidate(int $id, ?array $proposed): JSONResponse {
		$registerId = $this->registerIdFor(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		try {
			$run = $this->domain->revalidationService->startRevalidation(
				request: new RevalidationRequest(schemaId: $id, registerId: $registerId, proposedDefinition: $proposed),
				startedBy: $this->currentUid()
			);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end revalidate()

	/**
	 * Dry-run a migration plan over a sample of the schema's objects.
	 *
	 * @param int   $id         The schema id.
	 * @param mixed $plan       The plan as the request carries it.
	 * @param int   $sampleSize How many objects to sample.
	 *
	 * @return JSONResponse The sample results and warnings, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function previewMigration(int $id, mixed $plan, int $sampleSize): JSONResponse {
		$plan = $this->validPlan(id: $id, plan: $plan);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return new JSONResponse(
			[
				'results'  => $this->domain->migrationService->previewSample(
					request: new MigrationRequest(schemaId: $id, registerId: $registerId, plan: $plan),
					sampleSize: $sampleSize
				),
				'warnings' => $this->renameWarnings(plan: $plan),
			]
		);
	}//end previewMigration()

	/**
	 * Queue a migration of a schema's objects.
	 *
	 * @param int   $id      The schema id.
	 * @param mixed $plan    The plan as the request carries it.
	 * @param array $options The run options.
	 *
	 * @return JSONResponse The queued run, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function migrate(int $id, mixed $plan, array $options): JSONResponse {
		$plan = $this->requestedPlan(id: $id, plan: $plan);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		try {
			$run = $this->domain->migrationService->startMigration(
				request: new MigrationRequest(schemaId: $id, registerId: $registerId, plan: $plan, options: $options),
				startedBy: $this->currentUid()
			);
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => [$e->getMessage()]], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end migrate()

	/**
	 * Roll back one of a schema's migration runs.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The rollback result, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function rollback(int $id, int $run): JSONResponse {
		$entity = $this->runOfSchema(id: $id, run: $run);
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
	 * The run when it belongs to the schema, else the 404 refusal.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return SchemaRun|JSONResponse The run, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function runOfSchema(int $id, int $run): SchemaRun|JSONResponse {
		try {
			$entity = $this->mappers->runMapper->find($run);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Run not found'], 404);
		}

		if ($entity->getSchemaId() !== $id) {
			return new JSONResponse(['error' => 'Run does not belong to this schema'], 404);
		}

		return $entity;
	}//end runOfSchema()

	/**
	 * The plan after its shape was checked, or the 422 refusal.
	 *
	 * @param int   $id   The schema id.
	 * @param mixed $plan The plan as the request carries it.
	 *
	 * @return array|JSONResponse The valid plan, or the refusal.
	 */
	private function validPlan(int $id, mixed $plan): array|JSONResponse {
		$plan = $this->requestedPlan(id: $id, plan: $plan);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$problems = $this->domain->migrationService->validatePlan($plan);
		if (count($problems) > 0) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => $problems], 422);
		}

		return $plan;
	}//end validPlan()

	/**
	 * What a rename in the plan leaves pointing at the old name.
	 *
	 * @param array $plan The plan.
	 *
	 * @return array The warnings, none when the check is not configured.
	 */
	private function renameWarnings(array $plan): array {
		if ($this->domain->renameWarnings === null) {
			return [];
		}

		return $this->domain->renameWarnings->forPlan(plan: $plan);
	}//end renameWarnings()

	/**
	 * The 404 refusal when the schema does not exist, else null.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse|null The refusal, or null when the schema exists.
	 */
	private function missingSchema(int $id): ?JSONResponse {
		try {
			$this->mappers->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}

		return null;
	}//end missingSchema()

	/**
	 * The register holding the schema, after checking the schema exists.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or the refusal.
	 */
	private function registerIdFor(int $id): int|JSONResponse {
		$missing = $this->missingSchema(id: $id);
		if ($missing !== null) {
			return $missing;
		}

		return $this->registerIdOf(id: $id);
	}//end registerIdFor()

	/**
	 * The register holding the schema, or the 422 refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or the refusal.
	 */
	private function registerIdOf(int $id): int|JSONResponse {
		$registerId = $this->domain->objectReader->resolveRegisterId(schemaId: $id);
		if ($registerId === null) {
			return new JSONResponse(['error' => 'No register contains this schema'], 422);
		}

		return $registerId;
	}//end registerIdOf()

	/**
	 * The plan the request carries, after the schema was found.
	 *
	 * @param int   $id   The schema id.
	 * @param mixed $plan The plan as the request carries it.
	 *
	 * @return array|JSONResponse The plan, or the refusal.
	 */
	private function requestedPlan(int $id, mixed $plan): array|JSONResponse {
		$missing = $this->missingSchema(id: $id);
		if ($missing !== null) {
			return $missing;
		}

		if (is_array($plan) === false) {
			return new JSONResponse(['error' => 'A "plan" array is required'], 422);
		}

		return $plan;
	}//end requestedPlan()

	/**
	 * Hand a run to the background job and answer 201.
	 *
	 * @param SchemaRun $run The run.
	 *
	 * @return JSONResponse The run.
	 */
	private function enqueued(SchemaRun $run): JSONResponse {
		$this->platform->jobList->add(JobHandles::SCHEMA_RUN, ['run_id' => $run->getId()]);

		return new JSONResponse($run->jsonSerialize(), 201);
	}//end enqueued()

	/**
	 * The uid of the signed-in user, or null.
	 *
	 * @return string|null The uid.
	 */
	private function currentUid(): ?string {
		$user = $this->platform->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return null;
	}//end currentUid()
}//end class
