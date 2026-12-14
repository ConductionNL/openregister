<?php

/**
 * OpenRegister Migration Packs Controller
 *
 * REST CRUD for MigrationPack rows plus JSON file import/export so packs can
 * be shared between instances. Reads (`index`/`show`/`export`) are available
 * to any authenticated user — the import endpoint's `packId` parameter needs
 * to resolve a pack for any user with manage-permission on the target
 * register, not just admins. Mutations (`create`/`update`/`destroy`/`import`)
 * and the `preview` dry run are restricted to Nextcloud administrators and
 * require a CSRF token. They carry no auth attribute, so Nextcloud's own
 * middleware already admits administrators only; a user an administrator
 * delegated the OpenRegister settings section to is not admitted, because
 * packs drive imports that write without RBAC (for example stackiq's CMDB
 * import). The body check repeats the admin test as defence in depth.
 *
 * Writes that address a pack by id take that id from the route only. Nextcloud
 * merges a JSON body over the URL parameters, so a body `id` (which in a pack
 * document is the slug) would otherwise replace the route id.
 *
 * Every error answers `{"message", "error", "details"?}` (ADR-050), built by
 * MigrationPackErrorResponder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\MigrationPacksControllerServices;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\MigrationPackRefusedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackErrorResponderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackImportResult;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * MigrationPacksController handles CRUD + JSON import/export for migration packs.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
class MigrationPacksController extends Controller {
	/**
	 * The most sample rows one preview request may map.
	 *
	 * @var int
	 */
	public const MAX_PREVIEW_ROWS = MigrationPackRequestReaderInterface::MAX_PREVIEW_ROWS;

	/**
	 * Business logic.
	 *
	 * @var MigrationPackServiceInterface
	 */
	private readonly MigrationPackServiceInterface $service;

	/**
	 * Session, group manager and logger.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * Reads definitions, uploads and preview input.
	 *
	 * @var MigrationPackRequestReaderInterface
	 */
	private readonly MigrationPackRequestReaderInterface $requestReader;

	/**
	 * Builds every error response.
	 *
	 * @var MigrationPackErrorResponderInterface
	 */
	private readonly MigrationPackErrorResponderInterface $errors;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param MigrationPacksControllerServices $services The controller's collaborators.
	 *
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-pack-changes-must-be-limited-to-administrators-and-logged
	 */
	public function __construct(
		IRequest $request,
		MigrationPacksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->service = $services->service;
		$this->session = $services->session;
		$this->requestReader = $services->requestReader;
		$this->errors = $services->errors;
	}//end __construct()

	/**
	 * Resolve the current user's uid, or null when anonymous.
	 *
	 * @return ?string
	 */
	private function resolveUserId(): ?string {
		$user = $this->session->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end resolveUserId()

	/**
	 * The pack a signed-in caller asked for, or the 401 or 404 that answers instead.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return MigrationPack|JSONResponse
	 */
	private function readablePack(int $id): MigrationPack|JSONResponse {
		if ($this->resolveUserId() === null) {
			return $this->errors->notAuthenticated();
		}

		try {
			return $this->service->find(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->errors->notFound();
		}
	}//end readablePack()

	/**
	 * The refusal for a caller who may not change packs, or null for an administrator.
	 *
	 * @return JSONResponse|null 401 when nobody is signed in, 403 for a non-admin.
	 *
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-pack-changes-must-be-limited-to-administrators-and-logged
	 */
	private function refuseNonAdmin(): ?JSONResponse {
		$userId = $this->resolveUserId();
		if ($userId === null) {
			return $this->errors->notAuthenticated();
		}

		if ($this->session->groupManager->isAdmin($userId) === false) {
			return $this->errors->adminRequired();
		}

		return null;
	}//end refuseNonAdmin()

	/**
	 * List every migration pack. Any authenticated user may browse packs to
	 * pick one for an import request.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Migration packs are instance-wide reference assets, not
	 *   per-user objects: the spec's "Migration packs MUST be manageable via
	 *   admin-gated REST CRUD" requirement states that index/show/export are
	 *   "available to any authenticated user (packs are shared instance assets the
	 *   import flow must browse)" while create/update/destroy/import stay admin-only.
	 *   This method takes NO caller-supplied object id at all — it lists the whole
	 *   catalogue — so there is no object reference to scope to the caller. The
	 *   `owner` column records who authored a pack; it is not a visibility boundary
	 *   (the seeded `zgw-zaken-json` pack ships with `builtin: true` and no owner).
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		if ($this->resolveUserId() === null) {
			return $this->errors->notAuthenticated();
		}

		$packs = $this->service->findAll();
		$items = array_map(static fn ($pack) => $pack->jsonSerialize(), $packs);

		return new JSONResponse(data: ['results' => $items, 'total' => count($items)]);
	}//end index()

	/**
	 * Get a single migration pack.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt A migration pack is an instance-wide reference asset, not
	 *   a per-user object, and every authenticated user is entitled to read every
	 *   pack by spec ("index/show/export available to any authenticated user (packs
	 *   are shared instance assets the import flow must browse)"). There is no
	 *   tenancy or ownership boundary to scope $id against: a pack carries no
	 *   register, schema or organisation, and its payload is field-mapping
	 *   configuration rather than object data. Mutation (create/update/destroy/
	 *   import) IS admin-gated in this same controller.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(int $id): JSONResponse {
		$pack = $this->readablePack(id: $id);
		if ($pack instanceof JSONResponse) {
			return $pack;
		}

		return new JSONResponse(data: $pack->jsonSerialize());
	}//end show()

	/**
	 * Download a migration pack's definition as a standalone JSON file, so it
	 * can be shared with (and imported into) another instance.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Same subject as show(): the downloaded payload is the
	 *   pack's own field-mapping definition — instance-wide reference configuration
	 *   with no register, schema, organisation or object data in it — and the spec
	 *   requires export to be "available to any authenticated user (packs are shared
	 *   instance assets the import flow must browse)" so packs can round-trip
	 *   between instances. There is no per-caller scope $id could be resolved under.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function export(int $id): JSONResponse|DataDownloadResponse {
		$pack = $this->readablePack(id: $id);
		if ($pack instanceof JSONResponse) {
			return $pack;
		}

		$json = json_encode($pack->getDefinitionArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
		$filename = $pack->getPackSlug() . '.json';

		return new DataDownloadResponse($json, $filename, 'application/json');
	}//end export()

	/**
	 * Import a migration pack definition from an uploaded JSON file. Admin only.
	 * Upserts by the document's own `id` — re-importing an updated pack
	 * updates the existing row. The log line says whether the import created
	 * or replaced a pack, as reported by the write itself, and so does the
	 * status: 201 for a pack created, 200 for one replaced, so the caller can
	 * tell an administrator that a stored pack (possibly edited on this
	 * instance) was overwritten.
	 *
	 * @return JSONResponse
	 *
	 * @auth admin-only Imports write instance-wide pack definitions that drive RBAC-free imports, so only
	 *       Nextcloud administrators may call it; the body repeats the check.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	public function import(): JSONResponse {
		$refusal = $this->refuseNonAdmin();
		if ($refusal !== null) {
			return $refusal;
		}

		$userId = (string)$this->resolveUserId();
		$result = $this->importedDefinition(userId: $userId);
		if ($result instanceof JSONResponse) {
			return $result;
		}

		$this->logImport(result: $result, userId: $userId);

		return new JSONResponse(data: $result->pack->jsonSerialize(), statusCode: self::importStatus(result: $result));
	}//end import()

	/**
	 * Import the uploaded definition; a refusal or failure is answered.
	 *
	 * @param string $userId Who imports it
	 *
	 * @return MigrationPackImportResult|JSONResponse The result, or the error answer
	 */
	private function importedDefinition(string $userId): MigrationPackImportResult|JSONResponse {
		try {
			$definition = $this->requestReader->uploadedDefinition(request: $this->request);
			return $this->service->importDefinition(definition: $definition, ownerUid: $userId);
		} catch (MigrationPackRefusedException $e) {
			return $this->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->errors->unexpected(action: 'import', exception: $e);
		}
	}//end importedDefinition()

	/**
	 * The status of an import: 201 for a pack created, 200 for one replaced.
	 *
	 * @param MigrationPackImportResult $result The import result
	 *
	 * @return int The status
	 */
	private static function importStatus(MigrationPackImportResult $result): int {
		if ($result->created === true) {
			return 201;
		}

		return 200;
	}//end importStatus()

	/**
	 * Whether an import created or replaced its pack, for the log.
	 *
	 * @param MigrationPackImportResult $result The import result
	 *
	 * @return string `created` or `replaced`
	 */
	private static function importOutcome(MigrationPackImportResult $result): string {
		if ($result->created === true) {
			return 'created';
		}

		return 'replaced';
	}//end importOutcome()

	/**
	 * Record who imported which pack, and whether it was created or replaced.
	 *
	 * @param MigrationPackImportResult $result The import result
	 * @param string                    $userId Who imported it
	 *
	 * @return void
	 */
	private function logImport(MigrationPackImportResult $result, string $userId): void {
		$outcome = self::importOutcome(result: $result);
		$pack    = $result->pack;
		$this->session->logger->info(
			message: '[MigrationPacksController] Migration pack "{packSlug}" (id {packId}) imported by {userId}: {outcome}',
			context: [
				'packSlug' => $pack->getPackSlug(),
				'packId' => $pack->getId(),
				'userId' => $userId,
				'outcome' => $outcome,
				'builtin' => $pack->getBuiltin(),
			]
		);
	}//end logImport()

	/**
	 * Create a migration pack. Admin only.
	 *
	 * The body is either `{"definition": {...}}` or the pack document itself;
	 * see MigrationPackRequestReaderInterface::definition() for how the two differ.
	 *
	 * @return JSONResponse
	 *
	 * @auth admin-only Creates an instance-wide pack definition that drives RBAC-free imports, so only
	 *       Nextcloud administrators may call it; the body repeats the check.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	public function create(): JSONResponse {
		$refusal = $this->refuseNonAdmin();
		if ($refusal !== null) {
			return $refusal;
		}

		$userId = (string)$this->resolveUserId();
		$pack   = $this->createdPack(userId: $userId);
		if ($pack instanceof JSONResponse) {
			return $pack;
		}

		$this->logCreated(pack: $pack, userId: $userId);

		return new JSONResponse(data: $pack->jsonSerialize(), statusCode: 201);
	}//end create()

	/**
	 * Create a pack from the request's definition; a refusal or failure is answered.
	 *
	 * @param string $userId Who creates it
	 *
	 * @return MigrationPack|JSONResponse The pack, or the error answer
	 */
	private function createdPack(string $userId): MigrationPack|JSONResponse {
		try {
			$definition = $this->requestReader->definition(request: $this->request);
			return $this->service->create(definition: $definition, ownerUid: $userId);
		} catch (MigrationPackRefusedException $e) {
			return $this->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->errors->unexpected(action: 'create', exception: $e);
		}
	}//end createdPack()

	/**
	 * Record who updated or deleted which pack.
	 *
	 * @param MigrationPack $pack The pack
	 * @param int           $id   The pack id the route named
	 * @param string        $verb `updated` or `deleted`
	 *
	 * @return void
	 */
	private function logChanged(MigrationPack $pack, int $id, string $verb): void {
		$this->session->logger->info(
			message: '[MigrationPacksController] Migration pack "{packSlug}" (id {packId}) ' . $verb . ' by {userId}',
			context: ['packSlug' => $pack->getPackSlug(), 'packId' => $id, 'userId' => $this->resolveUserId()]
		);
	}//end logChanged()

	/**
	 * Record who created which pack.
	 *
	 * @param MigrationPack $pack   The created pack
	 * @param string        $userId Who created it
	 *
	 * @return void
	 */
	private function logCreated(MigrationPack $pack, string $userId): void {
		$this->session->logger->info(
			message: '[MigrationPacksController] Migration pack "{packSlug}" (id {packId}) created by {userId}',
			context: [
				'packSlug' => $pack->getPackSlug(),
				'packId' => $pack->getId(),
				'userId' => $userId,
				'builtin' => $pack->getBuiltin(),
			]
		);
	}//end logCreated()

	/**
	 * Update an existing migration pack. Admin only.
	 *
	 * The body is either `{"definition": {...}}` or the pack document itself.
	 * The pack row is always the one named in the route. Renaming a built-in
	 * pack is refused with 422 `builtin-slug-locked`. An envelope with
	 * `expectedUpdatedAt` (the `updatedAt` the caller read) is refused with
	 * 409 `pack-changed` when the pack was saved since.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return JSONResponse
	 *
	 * @auth admin-only Changes an instance-wide pack definition that drives RBAC-free imports, so only
	 *       Nextcloud administrators may call it; the body repeats the check.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	public function update(int $id): JSONResponse {
		$refusal = $this->refuseNonAdmin();
		if ($refusal !== null) {
			return $refusal;
		}

		$id   = $this->requestReader->routeId(request: $this->request, dispatchedId: $id);
		$pack = $this->revisedOrAnswered(id: $id);
		if ($pack instanceof JSONResponse) {
			return $pack;
		}

		$this->logChanged(pack: $pack, id: $id, verb: 'updated');

		return new JSONResponse(data: $pack->jsonSerialize());
	}//end update()

	/**
	 * Revise a pack; a missing pack, a refusal or a failure is answered.
	 *
	 * @param int $id The pack
	 *
	 * @return MigrationPack|JSONResponse The revised pack, or the error answer
	 */
	private function revisedOrAnswered(int $id): MigrationPack|JSONResponse {
		try {
			return $this->revisedPack(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->errors->notFound();
		} catch (MigrationPackRefusedException $e) {
			return $this->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->errors->unexpected(action: 'update', exception: $e, context: ['id' => $id]);
		}
	}//end revisedOrAnswered()

	/**
	 * Revise a pack with the request's definition, guarded by the updated-at the caller last saw.
	 *
	 * @param int $id The pack
	 *
	 * @return MigrationPack The revised pack
	 *
	 * @throws DoesNotExistException When the pack does not exist
	 * @throws MigrationPackRefusedException When the definition or the expected updated-at is refused
	 */
	private function revisedPack(int $id): MigrationPack {
		$definition = $this->requestReader->definition(request: $this->request);
		$expected   = $this->requestReader->expectedUpdatedAt(request: $this->request);

		return $this->service->revise(
			id: $id,
			revision: new PackRevision(definition: $definition, expectedUpdatedAt: $expected?->getTimestamp())
		);
	}//end revisedPack()

	/**
	 * Delete a migration pack. Admin only. The pack row is always the one
	 * named in the route.
	 *
	 * @param int $id The migration pack id.
	 *
	 * @return JSONResponse
	 *
	 * @auth admin-only Deletes an instance-wide pack definition that drives RBAC-free imports, so only
	 *       Nextcloud administrators may call it; the body repeats the check.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	public function destroy(int $id): JSONResponse {
		$refusal = $this->refuseNonAdmin();
		if ($refusal !== null) {
			return $refusal;
		}

		$id   = $this->requestReader->routeId(request: $this->request, dispatchedId: $id);
		$pack = $this->deletedOrAnswered(id: $id);
		if ($pack instanceof JSONResponse) {
			return $pack;
		}

		$this->logChanged(pack: $pack, id: $id, verb: 'deleted');

		return new JSONResponse(data: null, statusCode: 204);
	}//end destroy()

	/**
	 * Delete a pack; a missing pack or a failure is answered.
	 *
	 * @param int $id The pack
	 *
	 * @return MigrationPack|JSONResponse The deleted pack, or the error answer
	 */
	private function deletedOrAnswered(int $id): MigrationPack|JSONResponse {
		try {
			return $this->service->delete(id: $id);
		} catch (DoesNotExistException $e) {
			return $this->errors->notFound();
		} catch (Throwable $e) {
			return $this->errors->unexpected(action: 'delete', exception: $e, context: ['id' => $id]);
		}
	}//end deletedOrAnswered()

	/**
	 * Map sample rows through an unsaved pack definition. Admin only.
	 *
	 * Body: `{"definition": {...}, "rows": [{"<column>": "<value>"}, ...]}`
	 * with at most MAX_PREVIEW_ROWS rows and at most
	 * MigrationPackRequestReaderInterface::MAX_PREVIEW_BYTES in all. Returns
	 * `{"rows": [{"rowNumber", "data", "errors"}]}` from the same mapping
	 * engine an import uses. Nothing is stored.
	 *
	 * @return JSONResponse
	 *
	 * @auth admin-only Runs the mapping engine over caller-supplied input for the pack editor, which only
	 *       Nextcloud administrators use; the body repeats the check.
	 *
	 * @spec openspec/changes/archive/2026-12-05-migration-pack-editor-ui/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
	 */
	public function preview(): JSONResponse {
		$refusal = $this->refuseNonAdmin();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$input   = $this->requestReader->previewInput(request: $this->request);
			$results = $this->service->previewRows(definition: $input['definition'], rows: $input['rows']);
		} catch (MigrationPackRefusedException $e) {
			return $this->errors->refused(exception: $e);
		} catch (Throwable $e) {
			return $this->errors->unexpected(action: 'preview', exception: $e);
		}

		return new JSONResponse(data: ['rows' => $results]);
	}//end preview()
}//end class
