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
use OCA\OpenRegister\Controller\Support\SchemaRunGuard;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for schema versioning, revalidation and migration.
 */
class SchemaMigrationController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request.
	 * @param SchemaMigrationControllerServices $services The schema migration controller services.
	 */
	public function __construct(
		IRequest $request,
		private readonly SchemaMigrationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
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
		$limit = $this->ints()->read(name: '_limit');
		$offset = $this->ints()->read(name: '_offset');

		$entries = $this->services->mappers->changelogMapper->findBySchema(
			schemaId: $id,
			query: new ListQuery(limit: $limit ?? ListQuery::UNBOUNDED, offset: $offset)
		);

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
		return $this->migrationRuns()->revalidate(id: $id);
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
		$runs = $this->services->mappers->runMapper->findBySchema(
			schemaId: $id,
			query: new ListQuery(limit: $this->ints()->read(name: '_limit') ?? ListQuery::UNBOUNDED, offset: $this->ints()->read(name: '_offset'))
		);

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
		$entity = (new SchemaRunGuard(services: $this->services, request: $this->request))->runOfSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		$outcome = $this->request->getParam('outcome');
		if (is_string($outcome) === false) {
			$outcome = null;
		}

		$page    = new QueryPage(limit: $this->ints()->read(name: '_limit'), offset: $this->ints()->read(name: '_offset'));
		$entries = $this->services->mappers->runEntryMapper->findByRun(runId: $run, filter: new OutcomeFilter(outcome: $outcome, page: $page));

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
		return $this->migrationRuns()->preview(id: $id);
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
		return $this->migrationRuns()->migrate(id: $id);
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
		return $this->migrationRuns()->rollback(id: $id, run: $run);
	}//end rollback()

	/**
	 * The integer parameters of this request.
	 *
	 * @return RequestIntParam The reader.
	 */
	private function ints(): RequestIntParam {
		return new RequestIntParam(request: $this->request);
	}//end ints()

	/**
	 * The run answers (revalidation, migration preview, migration, rollback) for this request.
	 *
	 * @return SchemaMigrationRuns The run answers.
	 */
	private function migrationRuns(): SchemaMigrationRuns {
		return new SchemaMigrationRuns(services: $this->services, request: $this->request);
	}//end migrationRuns()

	/**
	 * The property conversion answers for this request.
	 *
	 * @return SchemaConversionPreview The conversion answers.
	 */
	private function conversionPreview(): SchemaConversionPreview {
		return new SchemaConversionPreview(domain: $this->services->domain, schemaMapper: $this->services->mappers->schemaMapper, request: $this->request);
	}//end conversionPreview()
}//end class
