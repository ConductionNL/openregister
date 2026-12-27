<?php

/**
 * SchemaMigrationController — REST surface for schema versioning & object
 * migration.
 *
 * Exposes the schema changelog, revalidation (impact-analysis) runs,
 * migration plan preview/execute, run status/report listing, and migration
 * rollback. Every action is admin-gated by Nextcloud framework default (no
 * `@NoAdminRequired`/`@PublicPage`): managing a schema's evolution requires
 * the same authority as editing the schema, and the SecurityMiddleware
 * rejects non-admins before the controller runs.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\MigrationStart;
use OCA\OpenRegister\Controller\Support\MigrationListParams;
use OCA\OpenRegister\Controller\Support\SchemaConversionPreview;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationLookup;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaRunStarter;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for schema versioning, revalidation and migration.
 */
class SchemaMigrationController extends Controller {

	/**
	 * Schema, changelog, run and run-entry lookups.
	 *
	 * @var SchemaMigrationMappers
	 */
	private readonly SchemaMigrationMappers $mappers;

	/**
	 * Revalidation, migration, value reading and type conversion.
	 *
	 * @var SchemaMigrationDomain
	 */
	private readonly SchemaMigrationDomain $domain;

	/**
	 * Starts, previews and rolls back the runs.
	 *
	 * @var SchemaRunStarter
	 */
	private readonly SchemaRunStarter $starter;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param SchemaMigrationControllerServices $services The schema migration controller services.
	 */
	public function __construct(
		IRequest $request,
		SchemaMigrationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->mappers = $services->mappers;
		$this->domain = $services->domain;
		$this->starter = new SchemaRunStarter(domain: $services->domain, platform: $services->platform);

	}//end __construct()

	/**
	 * The property-type conversions the system supports.
	 *
	 * Published as a list rather than implied by trial and error: an
	 * administrator planning a schema change needs to know what is possible
	 * before designing around it, and a conversion that is not on this list is
	 * refused rather than attempted (REQ-CLH-005).
	 *
	 * @return JSONResponse The supported conversions.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function conversions(): JSONResponse {
		return $this->conversionPreview()->supported();
	}//end conversions()

	/**
	 * Preview what converting one property's type would cost.
	 *
	 * Answers over the values the schema's objects actually hold: how many
	 * convert, how many do not, and a sample of the ones that do not. An
	 * unsupported conversion is refused here with its reason and nothing is
	 * attempted, which is the difference between a decision and a data-loss
	 * incident discovered months later.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The preview, or a refusal with its reason.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function previewConversion(int $id): JSONResponse {
		return $this->conversionPreview()->preview(id: $id);
	}//end previewConversion()

	/**
	 * Get a schema's classified changelog, newest-first.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The changelog entries.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function changelog(int $id): JSONResponse {
		$entries = $this->mappers->changelogMapper->findBySchema(schemaId: $id, query: $this->listParams()->listQuery());

		return new JSONResponse(['results' => array_map(static fn ($e) => $e->jsonSerialize(), $entries)]);
	}//end changelog()

	/**
	 * Start a revalidation (impact-analysis) run for a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run, or an error.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function revalidate(int $id): JSONResponse {
		$registerId = $this->lookup()->registerIdFor(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return $this->starter->revalidate(schemaId: $id, registerId: $registerId, proposed: $this->proposedDefinition());
	}//end revalidate()

	/**
	 * The proposed definition a revalidation runs against, or null for the current one.
	 *
	 * @return array<string, mixed>|null The proposed definition.
	 */
	private function proposedDefinition(): ?array {
		$proposed = $this->request->getParam('proposedDefinition');
		if (is_array($proposed) === false) {
			return null;
		}

		return $proposed;
	}//end proposedDefinition()

