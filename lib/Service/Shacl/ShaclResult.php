<?php

/**
 * OpenRegister ShaclResult
 *
 * One result of a SHACL validation report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * A `sh:ValidationResult`: terms are RDF/PHP arrays (`type`, `value`, and
 * `lang` or `datatype`), so a result serialises without a graph.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShaclResult {

	/**
	 * Constructor.
	 *
	 * @param array<string, string>      $focusNode The focus node.
	 * @param string                     $component The source constraint component IRI.
	 * @param string                     $shape     The source shape (IRI or blank node id).
	 * @param string                     $severity  The result severity IRI.
	 * @param array<string, mixed>|null  $path      The compiled result path, when the shape has one.
	 * @param array<string, string>|null $value     The offending value node, when there is one.
	 * @param list<array<string, string>> $messages  The shape's sh:message literals, before substitution.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(
		public readonly array $focusNode,
		public readonly string $component,
		public readonly string $shape,
		public readonly string $severity,
		public readonly ?array $path=null,
		public readonly ?array $value=null,
		public readonly array $messages=[],
	) {
	}//end __construct()
}//end class
