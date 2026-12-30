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
use EasyRdf\Graph;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Object\PermissionAsk;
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
		$this->access = new SchemaDocumentAccess(
			catalog: $services->catalog,
			userSession: $services->userSession,
			permissions: $services->permissions
		);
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

		[$registerEntity, $schemaEntity] = $found;
		$mediaType    = $this->mediaType();
		$cacheControl = $this->access->cacheControl();
		$etag         = $this->access->etag(register: $registerEntity, schemas: [$schemaEntity], variant: $mediaType);
		if (SchemaDocumentAccess::matches(ifNoneMatch: $this->request->getHeader('If-None-Match'), etag: $etag) === true) {
			$notModified = SchemaDocumentAccess::notModified(etag: $etag, cacheControl: $cacheControl);
			$notModified->addHeader('Vary', 'Accept');
			return $notModified;
		}

		$document = $this->shapesDocument(register: $registerEntity, schema: $schemaEntity, urlRefs: [$register, $schema]);
		$headers  = ['ETag' => $etag, 'Cache-Control' => $cacheControl, 'Access-Control-Allow-Origin' => '*'];

		$body     = (string) $document->serialise(format: self::formatOf(mediaType: $mediaType));

		return self::rdfResponse(body: $body, mediaType: $mediaType, headers: $headers);
	}//end show()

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
	 * @param Register             $register The register.
	 * @param Schema               $schema   The schema.
	 * @param array{string,string} $urlRefs  The register and schema as named in the URL.
	 *
	 * @return Graph The document.
	 */
	private function shapesDocument(Register $register, Schema $schema, array $urlRefs): Graph {
		$shapeUrl = $this->services->urlGenerator->linkToRouteAbsolute(
			'openregister.shapes.show',
			['register' => $urlRefs[0], 'schema' => $urlRefs[1]]
		);
		$generated = $this->services->generator->forSchema(schema: $schema, register: $register, shapeUrl: $shapeUrl);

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
		try {
			$schema = $this->services->catalog->schemas()->find($id);
		} catch (\Exception $e) {
			return new DataResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		$slice = null;
		if ($this->mayRead(schema: $schema) === true) {
			$slice = self::sliceOf(schema: $schema, uuid: $shape);
		}

		if ($slice === null) {
			return new DataResponse(['error' => 'Shape not found'], Http::STATUS_NOT_FOUND);
		}

		$mediaType = $this->mediaType();
		$response  = self::rdfResponse(
			body: self::sliceBody(slice: $slice, format: self::formatOf(mediaType: $mediaType)),
			mediaType: $mediaType,
			headers: ['Cache-Control' => 'private, max-age=0']
		);
		// DataDisplayResponse sets an inline disposition of its own after the given headers.
		$extension = 'ttl';
		if ($mediaType === self::JSON_LD) {
			$extension = 'jsonld';
		}

		$response->addHeader('Content-Disposition', 'attachment; filename="'.rawurlencode($shape).'.'.$extension.'"');

		return $response;
	}//end slice()

	/**
	 * A slice's body in the requested format: as stored, or parsed and rewritten.
	 *
	 * @param array{body: string, format: string} $slice  The slice.
	 * @param string                              $format `turtle` or `jsonld`.
	 *
	 * @return string The body.
	 */
	private static function sliceBody(array $slice, string $format): string {
		if ($slice['format'] === $format) {
			return $slice['body'];
		}

		$graph = new Graph();
		$graph->parse(data: $slice['body'], format: $slice['format']);

		return (string) $graph->serialise(format: $format);
	}//end sliceBody()

	/**
	 * An RDF document response with its media type and `Vary: Accept`.
	 *
	 * @param string                $body      The serialised document.
	 * @param string                $mediaType The media type.
	 * @param array<string, string> $headers   Further headers.
	 *
	 * @return DataDisplayResponse The response.
	 */
	private static function rdfResponse(string $body, string $mediaType, array $headers): DataDisplayResponse {
		return new DataDisplayResponse(
			data: $body,
			statusCode: Http::STATUS_OK,
			headers: (['Content-Type' => $mediaType, 'Vary' => 'Accept'] + $headers)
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
	 * Whether the caller holds the read right on the schema; a check that fails refuses.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when the schema may be read.
	 */
	private function mayRead(Schema $schema): bool {
		try {
			return $this->services->permissions->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read'));
		} catch (\Throwable $e) {
			return false;
		}
	}//end mayRead()

	/**
	 * The attached slice with this uuid and a body, or null.
	 *
	 * @param Schema $schema The schema.
	 * @param string $uuid   The slice's uuid.
	 *
	 * @return array{body: string, format: string}|null The slice.
	 */
	private static function sliceOf(Schema $schema, string $uuid): ?array {
		$shapes = (($schema->getConfiguration() ?? [])['shacl']['shapes'] ?? []);
		if (is_array($shapes) === false) {
			return null;
		}

		foreach ($shapes as $slice) {
			if (is_array($slice) === false || ($slice['uuid'] ?? null) !== $uuid || is_string($slice['body'] ?? null) === false) {
				continue;
			}

			$format = ($slice['format'] ?? 'turtle');
			if ($format !== 'jsonld') {
				$format = 'turtle';
			}

			return ['body' => $slice['body'], 'format' => $format];
		}

		return null;
	}//end sliceOf()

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
