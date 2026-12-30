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
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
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
		$registerEntity = $this->access->register(register: $register);
		if ($registerEntity === null) {
			return new DataResponse(['error' => 'Register not found'], Http::STATUS_NOT_FOUND);
		}

		$schemaEntity = $this->access->visibleSchemaWithin(register: $registerEntity, schema: $schema);
		if ($schemaEntity instanceof DataResponse) {
			return $schemaEntity;
		}

		$mediaType    = $this->mediaType();
		$cacheControl = $this->access->cacheControl();
		$etag         = $this->access->etag(register: $registerEntity, schemas: [$schemaEntity], variant: $mediaType);
		if (SchemaDocumentAccess::matches(ifNoneMatch: $this->request->getHeader('If-None-Match'), etag: $etag) === true) {
			$notModified = SchemaDocumentAccess::notModified(etag: $etag, cacheControl: $cacheControl);
			$notModified->addHeader('Vary', 'Accept');
			return $notModified;
		}

		$shapeUrl = $this->services->urlGenerator->linkToRouteAbsolute(
			'openregister.shapes.show',
			['register' => $register, 'schema' => $schema]
		);
		$generated = $this->services->generator->forSchema(schema: $schemaEntity, register: $registerEntity, shapeUrl: $shapeUrl);
		$document  = $this->services->union->serve(generated: $generated, schema: $schemaEntity);

		$format = 'turtle';
		if ($mediaType === self::JSON_LD) {
			$format = 'jsonld';
		}

		return new DataDisplayResponse(
			data: (string) $document->serialise(format: $format),
			statusCode: Http::STATUS_OK,
			headers: [
				'Content-Type'                => $mediaType,
				'ETag'                        => $etag,
				'Cache-Control'               => $cacheControl,
				'Vary'                        => 'Accept',
				'Access-Control-Allow-Origin' => '*',
			]
		);
	}//end show()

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
