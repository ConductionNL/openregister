<?php

/**
 * DeleteObject cascade counting tests: the cascade count leaves retained records
 * out, a `cascade: true` child already targeted by onDelete is not added twice,
 * and a cache id is only taken from a numeric reference.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\CascadeChild;
use OCA\OpenRegister\Service\Object\CascadeShapes;
use OCA\OpenRegister\Service\Object\DeleteObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The stateless counting helpers of DeleteObject.
 */
class DeleteObjectCascadeCountingTest extends TestCase {

	/**
	 * Call a helper of CascadeShapes (the shapes DeleteObject builds).
	 *
	 * @param string               $method    The helper.
	 * @param array<string, mixed> $arguments Its named arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $arguments): mixed {
		return (new ReflectionMethod(CascadeShapes::class, $method))->invokeArgs(new CascadeShapes(), $arguments);
	}//end call()

	/**
	 * A cascade of three with one retained, plus one nullified and one defaulted, counts four.
	 *
	 * @return void
	 */
	public function testCascadeCountLeavesRetainedRecordsOut(): void {
		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(
				cascadeTargets: [['objectUuid' => 'a'], ['objectUuid' => 'b'], ['objectUuid' => 'c']],
				nullifyTargets: [['objectUuid' => 'd']],
				defaultTargets: [['objectUuid' => 'e']]
			)
		);

		$this->assertSame(4, self::call('cascadeCount', ['analysis' => $analysis, 'retained' => 1]));
	}//end testCascadeCountLeavesRetainedRecordsOut()

	/**
	 * More retained records than cascade targets never count below the nullified and defaulted ones.
	 *
	 * @return void
	 */
	public function testCascadeCountNeverGoesNegative(): void {
		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [], nullifyTargets: [['objectUuid' => 'd']], defaultTargets: [])
		);

		$this->assertSame(1, self::call('cascadeCount', ['analysis' => $analysis, 'retained' => 2]));
	}//end testCascadeCountNeverGoesNegative()

	/**
	 * A child already targeted by onDelete is not added again; a new child is appended.
	 *
	 * @return void
	 */
	public function testCascadeTargetsWithAddsOnlyUntargetedChildren(): void {
		$known = new ObjectEntity();
		$known->setUuid('known-uuid');
		$fresh = new ObjectEntity();
		$fresh->setUuid('fresh-uuid');

		$targets = self::call(
			'cascadeTargetsWith',
			[
				'targets' => [['objectUuid' => 'known-uuid', 'property' => 'onDelete']],
				'children' => [
					'known-uuid' => new CascadeChild(entity: $known, property: 'parts'),
					'fresh-uuid' => new CascadeChild(entity: $fresh, property: 'parts'),
				],
			]
		);

		$this->assertCount(2, $targets);
		$this->assertSame('onDelete', $targets[0]['property']);
		$this->assertSame('fresh-uuid', $targets[1]['objectUuid']);
	}//end testCascadeTargetsWithAddsOnlyUntargetedChildren()

	/**
	 * A numeric register or schema reference is a cache id; a slug or null is not.
	 *
	 * @return void
	 */
	public function testNumericIdOrNull(): void {
		$this->assertSame(12, self::call('numericIdOrNull', ['value' => '12']));
		$this->assertSame(7, self::call('numericIdOrNull', ['value' => 7]));
		$this->assertNull(self::call('numericIdOrNull', ['value' => 'my-register']));
		$this->assertNull(self::call('numericIdOrNull', ['value' => null]));
	}//end testNumericIdOrNull()
}//end class
