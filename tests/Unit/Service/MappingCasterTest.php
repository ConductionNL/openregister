<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Adbar\Dot;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Service\MappingCaster;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The caster applies each cast a mapping names to the keys that exist, in order.
 */
#[CoversClass(MappingCaster::class)]
class MappingCasterTest extends TestCase {

	/**
	 * Apply the given casts to the given document.
	 *
	 * @param array $casts    The mapping's casts.
	 * @param array $document The output to cast.
	 *
	 * @return array The cast output.
	 */
	private function cast(array $casts, array $document): array {
		$mapping = new Mapping();
		$mapping->setCast($casts);
		$dot = new Dot($document);
		(new MappingCaster())->applyCasts(mapping: $mapping, dotArray: $dot);
		return $dot->all();
	}//end cast()

	/**
	 * Type casts rewrite the value at their key; a missing key stays missing.
	 *
	 * @return void
	 */
	public function testTypeCastsRewriteExistingKeys(): void {
		$this->assertSame(
			['n' => 7, 's' => '3', 'nested' => ['b' => true]],
			$this->cast(['n' => 'int', 's' => 'string', 'missing' => 'int', 'nested.b' => 'bool'], ['n' => '7', 's' => 3, 'nested' => ['b' => 'true']])
		);
	}//end testTypeCastsRewriteExistingKeys()

	/**
	 * A comma-separated cast applies each part in order.
	 *
	 * @return void
	 */
	public function testACommaSeparatedCastAppliesInOrder(): void {
		$this->assertSame(['v' => 'MTI%3D'], $this->cast(['v' => 'base64,url'], ['v' => '12']));
	}//end testACommaSeparatedCastAppliesInOrder()

	/**
	 * The argument casts unset or null a key whose value matches.
	 *
	 * @return void
	 */
	public function testArgumentCastsUnsetOrNullAMatch(): void {
		$this->assertSame(
			['b' => null, 'c' => 'keep'],
			$this->cast(['a' => 'unsetIfValue==x', 'b' => 'setNullIfValue==y', 'c' => 'unsetIfValue==x'], ['a' => 'x', 'b' => 'y', 'c' => 'keep'])
		);
	}//end testArgumentCastsUnsetOrNullAMatch()

	/**
	 * The coordinate cast splits a coordinate string into pairs.
	 *
	 * @return void
	 */
	public function testTheCoordinateCastSplitsPairs(): void {
		$this->assertSame(['g' => [['1', '2'], ['3', '4']]], $this->cast(['g' => 'coordinateStringToArray'], ['g' => '1 2 3 4']));
	}//end testTheCoordinateCastSplitsPairs()
}//end class
