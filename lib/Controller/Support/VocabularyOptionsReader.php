<?php

/**
 * The options one coded property offers, for the public vocabulary endpoint.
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
use OCP\IRequest;

/**
 * Resolves a coded property's declaration and answers with its options, flat or as a tree.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
final class VocabularyOptionsReader {

	/**
	 * The language the caller asked for.
	 *
	 * @var VocabularyLanguage
	 */
	private readonly VocabularyLanguage $language;

	/**
	 * The builder of the options.
	 *
	 * @var CodedOptionsBuilderInterface
	 */
	private readonly CodedOptionsBuilderInterface $builder;

	/**
	 * The resolver of the declaration.
	 *
	 * @var VocabularyDeclarationResolverInterface
	 */
	private readonly VocabularyDeclarationResolverInterface $declarationResolver;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request  The request.
	 * @param VocabularyControllerServices $services The option builder and declaration resolver.
	 */
	public function __construct(
		private readonly IRequest $request,
		VocabularyControllerServices $services,
	) {
		$this->builder             = $services->options;
		$this->declarationResolver = $services->declarationResolver;
		$this->language            = new VocabularyLanguage(request: $request);
	}//end __construct()

	/**
	 * The answer body for a property or scheme, or null when no declaration matches.
	 *
	 * @param string $schemaRef The schema reference
	 * @param string $property  The property name
	 * @param string $schemeUri The scheme uri
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function answer(string $schemaRef, string $property, string $schemeUri): ?array {
		$declaration = $this->declarationResolver->resolveDeclaration(
			new DeclarationLookup(schemaRef: $schemaRef, property: $property, schemeUri: $schemeUri)
		);
		if ($declaration === null) {
			return null;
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
	 * @return array<string, mixed> The tree or list envelope.
	 */
	private function optionsAnswer(CodedPropertyDeclaration $declaration, string $property): array {
		$read = new CodedOptionsRequest(declaration: $declaration, property: $property, language: $this->language->tag());
		$asTree = filter_var($this->request->getParam('tree', false), FILTER_VALIDATE_BOOLEAN);

		if ($asTree === true) {
			$tree = $this->builder->tree(declaration: $declaration, scope: new CodedOptionScope(language: $read->language));

			return array_merge($read->envelope(), ['tree' => $tree]);
		}

		return $this->optionList(read: $read);
	}//end optionsAnswer()

	/**
	 * The flat option list, narrowed by `context` when given, one page of it.
	 *
	 * @param CodedOptionsRequest $read The declaration, reported name and language.
	 *
	 * @return array<string, mixed> The list envelope.
	 *
	 * @spec openspec/changes/property-code-list-from-concept-scheme/specs/skos-concept-registers/spec.md
	 */
	private function optionList(CodedOptionsRequest $read): array {
		$context = trim((string)$this->request->getParam('context', ''));
		if ($context === '') {
			$context = null;
		}

		$options = $this->builder->options(declaration: $read->declaration, scope: new CodedOptionScope(language: $read->language, context: $context));
		// Bounded (design D-3): one page with the matching count; a small scheme fits one page whole.
		$page = CodedOptionPage::fromParameters(
			limit: $this->request->getParam('_limit'),
			offset: $this->request->getParam('_offset'),
			query: $this->request->getParam('q')
		);

		return array_merge($read->envelope(), ['context' => $context], $page->of(options: $options));
	}//end optionList()
}//end class
