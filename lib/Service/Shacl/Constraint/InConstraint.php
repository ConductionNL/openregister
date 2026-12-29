<?php

/**
 * OpenRegister InConstraint
 *
 * Component sh:in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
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

namespace OCA\OpenRegister\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * Component sh:in: every value node is a member of the list, as the same RDF
 * term; each value node that is not is one result.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class InConstraint implements ConstraintComponent {

	/**
	 * Constructor.
	 *
	 * @param SameTerm $same RDF term equality.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	public function __construct(
		private readonly SameTerm $same=new SameTerm(),
	) {
	}//end __construct()

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#InConstraintComponent';
	}//end iri()

	/**
	 * The parameter.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#in'];
	}//end parameters()

	/**
	 * The value nodes that are not members of the list.
	 *
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$members = ($parameters[$this->parameters()[0]] ?? []);

		return array_values(array_filter($values, fn (Resource|Literal $value): bool => $this->same->among(node: $value, terms: $members) === false));
	}//end validate()
}//end class
