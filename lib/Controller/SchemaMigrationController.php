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

use OCA\OpenRegister\Controller\Support\RequestIntParam;
use OCA\OpenRegister\Controller\Support\SchemaConversionPreview;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRuns;
use OCA\OpenRegister\Controller\Support\SchemaRunHistory;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for schema versioning, revalidation and migration.
 */
class SchemaMigrationController extends Controller {

	/**
	 * Starts, previews and rolls back runs.
	 *
	 * @var SchemaMigrationRuns
	 */
	private readonly SchemaMigrationRuns $runs;

	/**
	 * The changelog and run reads.
	 *
	 * @var SchemaRunHistory
	 */
	private readonly SchemaRunHistory $history;

	/**
	 * The property conversion answers.
	 *
	 * @var SchemaConversionPreview
	 */
	private readonly SchemaConversionPreview $conversions;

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
		$this->runs        = new SchemaMigrationRuns(mappers: $services->mappers, domain: $services->domain, platform: $services->platform);
		$this->history     = new SchemaRunHistory(mappers: $services->mappers, runs: $this->runs);
		$this->conversions = new SchemaConversionPreview(domain: $services->domain, schemaMapper: $services->mappers->schemaMapper, request: $request);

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
		return $this->conversions->supported();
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
		return $this->conversions->preview(id: $id);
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
		return $this->history->changelog(id: $id, request: $this->request);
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
		return $this->runs->revalidate(id: $id, proposed: $this->proposedDefinition());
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
		return $this->history->runs(id: $id, request: $this->request);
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
		return $this->history->run(id: $id, run: $run, request: $this->request);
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
		return $this->runs->previewMigration(id: $id, plan: $this->request->getParam('plan'), sampleSize: $this->sampleSize());
	}//end previewMigration()

	/**
	 * How many objects a migration preview samples.
	 *
	 * @return int The sample size.
	 */
	private function sampleSize(): int {
		return (int)($this->request->getParam('sample') ?? SchemaMigrationServiceInterface::DEFAULT_PREVIEW_SAMPLE);
	}//end sampleSize()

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
		return $this->runs->migrate(id: $id, plan: $this->request->getParam('plan'), options: $this->migrationOptions());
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
		return $this->runs->rollback(id: $id, run: $run);
	}//end rollback()
}//end class
