<?php

/**
 * PromotionRemap replaces source uuids by target uuids in a promoted definition.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Service\Organisation\PromotionRemap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Whole-string uuid replacement at any depth, and nothing else.
 */
#[CoversClass(PromotionRemap::class)]
class PromotionRemapTest extends TestCase {

	private const SOURCE_A = '11111111-1111-4111-8111-111111111111';
	private const TARGET_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
	private const SOURCE_B = '22222222-2222-4222-8222-222222222222';
	private const TARGET_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

	/**
	 * The remap under test.
	 *
	 * @return PromotionRemap
	 */
	private function remap(): PromotionRemap {
		return new PromotionRemap(
			targetUuid: 'target-org',
			uuids: [self::SOURCE_A => self::TARGET_A, self::SOURCE_B => self::TARGET_B]
		);
	}//end remap()

	/**
	 * The constructor keeps the target organisation and the table.
	 *
	 * @return void
	 */
	public function testKeepsTargetAndTable(): void {
		$remap = $this->remap();

		$this->assertSame('target-org', $remap->targetUuid);
		$this->assertSame(self::TARGET_B, $remap->uuids[self::SOURCE_B]);
	}//end testKeepsTargetAndTable()

	/**
	 * A string that is a source uuid becomes its target; any other string stays.
	 *
	 * @return void
	 */
	public function testReplacesAWholeStringOnly(): void {
		$remap = $this->remap();

		$this->assertSame(self::TARGET_A, $remap->apply(value: self::SOURCE_A));
		$this->assertSame('not a uuid', $remap->apply(value: 'not a uuid'));
		$this->assertSame(
			'https://example.org/objects/' . self::SOURCE_A,
			$remap->apply(value: 'https://example.org/objects/' . self::SOURCE_A)
		);
	}//end testReplacesAWholeStringOnly()

	/**
	 * Scalars that are not strings, and null, pass through unchanged.
	 *
	 * @return void
	 */
	public function testLeavesNonStringScalarsAlone(): void {
		$remap = $this->remap();

		$this->assertSame(42, $remap->apply(value: 42));
		$this->assertSame(1.5, $remap->apply(value: 1.5));
		$this->assertTrue($remap->apply(value: true));
		$this->assertNull($remap->apply(value: null));
	}//end testLeavesNonStringScalarsAlone()

	/**
	 * Values are remapped at any depth; keys, order and the other values stay as they were.
	 *
	 * @return void
	 */
	public function testRemapsNestedValuesButNotKeys(): void {
		$definition = [
			'organisation' => self::SOURCE_A,
			self::SOURCE_B => 'key stays',
			'schemas' => [self::SOURCE_B, 'other', ['deep' => self::SOURCE_A, 'count' => 3]],
			'empty' => [],
		];

		$this->assertSame(
			[
				'organisation' => self::TARGET_A,
				self::SOURCE_B => 'key stays',
				'schemas' => [self::TARGET_B, 'other', ['deep' => self::TARGET_A, 'count' => 3]],
				'empty' => [],
			],
			$this->remap()->apply(value: $definition)
		);
	}//end testRemapsNestedValuesButNotKeys()

	/**
	 * An empty table changes nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyTableChangesNothing(): void {
		$definition = ['a' => self::SOURCE_A, 'b' => [self::SOURCE_B]];

		$this->assertSame($definition, (new PromotionRemap(targetUuid: 't', uuids: []))->apply(value: $definition));
	}//end testAnEmptyTableChangesNothing()
}//end class
