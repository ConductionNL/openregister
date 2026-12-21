<?php

/**
 * VocabularyCodedOptions
 *
 * The coded-property option read of VocabularyController: a bounded flat list or a tree.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Vocabulary\CodedOptionScope;
use OCA\OpenRegister\Service\Vocabulary\CodedOptionsBuilderInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedPropertyDeclaration;
use OCA\OpenRegister\Service\Vocabulary\DeclarationLookup;
use OCA\OpenRegister\Service\Vocabulary\VocabularyDeclarationResolverInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers GET /api/vocabulary/options for VocabularyController.
 *
 * Moved out of the controller unchanged.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
class VocabularyCodedOptions {

	/**
	 * Builds a coded property option list or option tree.
	 *
	 * @var CodedOptionsBuilderInterface
	 */
	private readonly CodedOptionsBuilderInterface $options;

	/**
	 * Resolves the coded declaration a read is about.
	 *
	 * @var VocabularyDeclarationResolverInterface
	 */
	private readonly VocabularyDeclarationResolverInterface $declarationResolver;

	/**
	 * The language the caller asked for.
	 *
	 * @var VocabularyLanguage
	 */
	private readonly VocabularyLanguage $language;

	/**
	 * Build the option read.
	 *
	 * @param VocabularyControllerServices $services The option builder and declaration resolver.
	 * @param IRequest                     $request  The request whose parameters name the property.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function __construct(
		VocabularyControllerServices $services,
		private readonly IRequest $request,
	) {
		$this->options = $services->options;
		$this->declarationResolver = $services->declarationResolver;
		$this->language = new VocabularyLanguage(request: $request);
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
	 * @return JSONResponse The options, or a 404 when the schema or property is unknown.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function answer(): JSONResponse {
		$schemaRef = trim((string)$this->request->getParam('schema', ''));
		$property = trim((string)$this->request->getParam('property', ''));
		$schemeUri = trim((string)$this->request->getParam('scheme', ''));

		if (($schemaRef === '' || $property === '') && $schemeUri === '') {
			return new JSONResponse(['message' => 'Either "schema" and "property", or "scheme", must be given.'], 400);
		}

		$declaration = $this->declarationResolver->resolveDeclaration(
			new DeclarationLookup(schemaRef: $schemaRef, property: $property, schemeUri: $schemeUri)
		);
		if ($declaration === null) {
			return $this->notFound();
		}

		return $this->optionsAnswer(declaration: $declaration, property: $this->propertyLabel(property: $property));
	}//end answer()

	/**
	 * The name a read reports its property under: the property, or `scheme` for a scheme-only read.
	 *
	 * @param string $property The requested property.
	 *
	 * @return string The reported name.
	 */
	private function propertyLabel(string $property): string {
		if ($property === '') {
			return 'scheme';
		}

		return $property;
	}//end propertyLabel()

	/**
	 * The options of a resolved declaration, as a tree when `tree` is asked, else as a list.
	 *
	 * @param CodedPropertyDeclaration $declaration The coded declaration.
	 * @param string $property The name the answer reports.
	 *
	 * @return JSONResponse The tree or list envelope.
	 */
	private function optionsAnswer(CodedPropertyDeclaration $declaration, string $property): JSONResponse {
		$read = new CodedOptionsRequest(declaration: $declaration, property: $property, language: $this->language->tag());
		$asTree = filter_var($this->request->getParam('tree', false), FILTER_VALIDATE_BOOLEAN);

		if ($asTree === true) {
			$tree = $this->options->tree(declaration: $declaration, scope: new CodedOptionScope(language: $read->language));

			return new JSONResponse(array_merge($read->envelope(), ['tree' => $tree]));
		}

		return $this->optionList(read: $read);
	}//end optionsAnswer()

	/**
	 * The flat option list, narrowed by `context` when given, one page of it.
	 *
	 * @param CodedOptionsRequest $read The declaration, reported name and language.
	 *
	 * @return JSONResponse The list envelope.
	 *
	 * @spec openspec/changes/property-code-list-from-concept-scheme/specs/skos-concept-registers/spec.md
	 */
	private function optionList(CodedOptionsRequest $read): JSONResponse {
		$context = trim((string)$this->request->getParam('context', ''));
		if ($context === '') {
			$context = null;
		}

		$options = $this->options->options(declaration: $read->declaration, scope: new CodedOptionScope(language: $read->language, context: $context));
		// Bounded (design D-3): one page with the matching count; a small scheme fits one page whole.
		$page = CodedOptionPage::fromParameters(
			limit: $this->request->getParam('_limit'),
			offset: $this->request->getParam('_offset'),
			query: $this->request->getParam('q')
		);

		return new JSONResponse(array_merge($read->envelope(), ['context' => $context], $page->of(options: $options)));
	}//end optionList()

	/**
	 * The standard 404 error shape.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], 404);
	}//end notFound()
}//end class
