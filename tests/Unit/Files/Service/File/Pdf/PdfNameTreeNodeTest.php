<?php

/**
 * PdfNameTreeNode: a name-tree node, its kids one level deeper, and the depth limit.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Files\Service\File\Pdf\PdfNameTreeNode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The root sits at depth 0, a kid is a reference one level deeper, and only a node past the limit is too deep.
 */
#[CoversClass(PdfNameTreeNode::class)]
final class PdfNameTreeNodeTest extends TestCase {

	/**
	 * The root keeps its node as given, at depth 0.
	 *
	 * @return void
	 */
	public function testTheRootKeepsItsNodeAtDepthZero(): void {
		$root = new PdfNameTreeNode(node: '12 0 R');

		$this->assertSame('12 0 R', $root->node);
		$this->assertSame(0, $root->depth);
		$this->assertFalse($root->tooDeep());
	}//end testTheRootKeepsItsNodeAtDepthZero()

	/**
	 * A kid is a reference to its object id, one level below its parent.
	 *
	 * @return void
	 */
	public function testAKidIsAReferenceOneLevelDeeper(): void {
		$kid = (new PdfNameTreeNode(node: ['Names' => []], depth: 3))->kid(oid: 7);

		$this->assertSame('7 0 R', $kid->node);
		$this->assertSame(4, $kid->depth);
	}//end testAKidIsAReferenceOneLevelDeeper()

	/**
	 * The deepest followed level is still read; one deeper is not.
	 *
	 * @return void
	 */
	public function testOnlyANodePastTheLimitIsTooDeep(): void {
		$this->assertFalse((new PdfNameTreeNode(node: null, depth: PdfNameTreeNode::MAX_DEPTH))->tooDeep());
		$this->assertTrue((new PdfNameTreeNode(node: null, depth: PdfNameTreeNode::MAX_DEPTH + 1))->tooDeep());
	}//end testOnlyANodePastTheLimitIsTooDeep()
}//end class
