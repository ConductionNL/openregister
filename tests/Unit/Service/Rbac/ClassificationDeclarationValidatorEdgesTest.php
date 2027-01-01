<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ClassificationDeclarationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The order and grouping of the faults a classification block produces.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassificationDeclarationValidator::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ClassificationDeclarationValidatorEdgesTest extends TestCase {

	private const PROPERTIES = ['label' => ['type' => 'string'], 'standaard' => ['type' => 'string']];

	/**
	 * Each block and the faults it must produce, in order.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<int, string>}>
	 */
	public static function blocks(): array {
		$base = ['property' => 'label', 'levels' => ['open', 'geheim']];

		return [
			'blank before duplicate' => [['levels' => ['a', '', 'a']] + $base, ['levels must be non-empty strings', 'levels names "a" twice']],
			'duplicate before blank' => [['levels' => ['a', 'a', '', 'a', ' ']] + $base, ['levels names "a" twice', 'levels must be non-empty strings']],
			'blank twice is no duplicate' => [['levels' => ['a', ' ', ' ']] + $base, ['levels must be non-empty strings']],
			'numeric labels' => [['levels' => ['1', '2', '1']] + $base, ['levels names "1" twice']],
			'clearance entries in order' => [
				['clearances' => ['staff', ['group' => ''], ['group' => 5], ['group' => 'g'], ['group' => 'h', 'level' => 'open']]] + $base,
				['clearances[0] must name a group', 'clearances[1] must name a group', 'clearances[2] must name a group', 'clearances[3].level must name a declared level'],
			],
			'ceiling keys named' => [
				['ceilings' => ['x' => ['scope' => 'public'], 'y' => null]] + $base,
				['ceilings[x].atOrAbove must name a declared level', 'ceilings[y] must name a scope'],
			],
			'faults across entries in order' => [
				['default' => 'top', 'clearances' => [[]], 'ceilings' => [[]], 'floor' => ['property' => ''], 'administratorClearance' => null] + $base,
				[
					'default must name a declared level',
					'clearances[0] must name a group',
					'ceilings[0] must name a scope',
					'floor must name a property',
					'administratorClearance must be "top" or "groups"',
				],
			],
			'floor relation not a string' => [['floor' => ['property' => 'x', 'sourceRelation' => null]] + $base, ['floor.sourceRelation must name a property']],
			'floor declared' => [['floor' => ['property' => 'standaard'], 'clearances' => [], 'ceilings' => []] + $base, []],
		];
	}//end blocks()

	/**
	 * @param array<string, mixed> $block    The block.
	 * @param array<int, string>   $expected The faults.
	 *
	 * @return void
	 */
	#[DataProvider('blocks')]
	public function testFaultsComeInDeclarationOrder(array $block, array $expected): void {
		$this->assertSame($expected, (new ClassificationDeclarationValidator())->validate($block, self::PROPERTIES));
	}//end testFaultsComeInDeclarationOrder()
}//end class
