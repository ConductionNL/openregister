<?php

/**
 * OpenRegister Shapes Controller
 *
 * Serves a schema's SHACL shapes document at the URL its objects advertise:
 * the generated shape unioned with the slices attached to the schema. The
 * read posture is the JSON-LD context's: an anonymous caller is served only
 * published schemas, any other schema is not found.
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

use OCA\OpenRegister\Controller\Support\SchemaDocumentAccess;
use OCA\OpenRegister\Controller\Support\ShapesControllerServices;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Shacl\ShapeTarget;
use OCA\OpenRegister\Service\Shacl\SliceRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Serves SHACL shapes documents.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
class ShapesController extends Controller {
	/**
	 * Turtle, the default serialisation.
	 */
	public const TURTLE = 'text/turtle';

	/**
	 * JSON-LD, served on `Accept: application/ld+json` or `_format=jsonld`.
	 */
	public const JSON_LD = 'application/ld+json';

	/**
	 * Who may read which schema document, and how it is cached.
	 *
	 * @var SchemaDocumentAccess
	 */
	private readonly SchemaDocumentAccess $access;

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request  The current request.
	 * @param ShapesControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly ShapesControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->access = $services->documentAccess();
	}//end __construct()

	/**
	 * Return a schema's shapes document.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema   The schema slug or identifier.
	 *
	 * @return Response The Turtle or JSON-LD document, or 404/304.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @PublicPage
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $register, string $schema): Response {
		$found = $this->visibleSchema(register: $register, schema: $schema);
		if ($found instanceof DataResponse) {
			return $found;
		}

		$mediaType = $this->mediaType();
		$headers   = $this->cacheHeaders(found: $found, mediaType: $mediaType);
		if ($this->access->matches(ifNoneMatch: $this->request->getHeader('If-None-Match'), etag: $headers['ETag']) === true) {
			return $this->notModified(headers: $headers);
		}

		$document = $this->shapesDocument(found: $found, urlRefs: [$register, $schema]);
		$body     = (string) $document->serialise(format: self::formatOf(mediaType: $mediaType));

		return self::rdfResponse(body: $body, headers: (['Content-Type' => $mediaType] + $headers));
	}//end show()

	/**
	 * The caching headers of a shapes document: its ETag per media type, the cache policy and open CORS.
	 *
	 * @param array{0: Register, 1: Schema} $found     The register and the schema.
	 * @param string                        $mediaType The media type served.
	 *
	 * @return array{ETag: string, Cache-Control: string, Access-Control-Allow-Origin: string} The headers.
	 */
	private function cacheHeaders(array $found, string $mediaType): array {
		return [
			'ETag'                        => $this->access->variantEtag(
				etag: $this->access->etag(register: $found[0], schemas: [$found[1]]),
				variant: $mediaType
			),
			'Cache-Control'               => $this->access->cacheControl(),
			'Access-Control-Allow-Origin' => '*',
		];
	}//end cacheHeaders()

	/**
	 * The 304 for an unchanged shapes document.
	 *
	 * @param array{ETag: string, Cache-Control: string} $headers The document's caching headers.
	 *
	 * @return Response The not-modified response, varying on `Accept`.
	 */
	private function notModified(array $headers): Response {
		$notModified = $this->access->notModified(etag: $headers['ETag'], cacheControl: $headers['Cache-Control']);
		$notModified->addHeader('Vary', 'Accept');

		return $notModified;
	}//end notModified()

	/**
	 * The register and the schema it holds that the caller may see, or the 404 to answer instead.
	 *
	 * @param string $register The register slug or identifier.
	 * @param string $schema   The schema slug or identifier.
	 *
	 * @return array{0: Register, 1: Schema}|DataResponse The pair, or a 404 response.
	 */
	private function visibleSchema(string $register, string $schema): array|DataResponse {
		$registerEntity = $this->access->register(register: $register);
		if ($registerEntity === null) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemaEntity = $this->access->visibleSchemaWithin(register: $registerEntity, schema: $schema);
		if ($schemaEntity instanceof DataResponse) {
			return $schemaEntity;
		}

		return [$registerEntity, $schemaEntity];
	}//end visibleSchema()

	/**
	 * The generated shape unioned with the attached slices.
	 *
	 * @param array{0: Register, 1: Schema} $found   The register and the schema.
	 * @param array{string,string}          $urlRefs The register and schema as named in the URL.
	 *
	 * @return \EasyRdf\Graph The document.
	 */
	private function shapesDocument(array $found, array $urlRefs): \EasyRdf\Graph {
		[$register, $schema] = $found;
		$shapeUrl = $this->services->urlGenerator->linkToRouteAbsolute(
			'openregister.shapes.show',
			['register' => $urlRefs[0], 'schema' => $urlRefs[1]]
		);
		$generated = $this->services->generator->forSchema(target: new ShapeTarget(schema: $schema, register: $register, shapeUrl: $shapeUrl));

		return $this->services->union->serve(generated: $generated, schema: $schema);
	}//end shapesDocument()

	/**
	 * Download one slice attached to a schema, as Turtle or JSON-LD.
	 *
	 * The slice is served as stored when the caller asks for its own format,
	 * else it is parsed and written in the requested one.
	 *
	 * @param int|string $id    The schema id, uuid or slug.
	 * @param string     $shape The slice's uuid in `configuration.shacl.shapes`.
	 *
	 * @return Response The slice, or 404 when the schema or slice is not readable.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	#[UserRateLimit(limit: 600, period: 60)]
	public function slice(int|string $id, string $shape): Response {
		$schema = $this->findSchema(id: $id);
		if ($schema === null) {
			return new DataResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		$mediaType = $this->mediaType();
		$body      = $this->readableSliceBody(schema: $schema, shape: $shape);
		if ($body === null) {
			return new DataResponse(['error' => 'Shape not found'], Http::STATUS_NOT_FOUND);
		}

		$response = self::rdfResponse(body: $body, headers: ['Content-Type' => $mediaType, 'Cache-Control' => 'private, max-age=0']);
		// DataDisplayResponse sets an inline disposition of its own after the given headers.
		$response->addHeader('Content-Disposition', 'attachment; filename="'.self::filename(shape: $shape, mediaType: $mediaType).'"');

		return $response;
	}//end slice()

	/**
	 * The schema with this id, uuid or slug, or null when there is none.
	 *
	 * @param int|string $id The schema id, uuid or slug.
	 *
	 * @return Schema|null The schema.
	 */
	private function findSchema(int|string $id): ?Schema {
		try {
			return $this->services->catalog->schemas()->find($id);
		} catch (\Exception) {
			return null;
		}
	}//end findSchema()

	/**
	 * The slice's body in the requested format, when the caller may read the schema.
	 *
	 * @param Schema $schema The schema.
	 * @param string $shape  The slice's uuid.
	 *
	 * @return string|null The body, or null when it is not readable or not there.
	 */
	private function readableSliceBody(Schema $schema, string $shape): ?string {
		if ($this->access->mayRead(schema: $schema) === false) {
			return null;
		}

		return $this->services->slices->bodyOf(
			schema: $schema,
			request: new SliceRequest(uuid: $shape, format: self::formatOf(mediaType: $this->mediaType()))
		);
	}//end readableSliceBody()

	/**
	 * The download file name of a slice in a media type.
	 *
	 * @param string $shape     The slice's uuid.
	 * @param string $mediaType The media type.
	 *
	 * @return string The URL-encoded name with its extension.
	 */
	private static function filename(string $shape, string $mediaType): string {
		$extension = 'ttl';
		if ($mediaType === self::JSON_LD) {
			$extension = 'jsonld';
		}

		return rawurlencode($shape).'.'.$extension;
	}//end filename()

	/**
	 * An RDF document response with `Vary: Accept`.
	 *
	 * @param string                $body    The serialised document.
	 * @param array<string, string> $headers The headers, `Content-Type` included.
	 *
	 * @return DataDisplayResponse The response.
	 */
	private static function rdfResponse(string $body, array $headers): DataDisplayResponse {
		return new DataDisplayResponse(
			data: $body,
			statusCode: Http::STATUS_OK,
			headers: (['Vary' => 'Accept'] + $headers)
		);
	}//end rdfResponse()

	/**
	 * The EasyRdf format name of a media type.
	 *
	 * @param string $mediaType The media type.
	 *
	 * @return string `jsonld` or `turtle`.
	 */
	private static function formatOf(string $mediaType): string {
		if ($mediaType === self::JSON_LD) {
			return 'jsonld';
		}

		return 'turtle';
	}//end formatOf()

	/**
	 * The media type the caller asked for: JSON-LD by `_format=jsonld` or an
	 * `Accept` naming it, else Turtle.
	 *
	 * @return string The media type.
	 */
	private function mediaType(): string {
		$format = $this->request->getParam('_format');
		if (is_string($format) === true && strtolower($format) === 'jsonld') {
			return self::JSON_LD;
		}

		if (str_contains(strtolower($this->request->getHeader('Accept')), self::JSON_LD) === true) {
			return self::JSON_LD;
		}

		return self::TURTLE;
	}//end mediaType()
}//end class
