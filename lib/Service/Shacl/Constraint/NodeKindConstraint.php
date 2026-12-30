<?php

/**
 * OpenRegister NodeKindConstraint
 *
 * Component sh:nodeKind: each value node is of the declared kind.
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
 * `sh:nodeKind`: a value node that is not of the declared kind (blank node,
 * IRI, literal or one of their three pairs) is a result.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class NodeKindConstraint implements ConstraintComponent {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#NodeKindConstraintComponent';
	}//end iri()

	/**
	 * {@inheritDoc}
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#nodeKind'];
	}//end parameters()

	/**
	 * {@inheritDoc}
	 *
	 * @param Graph                                            $data       The data graph.
	 * @param Resource|Literal                                 $focus      The focus node.
	 * @param array<int, Resource|Literal>                     $values     The value nodes.
	 * @param array<string, array<int, array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|null>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$kind    = (string)($parameters[$this->parameters()[0]][0]['value'] ?? '');
		$allowed = self::KINDS[str_replace('http://www.w3.org/ns/shacl#', '', $kind)] ?? [];

		return array_values(array_filter($values, fn (Resource|Literal $value): bool => in_array($this->kindOf(node: $value), $allowed, true) === false));
	}//end validate()

	/**
	 * The node kinds each sh:nodeKind value allows.
	 */
	private const KINDS = [
		'BlankNode'          => ['bnode'],
		'IRI'                => ['uri'],
		'Literal'            => ['literal'],
		'BlankNodeOrIRI'     => ['bnode', 'uri'],
		'BlankNodeOrLiteral' => ['bnode', 'literal'],
		'IRIOrLiteral'       => ['uri', 'literal'],
	];

	/**
	 * The kind of a term: bnode, uri or literal.
	 *
	 * @param Resource|Literal $node The term.
	 *
	 * @return string
	 */
	private function kindOf(Resource|Literal $node): string {
		if ($node instanceof Literal) {
			return 'literal';
		}

		if ($node->isBNode() === true) {
			return 'bnode';
		}

		return 'uri';
	}//end kindOf()
}//end class
