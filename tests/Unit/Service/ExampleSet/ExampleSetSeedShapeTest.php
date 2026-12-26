<?php

/**
 * Unit tests for ExampleSetSeedShape, which reads the seed part of an example set file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape;
use PHPUnit\Framework\TestCase;

/**
 * A seed names an OCA hook class and a seed id; options are optional; a missing seed part gives nothing.
 *
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape
 */
final class ExampleSetSeedShapeTest extends TestCase {

	/**
	 * A set without a seed part contributes nothing.
	 *
	 * @return void
	 */
	public function testNoSeedGivesNothing(): void {
		$this->assertSame(expected: [], actual: (new ExampleSetSeedShape(file: 'zuiddrecht.json'))->part(declared: []));
	}//end testNoSeedGivesNothing()

	/**
	 * A valid seed is kept with its hook, its id and its options, which default to an empty list.
	 *
	 * @return void
	 */
	public function testAValidSeedIsKept(): void {
		$shape = new ExampleSetSeedShape(file: 'zuiddrecht.json');

		$this->assertSame(
			expected: ['seed' => ['hook' => 'OCA\\Procest\\Seed\\Cases', 'seed' => 'cases-2026', 'options' => ['count' => 5]]],
			actual: $shape->part(declared: ['hook' => 'OCA\\Procest\\Seed\\Cases', 'seed' => 'cases-2026', 'options' => ['count' => 5]])
		);
		$this->assertSame(
			expected: ['seed' => ['hook' => 'OCA\\Procest\\Seed', 'seed' => 'x', 'options' => []]],
			actual: $shape->part(declared: ['hook' => 'OCA\\Procest\\Seed', 'seed' => 'x'])
		);
	}//end testAValidSeedIsKept()

	/**
	 * A hook outside OCA, a malformed class name or a missing seed id is refused, naming the file.
	 *
	 * @return void
	 */
	public function testAnInvalidSeedIsRefused(): void {
		$bad = [
			'hook outside OCA' => ['hook' => 'Vendor\\Seed', 'seed' => 'x'],
			'hook is OCA alone' => ['hook' => 'OCA', 'seed' => 'x'],
			'hook with a dash' => ['hook' => 'OCA\\Pro-cest\\Seed', 'seed' => 'x'],
			'no seed id' => ['hook' => 'OCA\\Procest\\Seed'],
		];

		foreach ($bad as $case => $declared) {
			try {
				(new ExampleSetSeedShape(file: 'zuiddrecht.json'))->part(declared: $declared);
				$this->fail(message: 'Accepted: '.$case);
			} catch (ExampleSetException $e) {
				$this->assertStringStartsWith(prefix: 'zuiddrecht.json: seed needs a hook', string: $e->getMessage(), message: $case);
			}
		}
	}//end testAnInvalidSeedIsRefused()
}//end class
