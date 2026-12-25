<?php

/**
 * SchemaUploadController — import a class of an uploaded RDF file as a schema.
 *
 * Previews and imports one class of an uploaded Turtle or JSON-LD file through a virtual
 * upload provider. The file travels in the request body (8 MiB at most); nothing is stored
 * until the import route is called.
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

use OCA\OpenRegister\Controller\Support\SchemaProvidersControllerServices;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportRequest;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfUpload;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Upload routes of the schema import.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
 */
class SchemaUploadController extends Controller
{

    /**
     * Constructor.
     *
     * @param IRequest                         $request  The request.
     * @param SchemaProvidersControllerServices $services The preview and import services and the admin check.
     */
    public function __construct(
        IRequest $request,
        private readonly SchemaProvidersControllerServices $services,
    ) {
        parent::__construct(appName: 'openregister', request: $request);
    }//end __construct()

    /**
     * Preview an uploaded Turtle or JSON-LD file: the guarded schema, nothing written.
     *
     * @return JSONResponse The preview, or the error model (422 rdf_parse_failed with line and column).
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[NoAdminRequired]
    public function preview(): JSONResponse
    {
        $source = $this->uploadedSource();
        if ($source instanceof JSONResponse) {
            return $source;
        }

        try {
            $options = ImportOptions::fromArray(payload: $this->body());
            return new JSONResponse(data: $this->services->preview->preview(source: $source, options: $options));
        } catch (SchemaFetchException | SchemaImportException $e) {
            return $this->failureOf(exception: $e);
        }
    }//end preview()

    /**
     * Import a class of an uploaded Turtle or JSON-LD file as a schema.
     *
     * @return JSONResponse The import result, or the error model.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    #[NoAdminRequired]
    public function import(): JSONResponse
    {
        $source = $this->uploadedSource();
        if ($source instanceof JSONResponse) {
            return $source;
        }

        $request = new ProviderImportRequest(source: $source, options: ImportOptions::fromArray(payload: $this->body()));
        try {
            $user   = (string) $this->services->userSession->getUser()?->getUID();
            $result = $this->services->schemaImport->import(request: $request, userId: $user);
        } catch (SchemaFetchException | SchemaImportException $e) {
            return $this->failureOf(exception: $e);
        }

        return new JSONResponse(data: $result->toArray(), statusCode: $result->httpStatus());
    }//end import()

    /**
     * The class of the uploaded file named by `reference`, behind a virtual upload provider.
     *
     * @return SourceReference|JSONResponse The source, or the refusal.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function uploadedSource(): SourceReference|JSONResponse
    {
        $body      = $this->body();
        $reference = trim((string) ($body['reference'] ?? ''));
        $refused   = ($this->refusedForNonAdmin() ?? $this->missingReference(reference: $reference));
        if ($refused !== null) {
            return $refused;
        }

        try {
            $provider = $this->uploadProvider(body: $body);
        } catch (SchemaFetchException $e) {
            return $this->failureOf(exception: $e);
        }

        return new SourceReference(provider: $provider, reference: $reference);
    }//end uploadedSource()

    /**
     * The 403 for a caller who is not an administrator, else null.
     *
     * @return JSONResponse|null The refusal.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function refusedForNonAdmin(): ?JSONResponse
    {
        $user = $this->services->userSession->getUser();
        if ($user === null || $this->services->groupManager->isAdmin($user->getUID()) === false) {
            return $this->failure(code: 'forbidden', status: Http::STATUS_FORBIDDEN, message: 'Only administrators may create schemas.');
        }

        return null;
    }//end refusedForNonAdmin()

    /**
     * The 422 for an empty `reference`, else null.
     *
     * @param string $reference The class the request names.
     *
     * @return JSONResponse|null The refusal.
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function missingReference(string $reference): ?JSONResponse
    {
        if ($reference !== '') {
            return null;
        }

        $message = 'reference: name the class to import.';
        return $this->failure(code: 'reference_not_found', status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $message);
    }//end missingReference()

    /**
     * The virtual upload provider of the request body.
     *
     * @param array<string, mixed> $body The request body: content, fileName and format.
     *
     * @return SchemaProvider The provider.
     *
     * @throws SchemaFetchException document_too_large or rdf_parse_failed (422).
     *
     * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
     */
    private function uploadProvider(array $body): SchemaProvider
    {
        $content  = (string) ($body['content'] ?? '');
        $fileName = (string) ($body['fileName'] ?? '');
        return (new RdfUpload())->provider(body: $content, fileName: $fileName, format: (string) ($body['format'] ?? 'auto'));
    }//end uploadProvider()

    /**
     * The request parameters without the route.
     *
     * @return array<string, mixed> The body.
     */
    private function body(): array
    {
        $params = $this->request->getParams();
        unset($params['_route']);

        return $params;
    }//end body()

    /**
     * The error model of a fetch or import exception.
     *
     * @param SchemaFetchException|SchemaImportException $exception The exception.
     *
     * @return JSONResponse The error response.
     */
    private function failureOf(SchemaFetchException|SchemaImportException $exception): JSONResponse
    {
        if ($exception instanceof SchemaFetchException) {
            return new JSONResponse(data: $exception->toArray(), statusCode: $exception->httpStatus);
        }

        return $this->failure(code: 'reference_not_found', status: $exception->getHttpStatus(), message: $exception->getMessage());
    }//end failureOf()

    /**
     * The error model: code, a sentence, and the field the message names.
     *
     * @param string $code    The error code.
     * @param int    $status  The HTTP status.
     * @param string $message A sentence a person can act on.
     *
     * @return JSONResponse The error response.
     */
    private function failure(string $code, int $status, string $message): JSONResponse
    {
        $detail = [];
        if (preg_match('/^([A-Za-z0-9_.]+):/', $message, $match) === 1) {
            $detail['field'] = $match[1];
        }

        return new JSONResponse(data: ['error' => $code, 'message' => $message, 'detail' => $detail], statusCode: $status);
    }//end failure()
}//end class
