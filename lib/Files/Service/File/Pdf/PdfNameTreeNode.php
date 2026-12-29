<?php

/**
 * PdfNameTreeNode
 *
 * One node of a PDF name tree as the reader walks it: the node, inline or
 * referenced, and how deep below the root it sits.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

/**
 * A name-tree node and its depth below the root.
 */
final readonly class PdfNameTreeNode {

	/**
	 * The deepest level the reader follows /Kids to; a deeper node reads as empty.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 16;

	/**
	 * Hold the node and its depth.
	 *
	 * @param mixed $node  The tree node (inline, or a reference such as "n 0 R").
	 * @param int   $depth How deep below the root it sits; the root is 0.
	 */
	public function __construct(
		public mixed $node,
		public int $depth = 0,
	) {
	}//end __construct()

	/**
	 * The kid with this object id, one level deeper.
	 *
	 * @param int $oid The kid's object id.
	 *
	 * @return self
	 */
	public function kid(int $oid): self {
		return new self(node: $oid . ' 0 R', depth: $this->depth + 1);
	}//end kid()

	/**
	 * Whether the node lies deeper than the reader follows.
	 *
	 * @return bool
	 */
	public function tooDeep(): bool {
		return $this->depth > self::MAX_DEPTH;
	}//end tooDeep()
}//end class
