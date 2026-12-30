<?php

/**
 * Where a node sits in a `_where` condition tree: its path and its group depth.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The position {@see ConditionGroupParser} carries while it walks a tree: the
 * node's path (`$`, `$.children[0]`, ...) for refusal messages, and how many
 * groups deep the node is (the root is 1) for the depth limit.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ConditionNodePosition {

	/**
	 * Build a position.
	 *
	 * @param string $path  The node's path.
	 * @param int    $depth How many groups deep the node is (the root is 1).
	 */
	public function __construct(
		public readonly string $path,
		public readonly int $depth,
	) {
	}//end __construct()

	/**
	 * The root of a tree: path `$`, depth 1.
	 *
	 * @return self The root position.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function root(): self {
		return new self(path: '$', depth: 1);
	}//end root()

	/**
	 * The position of the child at an index of this group, at the same depth.
	 *
	 * @param int $index The child's index in the group's "children" list.
	 *
	 * @return self The child's position.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function childAt(int $index): self {
		return new self(path: $this->path . '.children[' . $index . ']', depth: $this->depth);
	}//end childAt()

	/**
	 * This position one group deeper, for a child that is itself a group.
	 *
	 * @return self The same path, one level deeper.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function nested(): self {
		return new self(path: $this->path, depth: ($this->depth + 1));
	}//end nested()
}//end class
