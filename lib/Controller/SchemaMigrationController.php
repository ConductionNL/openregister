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

use OCA\OpenRegister\Controller\Support\SchemaConversionPreview;
use OCA\OpenRegister\Controller\Support\SchemaMigrationActions;
use OCA\OpenRegister\Controller\Support\SchemaMigrationControllerServices;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationInput;
use OCA\OpenRegister\Controller\Support\SchemaRunReads;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for schema versioning, revalidation and migration.
 */
class SchemaMigrationController extends Controller {

	/**
	 * Revalidation, migration, value reading and type conversion.
	 *
	 * @var SchemaMigrationDomain
	 */
	private readonly SchemaMigrationDomain $domain;

	/**
	 * Schema lookup for the conversion preview.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Reads the changelog, runs and one run's entries.
	 *
	 * @var SchemaRunReads
	 */
	private readonly SchemaRunReads $reads;

	/**
	 * Starts, previews and rolls back migration runs.
	 *
	 * @var SchemaMigrationActions
	 */
	private readonly SchemaMigrationActions $actions;

	/**
	 * Constructor.
	 *
	 * @param IRequest                          $request  Request.
	 * @param SchemaMigrationControllerServices $services The schema migration controller services.
	 */
	public function __construct(
		IRequest $request,
		SchemaMigrationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->domain = $services->domain;
		$this->schemaMapper = $services->mappers->schemaMapper;
		$this->reads = new SchemaRunReads(mappers: $services->mappers, request: $request);
		$input = new SchemaMigrationInput(domain: $services->domain, mappers: $services->mappers, request: $request);
		$this->actions = new SchemaMigrationActions(domain: $services->domain, platform: $services->platform, input: $input, reads: $this->reads);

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
		return $this->reads->changelog(id: $id);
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
		return $this->actions->revalidate(id: $id);
	}//end revalidate()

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
		return $this->reads->runs(id: $id);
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
		return $this->reads->run(id: $id, run: $run);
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
		return $this->actions->previewMigration(id: $id);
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
		return $this->actions->migrate(id: $id);
	}//end migrate()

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
		return $this->actions->rollback(id: $id, run: $run);
	}//end rollback()

	/**
	 * The property conversion answers for this request.
	 *
	 * @return SchemaConversionPreview The conversion preview.
	 */
	private function conversionPreview(): SchemaConversionPreview {
		return new SchemaConversionPreview(domain: $this->domain, schemaMapper: $this->schemaMapper, request: $this->request);
	}//end conversionPreview()

}//end class