	/**
	 * List runs for a schema.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The runs.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function runs(int $id): JSONResponse {
		$runs = $this->mappers->runMapper->findBySchema(schemaId: $id, query: $this->listParams()->listQuery());

		return new JSONResponse(['results' => array_map(static fn ($r) => $r->jsonSerialize(), $runs)]);
	}//end runs()

	/**
	 * Get a single run's status + report (with per-object entries).
	 *
	 * @param int $id The schema id.
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The run + entries.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function run(int $id, int $run): JSONResponse {
		$entity = $this->lookup()->runOfSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		$entries = $this->mappers->runEntryMapper->findByRun(runId: $run, filter: $this->listParams()->outcomeFilter());

		$payload = $entity->jsonSerialize();
		$payload['entries'] = array_map(static fn ($e) => $e->jsonSerialize(), $entries);

		return new JSONResponse($payload);
	}//end run()

	/**
	 * Preview a migration plan against a bounded sample.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse Before/after pairs, or a plan-validation error.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function previewMigration(int $id): JSONResponse {
		$plan = $this->requestedPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$problems = $this->domain->migrationService->validatePlan($plan);
		if (count($problems) > 0) {
			return new JSONResponse(['error' => 'Invalid migration plan', 'problems' => $problems], 422);
		}

		$registerId = $this->lookup()->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		$start = new MigrationStart(schemaId: $id, registerId: $registerId, plan: $plan);
		return $this->starter->preview(start: $start, sample: $this->request->getParam('sample'));
	}//end previewMigration()

	/**
	 * Execute a migration plan over a schema's population (background).
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The created run, or an error.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function migrate(int $id): JSONResponse {
		$plan = $this->requestedPlan(id: $id);
		if ($plan instanceof JSONResponse) {
			return $plan;
		}

		$registerId = $this->lookup()->registerIdOf(id: $id);
		if ($registerId instanceof JSONResponse) {
			return $registerId;
		}

		return $this->starter->migrate(start: new MigrationStart(schemaId: $id, registerId: $registerId, plan: $plan), options: $this->migrationOptions());
	}//end migrate()

	/**
	 * The options a migration run is started with; none when the caller sent no array.
	 *
	 * @return array<string, mixed> The options.
	 */
	private function migrationOptions(): array {
		$options = $this->request->getParam('options');
		if (is_array($options) === false) {
			return [];
		}

		return $options;
	}//end migrationOptions()

	/**
	 * Roll a migration run back.
	 *
	 * @param int $id The schema id.
	 * @param int $run The migration run id.
	 *
	 * @return JSONResponse The rolled-back run, or an error.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function rollback(int $id, int $run): JSONResponse {
		$entity = $this->lookup()->runOfSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		return $this->starter->rollback(run: $run);
	}//end rollback()

	/**
	 * The schema, register and run lookups of this controller.
	 *
	 * @return SchemaMigrationLookup
	 */
	private function lookup(): SchemaMigrationLookup {
		return new SchemaMigrationLookup(mappers: $this->mappers, domain: $this->domain);
	}//end lookup()

	/**
	 * The paging and outcome filter of this request.
	 *
	 * @return MigrationListParams The reader.
	 */
	private function listParams(): MigrationListParams {
		return new MigrationListParams(request: $this->request);
	}//end listParams()

	/**
	 * The property conversion answers for this request.
	 *
	 * @return SchemaConversionPreview The conversion preview.
	 */
	private function conversionPreview(): SchemaConversionPreview {
		return new SchemaConversionPreview(domain: $this->domain, schemaMapper: $this->mappers->schemaMapper, request: $this->request);
	}//end conversionPreview()

	/**
	 * The migration plan the caller sent for an existing schema, or the refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return array<int|string, mixed>|JSONResponse The plan, or a 404/422 refusal.
	 */
	private function requestedPlan(int $id): array|JSONResponse {
		$schema = $this->lookup()->schema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		$plan = $this->request->getParam('plan');
		if (is_array($plan) === false) {
			return new JSONResponse(['error' => 'A "plan" array is required'], 422);
		}

		return $plan;
	}//end requestedPlan()
}//end class
