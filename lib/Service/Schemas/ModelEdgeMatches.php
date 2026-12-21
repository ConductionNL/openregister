<?php

/**
 * ModelEdgeMatches — when two edges of a register model are the same line.
 *
 * An edge a `$ref` property already draws is not drawn again for a declared
 * relation, and a link declared on both ends is one line with two labels.
 * Split out of RegisterModelService, which builds the nodes and edges.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-diagram/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Matches edges of a register model against each other.
 */
final class ModelEdgeMatches {

	/**
	 * Whether an edge with the same start, end and name is already drawn.
	 *
	 * @param array<string, mixed>       $edge  The edge.
	 * @param list<array<string, mixed>> $edges The edges drawn so far.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function drawn(array $edge, array $edges): bool {
		foreach ($edges as $other) {
			if ($this->sameLink(edge: $edge, other: $other) === true) {
				return true;
			}
		}

		return false;
	}//end drawn()

	/**
	 * Whether two edges share start and name and end at the same schema or the same reference.
	 *
	 * @param array<string, mixed> $edge  The edge.
	 * @param array<string, mixed> $other An edge drawn earlier.
	 *
	 * @return bool
	 */
	private function sameLink(array $edge, array $other): bool {
		return $other['from'] === $edge['from'] && $other['property'] === $edge['property']
			&& ($other['to'] === $edge['to'] || $other['target'] === $edge['target']);
	}//end sameLink()

	/**
	 * The edges, without the second half of each inverse pair.
	 *
	 * A link declared on both ends (`a.x` inversedBy `y`, `b.y` inversedBy `x`)
	 * is one line with two labels, so the second edge is left out.
	 *
	 * @param list<array<string, mixed>> $edges The edges.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function withoutInverseTwins(array $edges): array {
		$kept = [];
		foreach ($edges as $edge) {
			if ($this->hasInverseTwin(edge: $edge, kept: $kept) === false) {
				$kept[] = $edge;
			}
		}

		return $kept;
	}//end withoutInverseTwins()

	/**
	 * Whether an edge kept earlier is the other half of this edge's inverse pair.
	 *
	 * @param array<string, mixed>       $edge The edge.
	 * @param list<array<string, mixed>> $kept The edges kept so far.
	 *
	 * @return bool
	 */
	private function hasInverseTwin(array $edge, array $kept): bool {
		foreach ($kept as $earlier) {
			if ($this->isInverseTwin(edge: $edge, earlier: $earlier) === true) {
				return true;
			}
		}

		return false;
	}//end hasInverseTwin()

	/**
	 * Whether two edges link the same schemas in opposite directions, each naming the other as its inverse.
	 *
	 * @param array<string, mixed> $edge    The edge.
	 * @param array<string, mixed> $earlier An edge kept earlier.
	 *
	 * @return bool
	 */
	private function isInverseTwin(array $edge, array $earlier): bool {
		return $edge['to'] !== null && $earlier['from'] === $edge['to'] && $earlier['to'] === $edge['from']
			&& $earlier['inverse'] === $edge['property'] && $edge['inverse'] === $earlier['property'];
	}//end isInverseTwin()
}//end class
