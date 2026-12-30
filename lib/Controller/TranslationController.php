<?php

/**
 * OpenRegister Translation Controller
 *
 * REST endpoints for the translations sidecar:
 *
 *   GET  /api/translations/search             — full-text + filters
 *   GET  /api/translations/object/{uuid}      — list slots + completeness
 *   POST /api/translations/object/{uuid}/{property}/{language}/status
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use JsonSerializable;
use OCA\OpenRegister\Controller\Support\BulkTranslation;
use OCA\OpenRegister\Controller\Support\TranslationControllerServices;
use OCA\OpenRegister\Controller\Support\TranslationFilter;
use OCA\OpenRegister\Controller\Support\TranslationSearchOptions;
use OCA\OpenRegister\Controller\Support\TranslationSearchRequest;
use OCA\OpenRegister\Controller\Support\TranslationSlot;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TranslationFilter as RowFilter;
use OCA\OpenRegister\Db\TranslationMapperInterface;
use OCA\OpenRegister\Db\TranslationSlot as RowSlot;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\BulkTranslationServiceInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Service\TranslationSearch;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationStatusServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCA\OpenRegister\Service\ObjectTranslationRequest;

/**
 * Controller for translation operations.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TranslationController extends Controller {
	/**
	 * The translation status service.
	 *
	 * @var TranslationStatusServiceInterface
	 */
	private readonly TranslationStatusServiceInterface $statusService;

	/**
	 * The translation mapper.
	 *
	 * @var TranslationMapperInterface
	 */
	private readonly TranslationMapperInterface $translationMapper;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * The bulk translation service.
	 *
	 * @var BulkTranslationServiceInterface
	 */
	private readonly BulkTranslationServiceInterface $bulkService;

	/**
	 * The object mapper.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $objectMapper;

	/**
	 * Reads the object's register, so a schema slug resolves inside it; null in a hand-built test.
	 *
	 * @var RegisterMapperInterface|null
	 */
	private readonly ?RegisterMapperInterface $registerMapper;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 * @param TranslationControllerServices $services The translation controller services.
	 */
	public function __construct(
		IRequest $request,
		TranslationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->statusService = $services->statusService;
		$this->translationMapper = $services->mappers->translationMapper;
		$this->schemaMapper = $services->mappers->schemaMapper;
		$this->bulkService = $services->bulkService;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->registerMapper = $services->mappers->registerMapper;
	}//end __construct()

	/**
	 * Search the translations sidecar.
	 *
	 * Supports the i18n-source-of-truth filters in addition to the existing
	 * status/language/object filters:
	 * - `?sourceLanguage=<bcp47>` — narrow to rows whose canonical source
	 *   language equals the given tag.
	 * - `?isOutOfDate=true` — narrow to rows in `outdated` status.
	 * - `?compareToSource=true` — return both `value` and `sourceValue`
	 *   side-by-side per matched row so editorial tooling can render the
	 *   source / target pair without a follow-up round trip.
	 *
	 * Reads its query parameters from the request (TranslationSearchRequest):
	 * `query`, `language`, `status`, `objectUuid`, `limit` (1..1000, default
	 * 100), `sourceLanguage`, `isOutOfDate` and `compareToSource`.
	 *
	 * @return JSONResponse JSON response with results and count.
	 *
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TranslationSearchRequest::fromParams() is the value object's named constructor.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-3
	 */
	public function search(): JSONResponse {
		$search = TranslationSearchRequest::fromParams(params: $this->request->getParams());

		return $this->searchRows(filter: $search->filter, options: $search->options);
	}//end search()

	/**
	 * The rows a search finds, with each row's source value when the options ask for it.
	 *
	 * @param TranslationFilter        $filter  The row filters.
	 * @param TranslationSearchOptions $options The listing and the switches.
	 *
	 * @return JSONResponse JSON response with results and count.
	 */
	private function searchRows(TranslationFilter $filter, TranslationSearchOptions $options): JSONResponse {
		if ($options->withSource() === true) {
			$rows = $this->rowsWithSource(filter: $filter, options: $options);
			return new JSONResponse(['results' => $rows, 'count' => count($rows)]);
		}

		$rows = $this->plainRows(filter: $filter, options: $options);
		return new JSONResponse(['results' => $rows, 'count' => count($rows)]);
	}//end searchRows()

	/**
	 * The rows a search finds.
	 *
	 * @param TranslationFilter        $filter  The row filters.
	 * @param TranslationSearchOptions $options The listing and the switches.
	 *
	 * @return array The rows.
	 */
	private function plainRows(TranslationFilter $filter, TranslationSearchOptions $options): array {
		return $this->statusService->search($this->translationSearch(filter: $filter, options: $options));
	}//end plainRows()

	/**
	 * The rows a search finds, each with its source value beside it.
	 *
	 * @param TranslationFilter        $filter  The row filters.
	 * @param TranslationSearchOptions $options The listing and the switches.
	 *
	 * @return array The rows.
	 */
	private function rowsWithSource(TranslationFilter $filter, TranslationSearchOptions $options): array {
		return $this->statusService->searchWithSourceValues($this->translationSearch(filter: $filter, options: $options));
	}//end rowsWithSource()

	/**
	 * The search the filters and the listing ask for.
	 *
	 * @param TranslationFilter        $filter  The row filters.
	 * @param TranslationSearchOptions $options The listing and the switches.
	 *
	 * @return TranslationSearch The search.
	 */
	private function translationSearch(TranslationFilter $filter, TranslationSearchOptions $options): TranslationSearch {
		return new TranslationSearch(
			filter: new RowFilter(
				language: $filter->language,
				status: $filter->status,
				objectUuid: $filter->objectUuid,
				sourceLanguage: $filter->sourceLanguage
			),
			query: $options->listing->search,
			limit: $options->listing->limit,
			isOutOfDate: $options->outdatedOnly()
		);
	}//end translationSearch()


	/**
	 * List every translation slot for one object + completeness summary.
	 *
	 * Query parameter `schema` (id/uuid/slug) is required to compute
	 * completeness against the schema's translatable-property total.
	 *
	 * @param string $uuid The object UUID.
	 * @param string|null $schema Optional schema ref (id/uuid/slug).
	 *
	 * @return JSONResponse JSON response with translations and completeness.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function showByObject(string $uuid, ?string $schema = null): JSONResponse {
		$rows = $this->translationMapper->findByObject($uuid);
		$serialised = array_map(fn (JsonSerializable $t) => $t->jsonSerialize(), $rows);

		return new JSONResponse(
			[
				'translations' => $serialised,
				'completeness' => $this->completenessFor(uuid: $uuid, schema: $schema),
			]
		);
	}//end showByObject()

	/**
	 * Completeness of one object against its schema, or none without a schema.
	 *
	 * @param string      $uuid   The object UUID.
	 * @param string|null $schema Optional schema ref (id/uuid/slug).
	 *
	 * @return array Completeness summary, or an empty array.
	 */
	private function completenessFor(string $uuid, ?string $schema): array {
		if ($schema === null || $schema === '') {
			return [];
		}

		$resolvedSchema = $this->resolveSchema(ref: $schema, uuid: $uuid);
		if ($resolvedSchema === null) {
			return [];
		}

		return $this->statusService->completenessForObject($uuid, $resolvedSchema);
	}//end completenessFor()

	/**
	 * Promote / change the workflow status of one translation slot.
	 *
	 * Body: `{status: "human_reviewed"}`.
	 *
	 * @param string $uuid The object UUID.
	 * @param string $property The property name.
	 * @param string $language The language code.
	 * @param string|null $status The new workflow status.
	 *
	 * @return JSONResponse JSON response with the updated row.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function setStatus(string $uuid, string $property, string $language, ?string $status = null): JSONResponse {
		return $this->setSlotStatus(slot: new TranslationSlot(uuid: $uuid, property: $property, language: $language), status: $status);
	}//end setStatus()

	/**
	 * Change the workflow status of one translation slot.
	 *
	 * @param TranslationSlot $slot   The slot the route names.
	 * @param string|null     $status The new workflow status.
	 *
	 * @return JSONResponse JSON response with the updated row.
	 */
	private function setSlotStatus(TranslationSlot $slot, ?string $status): JSONResponse {
		if ($status === null || $status === '') {
			return new JSONResponse(
				['error' => 'status is required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$row = $this->statusService->setStatus(new RowSlot(objectUuid: $slot->uuid, property: $slot->property, language: $slot->language), $status);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($row->jsonSerialize());
	}//end setSlotStatus()

	/**
	 * Bulk-translate one object's translatable properties.
	 *
	 * Translates from `from` to `to` using the configured TranslationProvider.
	 *
	 * Body: `{from: "nl", to: "en", properties?: ["title", "body"]}`.
	 * Returns `{translated: {prop: value}, skipped: {prop: reason}}`.
	 * Caller must persist the returned `translated` map onto the
	 * object to make the JSONB authoritative; the sidecar is updated
	 * in-place by the service so search sees the new translations
	 * before persistence.
	 *
	 * @param string $uuid The object UUID.
	 * @param string|null $from Source language code.
	 * @param string|null $to Target language code.
	 * @param string[]|null $properties Optional whitelist of property names.
	 *
	 * @return JSONResponse JSON response with translation result.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function bulkTranslate(
		string $uuid,
		?string $from = null,
		?string $to = null,
		?array $properties = null,
	): JSONResponse {
		return $this->translateRequested(uuid: $uuid, translation: new BulkTranslation(from: $from, to: $to, properties: $properties));
	}//end bulkTranslate()

	/**
	 * Refuse a translation without both languages, or translate the object.
	 *
	 * @param string          $uuid        The object UUID.
	 * @param BulkTranslation $translation The languages and properties asked for.
	 *
	 * @return JSONResponse The translation result, 400 or 404.
	 */
	private function translateRequested(string $uuid, BulkTranslation $translation): JSONResponse {
		if ($translation->languagesMissing() === true) {
			return new JSONResponse(['error' => 'from and to are required'], Http::STATUS_BAD_REQUEST);
		}

		return $this->translateLoaded(uuid: $uuid, translation: $translation);
	}//end translateRequested()

	/**
	 * Load the object and translate it, or answer 404.
	 *
	 * @param string          $uuid        The object UUID.
	 * @param BulkTranslation $translation The languages, both present, and the properties.
	 *
	 * @return JSONResponse The translation result, or 404.
	 */
	private function translateLoaded(string $uuid, BulkTranslation $translation): JSONResponse {
		$object = $this->loadObject(uuid: $uuid);
		if ($object === null) {
			return new JSONResponse(['error' => 'object not found', 'uuid' => $uuid], Http::STATUS_NOT_FOUND);
		}

		$result = $this->bulkService->translate(
			request: new ObjectTranslationRequest(object: $object, fromLong: $translation->from, toLong: $translation->to),
			properties: $translation->properties
		);

		return new JSONResponse(['uuid' => $uuid] + self::outcome(translation: $translation, result: $result));
	}//end translateLoaded()

	/**
	 * The languages of a translation and what it translated and skipped.
	 *
	 * @param BulkTranslation                                                            $translation The languages and the properties.
	 * @param array{skipped: array<string, string>, translated: array<string, string>} $result      The bulk service's result.
	 *
	 * @return array{from: string|null, to: string|null, translated: array<string, string>, skipped: array<string, string>}
	 */
	private static function outcome(BulkTranslation $translation, array $result): array {
		return [
			'from' => $translation->from,
			'to' => $translation->to,
			'translated' => $result['translated'],
			'skipped' => $result['skipped'],
		];
	}//end outcome()

	/**
	 * Load an object by UUID; returns null when not found.
	 *
	 * @param string $uuid The object UUID.
	 *
	 * @return ObjectEntity|null The object entity or null.
	 */
	private function loadObject(string $uuid): ?ObjectEntity {
		try {
			return $this->objectMapper->find($uuid);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (\Throwable $e) {
			return null;
		}
	}//end loadObject()

	/**
	 * Resolve a schema by id/uuid/slug; returns null when not found.
	 *
	 * A slug is looked up among the schemas of the object's own register first:
	 * slugs are unique within a register, not across the instance. An id, or a
	 * slug the register does not carry, resolves globally as before.
	 *
	 * @param string $ref  The schema reference (id/uuid/slug).
	 * @param string $uuid The object whose register scopes a slug.
	 *
	 * @return Schema|null The schema entity or null.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function resolveSchema(string $ref, string $uuid): ?Schema {
		try {
			return (new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper))
				->find(schemaRef: $ref, register: $this->registerOfSlugTarget(ref: $ref, uuid: $uuid), _rbac: false, _multitenancy: false);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (\Throwable $e) {
			return null;
		}
	}//end resolveSchema()

	/**
	 * The register of the object, read only when a slug needs it and a register reader is there.
	 *
	 * @param string $ref  The schema reference.
	 * @param string $uuid The object UUID.
	 *
	 * @return string|null The object's register id, or null.
	 */
	private function registerOfSlugTarget(string $ref, string $uuid): ?string {
		if ($this->registerMapper === null || is_numeric($ref) === true) {
			return null;
		}

		return $this->loadObject(uuid: $uuid)?->getRegister();
	}//end registerOfSlugTarget()
}//end class
