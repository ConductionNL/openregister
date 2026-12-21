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

use OCA\OpenRegister\Controller\Support\VocabularyCodedOptions;
use OCA\OpenRegister\Controller\Support\VocabularyConcepts;
use OCA\OpenRegister\Controller\Support\VocabularyControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Public resolution controller for the vocabulary register.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
class VocabularyController extends Controller {

	/**
	 * The concept reads: by uri, by (scheme, notation), and a scheme's concepts.
	 *
	 * @var VocabularyConcepts
	 */
	private readonly VocabularyConcepts $concepts;

	/**
	 * The coded-property option read.
	 *
	 * @var VocabularyCodedOptions
	 */
	private readonly VocabularyCodedOptions $codedOptions;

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
		$this->concepts = new VocabularyConcepts(objectService: $services->objectService, request: $request);
		$this->codedOptions = new VocabularyCodedOptions(services: $services, request: $request);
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
	public function propertyOptions(): JSONResponse {
		return $this->codedOptions->answer();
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
	public function resolveByUri(): JSONResponse {
		return $this->concepts->byUri();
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
	public function resolveByNotation(): JSONResponse {
		return $this->concepts->byNotation();
	}//end resolveByNotation()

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
	public function listConcepts(): JSONResponse {
		return $this->concepts->list();
	}//end listConcepts()
}//end class
