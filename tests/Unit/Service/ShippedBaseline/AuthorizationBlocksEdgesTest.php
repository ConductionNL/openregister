<?php

/**
 * Tests for AuthorizationBlocks: the edges of finding and reporting a block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\AuthorizationBlocks;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Root paths, numeric property names, and a property block reported as a tree.
 */
#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\AuthorizationBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts::class)]
class AuthorizationBlocksEdgesTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @return AuthorizationBlocks
	 */
	private function blocks(): AuthorizationBlocks {
		return new AuthorizationBlocks(parts: new DescriptorParts());
	}//end blocks()

	/**
	 * A block root is its own root, `properties` alone is none, and a property named
	 * `authorization` is not a property block.
	 *
	 * @return void
	 */
	public function testRootOfEdges(): void {
		$this->assertSame('authorization', $this->blocks()->rootOf(path: 'authorization'));
		$this->assertSame('properties.bsn.authorization', $this->blocks()->rootOf(path: 'properties.bsn.authorization'));
		$this->assertNull($this->blocks()->rootOf(path: 'properties'));
		$this->assertNull($this->blocks()->rootOf(path: 'properties.authorization'));
		$this->assertNull($this->blocks()->rootOf(path: 'required.authorization'));
	}//end testRootOfEdges()

	/**
	 * A property with a numeric name still yields its block root, and a definition
	 * without properties yields only its own block.
	 *
	 * @return void
	 */
	public function testRootsWithNumericNamesAndNoProperties(): void {
		$this->assertSame(
			['properties.0.authorization', 'authorization'],
			$this->blocks()->roots(
				['properties' => [0 => ['authorization' => []], 1 => ['type' => 'string']]],
				['authorization' => null]
			)
		);
		$this->assertSame([], $this->blocks()->roots());
	}//end testRootsWithNumericNamesAndNoProperties()

	/**
	 * A property block in conflict is reported as the tree under that property, with
	 * sibling keys and look-alike prefixes left out; a decided block that is also in
	 * conflict is applied, replaced and reported.
	 *
	 * @return void
	 */
	public function testOutcomeReassemblesAPropertyBlock(): void {
		$outcome = $this->blocks()->outcome(
			blocks: [
				'properties.bsn.authorization' => ['state' => 'both', 'decided' => true, 'localMoved' => true],
				'authorization'                => ['state' => 'local', 'decided' => false, 'localMoved' => true],
			],
			sources: [
				'incoming' => [
					'properties.bsn.authorization.read.0'  => 'public',
					'properties.bsn.authorization.read.1'  => 'staff',
					'properties.bsn.authorizationX.read.0' => 'no',
					'properties.bsn.type'                  => 'string',
				],
				'live'     => ['properties.bsn.authorization.update.0' => 'admin'],
			]
		);

		$this->assertSame(
			[
				'applied'       => ['properties.bsn.authorization'],
				'replacedLocal' => ['properties.bsn.authorization'],
				'conflicts'     => [
					[
						'path'           => 'properties.bsn.authorization',
						'shipped'        => ['read' => ['public', 'staff']],
						'live'           => ['update' => ['admin']],
						'shippedPresent' => true,
						'livePresent'    => true,
					],
				],
			],
			$outcome
		);
	}//end testOutcomeReassemblesAPropertyBlock()
}//end class
