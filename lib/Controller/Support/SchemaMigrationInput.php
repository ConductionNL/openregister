<?php

/**
 * SchemaMigrationInput — the schema, register, plan and options a migration request names.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Reads and checks what a schema migration request names.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaMigrationInput {

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationDomain  $domain  Revalidation, migration, value reading and type conversion.
	 * @param SchemaMigrationMappers $mappers Schema, changelog and run lookups.
	 * @param IRequest               $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMigrationDomain $domain,
		private readonly SchemaMigrationMappers $mappers,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The proposed definition a revalidation runs against, or null for the current one.
	 *
	 * @return array<string, mixed>|null The proposed definition.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function proposedDefinition(): ?array {
		$proposed = $this->request->getParam('proposedDefinition');
		if (is_array($proposed) === false) {
			return null;
		}

		return $proposed;
	}//end proposedDefinition()

	/**
	 * How many objects a migration preview samples.
	 *
	 * @return int The sample size.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function sampleSize(): int {
		return (int)($this->request->getParam('sample') ?? SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE);
	}//end sampleSize()

	/**
	 * The options sent with a migration.
	 *
	 * @return array<string, mixed> The options, empty when none were sent.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function options(): array {
		$options = $this->request->getParam('options');
		if (is_array($options) === false) {
			return [];
		}

		return $options;
	}//end options()

	/**
	 * The schema, or the 404 when it does not exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function findSchema(int $id): Schema|JSONResponse {
		try {
			return $this->mappers->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}
	}//end findSchema()

	/**
	 * The register holding a schema that is known to exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function registerIdFor(int $id): int|JSONResponse {
		$schema = $this->findSchema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		return $this->registerIdOf(id: $id);
	}//end registerIdFor()

	/**
	 * The register holding a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or 422 when no register contains the schema.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function registerIdOf(int $id): int|JSONResponse {
		$registerId = $this->domain->objectReader->resolveRegisterId(schemaId: $id);
		if ($registerId === null) {
			return new JSONResponse(['error' => 'No register contains this schema'], 422);
		}

		return $registerId;
	}//end registerIdOf()

	/**
	 * The migration plan the request carries, once the schema is known to exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return array<mixed>|JSONResponse The plan, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function requestedPlan(int $id): array|JSONResponse {
		$schema = $this->findSchema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		$plan = $this->request->getParam('plan');
		if (is_array($plan) === false) {
			return new JSONResponse(['error' => 'A "plan" array is required'], 422);
		}

		return $plan;
	}//end requestedPlan()

	/**
	 * The requested plan, once the migration service has validated it.
	 *
	 * @param int $id The schema id.
	 *
	 * @return array<mixed>|JSONResponse The plan, or the refusal (404, 422 with the problems).
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function validPlan(int $id): array|JSONResponse {
		$plan = $this->requestedPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$problems = $this->domain->migrationService->validatePlan($plan);
		if (count($problems) > 0) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => $problems], 422);
		}

		return $plan;
	}//end validPlan()
}//end class
