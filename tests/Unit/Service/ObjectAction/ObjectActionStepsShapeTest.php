<?php

/**
 * Unit tests for ObjectActionStepsShape: the refusals a `steps` body earns.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionStepsShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each shape a `steps` body can take, and the refusal it earns.
 */
class ObjectActionStepsShapeTest extends TestCase {

	/**
	 * The step shapes and the refusals they earn.
	 *
	 * @return array<string, array{0: mixed, 1: list<string>}>
	 */
	public static function cases(): array {
		return [
			'one typed step'         => [[['type' => 'notification']], []],
			'typed step with config' => [[['type' => 'notification', 'config' => ['to' => '@owner']]], []],
			'not an array'           => ['notification', ['Action "notify": "steps" must be a non-empty list of flow steps.']],
			'empty list'             => [[], ['Action "notify": "steps" must be a non-empty list of flow steps.']],
			'a map, not a list'      => [['a' => ['type' => 'x']], ['Action "notify": "steps" must be a non-empty list of flow steps.']],
			'step not an array'      => [['notification'], ['Action "notify": step 1 must name its node "type".']],
			'step without type'      => [[['config' => []]], ['Action "notify": step 1 must name its node "type".']],
			'blank type'             => [[['type' => '  ']], ['Action "notify": step 1 must name its node "type".']],
			'type not a string'      => [[['type' => 3]], ['Action "notify": step 1 must name its node "type".']],
			'config not an object'   => [[['type' => 'x', 'config' => 'y']], ['Action "notify": step 1 has a "config" that is not an object.']],
			'second step refused'    => [[['type' => 'x'], ['type' => '']], ['Action "notify": step 2 must name its node "type".']],
			'only the first refusal' => [[['type' => ''], ['type' => 'x', 'config' => 1]], ['Action "notify": step 1 must name its node "type".']],
		];
	}//end cases()

	/**
	 * A `steps` body earns exactly the refusals its shape calls for.
	 *
	 * @param mixed        $steps    The declared steps.
	 * @param list<string> $expected The refusals.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testEachMalformedStepListIsRefusedWithItsReason(mixed $steps, array $expected): void {
		$this->assertSame(expected: $expected, actual: ObjectActionStepsShape::refusals(key: 'notify', steps: $steps));
	}//end testEachMalformedStepListIsRefusedWithItsReason()
}//end class
