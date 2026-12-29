<?php

/**
 * OpenRegister HasValueConstraint
 *
 * Component sh:hasValue.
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
 * Component sh:hasValue: the given term is among the value nodes; when it is
 * not, one result without a value.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class HasValueConstraint implements ConstraintComponent {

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
		return 'http://www.w3.org/ns/shacl#HasValueConstraintComponent';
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
		return ['http://www.w3.org/ns/shacl#hasValue'];
	}//end parameters()

	/**
	 * One null (a result without a value) when the term is missing, else none.
	 *
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<null>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$term = ($parameters[$this->parameters()[0]][0] ?? null);
		if ($term === null) {
			return [];
		}

		foreach ($values as $value) {
			if ($this->same->matches(node: $value, term: $term) === true) {
				return [];
			}
		}

		return [null];
	}//end validate()
}//end class
