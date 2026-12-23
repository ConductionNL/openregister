<?php

/**
 * SchemaProvidersController — the schema providers users import from.
 *
 * Lists the providers (presets DON, GGM, schema.org plus custom ones) and
 * lets an administrator add, change and remove custom providers and turn a
 * preset on or off. The list is open to every signed-in user and shows them
 * enabled providers only; every write is admin-only by the Nextcloud
 * framework default, and so is the connection test (probe). No response ever
 * carries a credential, only hasSecret. Browsing a provider's candidates is
 * open to the route and guarded in its body by the schema create right.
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
use OCA\OpenRegister\Controller\Support\SchemaProvidersControllerServices;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportRequest;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfUpload;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * REST surface of the schema provider list.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */
class SchemaProvidersController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param SchemaProvidersControllerServices $services The store, the provider import service and the admin check.
	 */
	public function __construct(
		IRequest $request,
		private readonly SchemaProvidersControllerServices $services,
	) {
		parent::__construct(appName: 'openregister', request: $request);
	}//end __construct()

	/**
	 * The providers: enabled ones for every user, disabled ones too for admins.
	 *
	 * @return JSONResponse `{results: [...]}`, never a credential; admins also get `nightlyCheck` (on, last run, counts per provider).
	 *
	 * @auth any-user The list carries no credential; non-admins see enabled providers only, filtered in this body.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$isAdmin   = $this->isAdmin();
		$providers = $this->services->store->list(includeDisabled: $isAdmin);
		$data      = ['results' => array_map(static fn (SchemaProvider $provider): array => $provider->toArray(), $providers)];
		if ($isAdmin === true) {
			$data['nightlyCheck'] = $this->services->store->nightlyCheck();
		}

		return new JSONResponse(data: $data);
	}//end index()

	/**
	 * Add a custom provider.
	 *
	 * @return JSONResponse The stored provider (201), or the error model (422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function create(): JSONResponse {
		$data = $this->body();
		if ($this->services->store->get((string)($data['id'] ?? '')) !== null) {
			return $this->failure(error: ['invalid_provider', Http::STATUS_UNPROCESSABLE_ENTITY], message: 'id: a provider with this id exists');
		}

		return $this->write(data: $data, status: Http::STATUS_CREATED);
	}//end create()

	/**
	 * Change a provider; for a preset only its enabled state and credential.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse The stored provider, or the error model (404, 422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function update(string $id): JSONResponse {
		if ($this->services->store->get($id) === null) {
			return $this->failure(error: ['provider_not_found', Http::STATUS_NOT_FOUND], message: 'There is no schema provider with this id.');
		}

		$data = $this->body();
		$data['id'] = $id;

		return $this->write(data: $data, status: Http::STATUS_OK);
	}//end update()

	/**
	 * Remove a custom provider and its credential; a preset is refused.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse 204, or the error model (404, 422).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function destroy(string $id): JSONResponse {
		try {
			$removed = $this->services->store->delete($id);
		} catch (InvalidArgumentException $e) {
			return $this->failure(error: ['invalid_provider', Http::STATUS_UNPROCESSABLE_ENTITY], message: $e->getMessage());
		}

		if ($removed === false) {
			return $this->failure(error: ['provider_not_found', Http::STATUS_NOT_FOUND], message: 'There is no schema provider with this id.');
		}

		return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
	}//end destroy()

	/**
	 * Test the connection to a provider: does it answer with what its kind expects. Never writes.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse `{reachable, message, detail}`, or the error model (404, 400, 502).
	 *
	 * @auth admin-only Nextcloud's default posture: no NoAdminRequired attribute.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
	 */
	public function probe(string $id): JSONResponse {
		$provider = $this->services->store->get($id);
		if ($provider === null) {
			return $this->failure(error: ['provider_not_found', Http::STATUS_NOT_FOUND], message: 'There is no schema provider with this id.');
		}

		try {
			$result = $this->services->providerImport->probe(provider: $provider);
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e);
		}

		return new JSONResponse(data: $result->toArray());
	}//end probe()

	/**
	 * Browse the candidates of an enabled provider: search with q, a tree node with path, page.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse `{items, upstreamVersion, q, path, page, hasMore}`, or the error model (403, 404, 400, 502).
	 *
	 * @auth any-user Guarded in this body by the create right SchemasController::create() applies (administrators today).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	#[NoAdminRequired]
	public function browse(string $id): JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		$provider = $this->enabledProvider(id: $id);
		if ($provider === null) {
			return $this->noEnabledProvider();
		}

		try {
			$result = $this->services->providerImport->browse(provider: $provider, query: BrowseQuery::fromArray(params: $this->body()));
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e);
		}

		return new JSONResponse(data: $result->toArray());
	}//end browse()

	/**
	 * Preview one reference of an enabled provider as the import would store it. Writes nothing.
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse title, description, slug, properties, required, warnings, references, license, counts; or the error model.
	 *
	 * @auth any-user Guarded in this body by the create right SchemasController::create() applies (administrators today).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	#[NoAdminRequired]
	public function preview(string $id): JSONResponse {
		$source = $this->requestedSource(id: $id);
		if ($source instanceof JSONResponse) {
			return $source;
		}

		try {
			return new JSONResponse(data: $this->services->preview->preview(source: $source, options: ImportOptions::fromArray(payload: $this->body())));
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e, importerCode: 'reference_not_found');
		}
	}//end preview()

	/**
	 * Import one reference of an enabled provider as a local schema, with its provenance.
	 *
	 * Refuses with 409 reference_plan_required while a reference is undecided and 409
	 * slug_collision while the slug is taken; nothing is written then. A schema the
	 * validator refuses is listed under dropped (422 when nothing landed, 207 when part did).
	 *
	 * @param string $id The provider id.
	 *
	 * @return JSONResponse requested, created, updated, skipped, dropped; or the error model.
	 *
	 * @auth any-user Guarded in this body by the create right SchemasController::create() applies (administrators today).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	#[NoAdminRequired]
	public function import(string $id): JSONResponse {
		$source = $this->requestedSource(id: $id);
		if ($source instanceof JSONResponse) {
			return $source;
		}

		$request = new ProviderImportRequest(source: $source, options: ImportOptions::fromArray(payload: $this->body()));
		try {
			$result = $this->services->schemaImport->import(request: $request, userId: (string) $this->services->userSession->getUser()?->getUID());
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e, importerCode: 'reference_not_found');
		}

		return new JSONResponse(data: $result->toArray(), statusCode: $result->httpStatus());
	}//end import()

	/**
	 * The provider reference a preview or import names, after the create-right check.
	 *
	 * @param string $id The provider id.
	 *
	 * @return SourceReference|JSONResponse The reference, or the 403, 404 or 422 to answer.
	 */
	private function requestedSource(string $id): SourceReference|JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		$provider = $this->enabledProvider(id: $id);
		if ($provider === null) {
			return $this->noEnabledProvider();
		}

		$source = new SourceReference(provider: $provider, reference: trim((string) ($this->body()['reference'] ?? '')));
		if ($source->reference === '') {
			$message = 'reference: name the type, class or path to import.';
			return $this->failure(error: ['reference_not_found', Http::STATUS_UNPROCESSABLE_ENTITY], message: $message);
		}

		return $source;
	}//end requestedSource()

	/**
	 * Preview an uploaded Turtle or JSON-LD file: the guarded schema, nothing written.
	 *
	 * @return JSONResponse The preview, or the error model (422 rdf_parse_failed with line and column).
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	#[NoAdminRequired]
	public function uploadPreview(): JSONResponse {
		$source = $this->uploadedSource();
		if ($source instanceof JSONResponse) {
			return $source;
		}

		try {
			return new JSONResponse(data: $this->services->preview->preview(source: $source, options: ImportOptions::fromArray(payload: $this->body())));
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e, importerCode: 'reference_not_found');
		}
	}//end uploadPreview()

	/**
	 * Import a class of an uploaded Turtle or JSON-LD file as a schema.
	 *
	 * @return JSONResponse The import result, or the error model.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	#[NoAdminRequired]
	public function uploadImport(): JSONResponse {
		$source = $this->uploadedSource();
		if ($source instanceof JSONResponse) {
			return $source;
		}

		$request = new ProviderImportRequest(source: $source, options: ImportOptions::fromArray(payload: $this->body()));
		try {
			$result = $this->services->schemaImport->import(request: $request, userId: (string) $this->services->userSession->getUser()?->getUID());
		} catch (SchemaFetchException | SchemaImportException $e) {
			return $this->readFailure(exception: $e, importerCode: 'reference_not_found');
		}

		return new JSONResponse(data: $result->toArray(), statusCode: $result->httpStatus());
	}//end uploadImport()

	/**
	 * The class of the uploaded file named by `reference`, behind a virtual upload provider.
	 *
	 * @return SourceReference|JSONResponse The source, or the refusal.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function uploadedSource(): SourceReference|JSONResponse {
		if ($this->isAdmin() === false) {
			return $this->forbidden();
		}

		$body      = $this->body();
		$reference = trim((string) ($body['reference'] ?? ''));
		if ($reference === '') {
			return $this->failure(error: ['reference_not_found', Http::STATUS_UNPROCESSABLE_ENTITY], message: 'reference: name the class to import.');
		}

		try {
			$provider = (new RdfUpload())->provider(
				body: (string) ($body['content'] ?? ''),
				fileName: (string) ($body['fileName'] ?? ''),
				format: (string) ($body['format'] ?? 'auto')
			);
		} catch (SchemaFetchException $e) {
			return $this->readFailure(exception: $e);
		}

		return new SourceReference(provider: $provider, reference: $reference);
	}//end uploadedSource()

	/**
	 * The provider with this id when it is enabled.
	 *
	 * @param string $id The provider id.
	 *
	 * @return SchemaProvider|null The provider, or null when unknown or disabled.
	 */
	private function enabledProvider(string $id): ?SchemaProvider {
		$provider = $this->services->store->get($id);
		if ($provider === null || $provider->enabled === false) {
			return null;
		}

		return $provider;
	}//end enabledProvider()

	/**
	 * 404 provider_not_found for an unknown or disabled provider.
	 *
	 * @return JSONResponse The error response.
	 */
	private function noEnabledProvider(): JSONResponse {
		return $this->failure(error: ['provider_not_found', Http::STATUS_NOT_FOUND], message: 'There is no enabled schema provider with this id.');
	}//end noEnabledProvider()

	/**
	 * 403 for a user without the schema create right.
	 *
	 * @return JSONResponse The error response.
	 */
	private function forbidden(): JSONResponse {
		return $this->failure(error: ['forbidden', Http::STATUS_FORBIDDEN], message: 'Only administrators may create schemas.');
	}//end forbidden()

	/**
	 * The error model of a failed provider read: a fetch failure keeps its code and status,
	 * an importer failure answers with its own status and the code the caller names.
	 *
	 * @param SchemaFetchException|SchemaImportException $exception The failure.
	 * @param string $importerCode The code for an importer failure: provider_not_found, or reference_not_found on preview.
	 *
	 * @return JSONResponse The error response.
	 */
	private function readFailure(SchemaFetchException|SchemaImportException $exception, string $importerCode = 'provider_not_found'): JSONResponse {
		if ($exception instanceof SchemaFetchException) {
			return new JSONResponse(data: $exception->toArray(), statusCode: $exception->httpStatus);
		}

		return $this->failure(error: [$importerCode, $exception->getHttpStatus()], message: $exception->getMessage());
	}//end readFailure()

	/**
	 * Save through the store and answer with the record or the error model.
	 *
	 * @param array<string, mixed> $data The record.
	 * @param int $status The success status.
	 *
	 * @return JSONResponse The response.
	 */
	private function write(array $data, int $status): JSONResponse {
		$secret = null;
		if (array_key_exists('secret', $data) === true) {
			$secret = (string)($data['secret'] ?? '');
		}

		unset($data['secret']);

		try {
			$provider = $this->services->store->save(data: $data, secret: $secret);
		} catch (InvalidArgumentException $e) {
			return $this->failure(error: ['invalid_provider', Http::STATUS_UNPROCESSABLE_ENTITY], message: $e->getMessage());
		}

		return new JSONResponse(data: $provider->toArray(), statusCode: $status);
	}//end write()

	/**
	 * The request body as an array, without framework routing params.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function body(): array {
		$params = $this->request->getParams();
		unset($params['_route']);

		return $params;
	}//end body()

	/**
	 * The error model of design.md section 3.4; the field named by the
	 * store's message goes in detail.field.
	 *
	 * @param array{0: string, 1: int} $error The error code and the HTTP status.
	 * @param string $message A sentence a person can act on.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failure(array $error, string $message): JSONResponse {
		[$code, $status] = $error;
		$detail = [];
		if (preg_match('/^([A-Za-z0-9_.]+):/', $message, $match) === 1) {
			$detail['field'] = $match[1];
		}

		return new JSONResponse(data: ['error' => $code, 'message' => $message, 'detail' => $detail], statusCode: $status);
	}//end failure()

	/**
	 * Whether the signed-in user is an administrator.
	 *
	 * @return bool True for an admin.
	 */
	private function isAdmin(): bool {
		$user = $this->services->userSession->getUser();

		return $user !== null && $this->services->groupManager->isAdmin($user->getUID()) === true;
	}//end isAdmin()

}//end class
