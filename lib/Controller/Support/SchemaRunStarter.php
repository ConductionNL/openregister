<?php

/**
 * OpenRegister schema-run starter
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

/**
 * Starts, previews and rolls back the runs of the schema-migration routes, as the current user,
 * and answers them: 201 with an enqueued run, 422 for an invalid plan or rollback, 409 when a run is already going.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaRunStarter {
	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationDomain $domain   The revalidation and migration services.
	 * @param RetentionPlatform     $platform The job list and the user session.
	 */
	public function __construct(
		private readonly SchemaMigrationDomain $domain,
		private readonly RetentionPlatform $platform,
	) {
	}//end __construct()

	/**
	 * Start a revalidation of a schema's objects, optionally against a proposed definition.
	 *
	 * @param int                       $schemaId   The schema.
	 * @param int                       $registerId The register that holds it.
	 * @param array<string, mixed>|null $proposed   The proposed definition, or null for the current one.
	 *
	 * @return JSONResponse The enqueued run, or a 409.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function revalidate(int $schemaId, int $registerId, ?array $proposed): JSONResponse {
		try {
			$run = $this->domain->revalidationService->startRevalidation(
				request: new RevalidationRequest(schemaId: $schemaId, registerId: $registerId, proposedDefinition: $proposed),
				startedBy: $this->currentUid()
			);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end revalidate()

	/**
	 * The preview of a migration plan on a sample of the schema's objects, with the plan's rename warnings.
	 *
	 * @param MigrationStart $start  The schema, its register and the plan.
	 * @param mixed          $sample The `sample` request parameter; the service's default when absent.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function preview(MigrationStart $start, mixed $sample): JSONResponse {
		$request = new MigrationRequest(schemaId: $start->schemaId, registerId: $start->registerId, plan: $start->plan);
		$size    = (int)($sample ?? SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE);

		return new JSONResponse(
			[
				'results' => $this->domain->migrationService->previewSample(request: $request, sampleSize: $size),
				'warnings' => $this->renameWarnings(plan: $start->plan),
			]
		);
	}//end preview()

	/**
	 * Start a migration.
	 *
	 * @param MigrationStart       $start   The schema, its register and the plan.
	 * @param array<string, mixed> $options The migration options.
	 *
	 * @return JSONResponse The enqueued run, a 422 for an invalid plan, or a 409.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function migrate(MigrationStart $start, array $options): JSONResponse {
		try {
			$run = $this->domain->migrationService->startMigration(
				request: new MigrationRequest(schemaId: $start->schemaId, registerId: $start->registerId, plan: $start->plan, options: $options),
				startedBy: $this->currentUid()
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => [$e->getMessage()]], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return $this->enqueued(run: $run);
	}//end migrate()

	/**
	 * Roll a run back.
	 *
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The rollback result, a 422 when the run cannot be rolled back, or a 409.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function rollback(int $run): JSONResponse {
		try {
			$result = $this->domain->migrationService->rollback($run, $this->currentUid());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 422);
		} catch (SchemaRunConcurrencyException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 409);
		}

		return new JSONResponse($result->jsonSerialize());
	}//end rollback()

	/**
	 * The rename warnings of a plan, none when no checker is wired.
	 *
	 * @param array<int|string, mixed> $plan The plan.
	 *
	 * @return array<int, mixed>
	 */
	private function renameWarnings(array $plan): array {
		if ($this->domain->renameWarnings === null) {
			return [];
		}

		return $this->domain->renameWarnings->forPlan(plan: $plan);
	}//end renameWarnings()

	/**
	 * Queue a run's background job and answer 201 with the run.
	 *
	 * @param SchemaRun $run The run.
	 *
	 * @return JSONResponse
	 */
	private function enqueued(SchemaRun $run): JSONResponse {
		$this->platform->jobList->add(JobHandles::SCHEMA_RUN, ['run_id' => $run->getId()]);

		return new JSONResponse($run->jsonSerialize(), 201);
	}//end enqueued()

	/**
	 * The current user's id, or null without one.
	 *
	 * @return string|null
	 */
	private function currentUid(): ?string {
		$user = $this->platform->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return null;
	}//end currentUid()
}//end class
