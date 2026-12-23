<?php

/**
 * VocabularyController — public read-only resolution endpoints for the SKOS
 * vocabulary register (skos-concept-registers, SKOS-004).
 *
 * Four endpoints, all `#[PublicPage]` because vocabularies are public
 * reference data (design.md D5). Writes to the `vocabulary` register stay
 * admin-gated via its schema `authorization` block, only reads are opened
 * here:
 *   - GET /api/vocabulary/concept          resolve a concept by exact uri
 *   - GET /api/vocabulary/concept/notation resolve a concept by (scheme, notation)
 *   - GET /api/vocabulary/concepts         list a scheme's concepts, paginated,
 *                                          with a language-agnostic label search
 *                                          across prefLabel/altLabel (design.md D5)
 *   - GET /api/vocabulary/options          the options one coded property offers,
 *                                          flat or as a tree, with every value
 *                                          outside its validity window absent
 *                                          (code-list-lifecycle-and-hierarchy)
 *
 * Unknown uris/notations/schemes always resolve to a uniform 404 with the
 * standard `{"message": ...}` error shape — never an empty 200 (SKOS-004).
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
 * @link https://conduction.nl
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\VocabularyConceptReader;
use OCA\OpenRegister\Controller\Support\VocabularyControllerServices;
use OCA\OpenRegister\Controller\Support\VocabularyOptionsReader;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;

/**
 * Public resolution controller for the vocabulary register.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
class VocabularyController extends Controller {






	/**
	 * Concept and scheme reads.
	 *
	 * @var VocabularyConceptReader
	 */
	private readonly VocabularyConceptReader $concepts;

	/**
	 * The options one coded property offers.
	 *
	 * @var VocabularyOptionsReader
	 */
	private readonly VocabularyOptionsReader $options;


	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param VocabularyControllerServices $services The vocabulary controller services.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function __construct(
		IRequest $request,
		VocabularyControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->concepts = new VocabularyConceptReader(objectService: $services->objectService);
		$this->options = new VocabularyOptionsReader(request: $request, services: $services);
	}//end __construct()

	/**
	 * GET /api/vocabulary/options?schema=...&property=...&context=...&tree=1&q=...&_limit=&_offset=
	 *
	 * The options a coded property offers, as a flat list or as a tree.
	 *
	 * The flat list is bounded (design D-3): one page of at most 200 options, searched by
	 * `q` over label, notation and value, with `total`, `page`, `pages` and `searchHint`
	 * (more options than one page holds). A scheme within one page comes back whole.
	 *
	 * A value outside its validity window is absent from this answer and
	 * still resolves through the three routes above, which is what lets a
	 * dossier from 2019 read correctly beside a picker that no longer offers
	 * the value it holds (REQ-CLH-001).
	 *
	 * `context` narrows the option subset for a property bound to another
	 * property's value or to a declared context key, so one `categorie` field
	 * serves many case types (REQ-CLH-002). `tree=1` returns the hierarchy
	 * rather than the flat list.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 *
	 * @return JSONResponse The options, or a 404 when the schema or property is unknown.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function propertyOptions(): JSONResponse {
		$schemaRef = trim((string)$this->request->getParam('schema', ''));
		$property = trim((string)$this->request->getParam('property', ''));
		$schemeUri = trim((string)$this->request->getParam('scheme', ''));

		if (($schemaRef === '' || $property === '') && $schemeUri === '') {
			return new JSONResponse(['message' => 'Either "schema" and "property", or "scheme", must be given.'], Http::STATUS_BAD_REQUEST);
		}

		$answer = $this->options->answer(new DeclarationLookup(schemaRef: $schemaRef, property: $property, schemeUri: $schemeUri));
		if ($answer === null) {
			return $this->notFound();
		}

		return new JSONResponse($answer);
	}//end propertyOptions()




	/**
	 * GET /api/vocabulary/concept?uri=...
	 *
	 * Resolve a single concept by its exact durable source uri.
	 *
	 * Published vocabulary — resolution is the point of it, so the rate limits
	 * on this method are runaway ceilings rather than gates.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 *
	 * @return JSONResponse The concept object, or a 404 standard error shape.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function resolveByUri(): JSONResponse {
		$uri = trim((string)$this->request->getParam('uri', ''));
		if ($uri === '') {
			return $this->notFound();
		}

		return $this->conceptAnswer(concept: $this->concepts->byUri(uri: $uri));
	}//end resolveByUri()

	/**
	 * GET /api/vocabulary/concept/notation?scheme=...&notation=...
	 *
	 * Resolve a single concept by its owning scheme's uri plus its notation.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 *
	 * @return JSONResponse The concept object, or a 404 standard error shape.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function resolveByNotation(): JSONResponse {
		$scheme = trim((string)$this->request->getParam('scheme', ''));
		$notation = trim((string)$this->request->getParam('notation', ''));
		if ($scheme === '' || $notation === '') {
			return $this->notFound();
		}

		return $this->conceptAnswer(concept: $this->concepts->byNotation(scheme: $scheme, notation: $notation));
	}//end resolveByNotation()

	/**
	 * The concept, or the standard 404 when none was found.
	 *
	 * @param array<string, mixed>|null $concept The concept.
	 *
	 * @return JSONResponse The concept object, or the 404.
	 */
	private function conceptAnswer(?array $concept): JSONResponse {
		if ($concept === null) {
			return $this->notFound();
		}

		return new JSONResponse($concept);
	}//end conceptAnswer()

	/**
	 * GET /api/vocabulary/concepts?scheme=...&q=...&_limit=&_offset=
	 *
	 * List a scheme's concepts, paginated, optionally filtered by a
	 * language-agnostic label search over prefLabel/altLabel.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @PublicPage
	 *
	 * @return JSONResponse The standard paginated objects envelope, or a 404 when the scheme is unknown.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[UserRateLimit(limit: PHP_INT_MAX, period: 60)]
	public function listConcepts(): JSONResponse {
		$scheme = trim((string)$this->request->getParam('scheme', ''));
		if ($scheme === '') {
			return new JSONResponse(['message' => 'Query parameter "scheme" is required.'], Http::STATUS_BAD_REQUEST);
		}

		$schemeUuid = $this->concepts->schemeUuid(schemeUriOrUuid: $scheme);
		if ($schemeUuid === null) {
			return $this->notFound();
		}

		$matching = $this->concepts->matching(schemeUuid: $schemeUuid, query: trim((string)$this->request->getParam('q', '')));
		if ($matching === null) {
			return new JSONResponse(['message' => 'Unable to list concepts.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return $this->conceptPage(matching: $matching);
	}//end listConcepts()



	/**
	 * One page of concepts in the standard paginated objects envelope.
	 *
	 * @param array<int, array<string, mixed>> $matching The matching concepts.
	 *
	 * @return JSONResponse The envelope.
	 */
	private function conceptPage(array $matching): JSONResponse {
		$limit = max(1, min(200, (int)$this->request->getParam('_limit', 20)));
		$offset = max(0, (int)$this->request->getParam('_offset', 0));
		$total = count($matching);

		return new JSONResponse(
			[
				'results' => array_slice($matching, $offset, $limit),
				'total' => $total,
				'limit' => $limit,
				'offset' => $offset,
				'page' => ((int)floor($offset / max(1, $limit)) + 1),
				'pages' => ((int)ceil($total / max(1, $limit))),
			]
		);
	}//end conceptPage()






	/**
	 * The standard 404 error shape.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], Http::STATUS_NOT_FOUND);
	}//end notFound()
}//end class
