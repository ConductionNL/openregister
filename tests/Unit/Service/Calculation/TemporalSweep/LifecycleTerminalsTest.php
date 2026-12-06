<?php

/**
 * LifecycleTerminalsTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals}:
 * the state field and final states the temporal sweep skips objects by, read
 * from a schema's lifecycle annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\LifecycleTerminals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Terminal states of a schema's lifecycle, and whether an object is in one.
 */
final class LifecycleTerminalsTest extends TestCase {

	/**
	 * Lifecycle annotations and the terminals they give.
	 *
	 * @return array<string, array{mixed, array{0: ?string, 1: list<string>}}> Annotation, expected.
	 */
	public static function annotations(): array {
		return [
			'field and final list' => [['field' => 'status', 'final' => ['closed', 3]], ['status', ['closed', '3']]],
			'property as the field' => [['property' => 'fase', 'final' => ['afgerond']], ['fase', ['afgerond']]],
			'field wins over property' => [['field' => 'status', 'property' => 'fase', 'final' => []], ['status', []]],
			'no final' => [['field' => 'status'], ['status', []]],
			'final by reference' => [['field' => 'status', 'final' => ['from' => 'statusType', 'field' => 'isFinal']], ['status', []]],
			'final not a list' => [['field' => 'status', 'final' => 'closed'], ['status', []]],
			'empty field' => [['field' => '', 'final' => ['closed']], [null, []]],
			'no field' => [['final' => ['closed']], [null, []]],
			'not an object' => ['status', [null, []]],
		];
	}//end annotations()

	/**
	 * Of() reads the state field and the inline final states.
	 *
	 * @param mixed                              $lifecycle The x-openregister-lifecycle value.
	 * @param array{0: ?string, 1: list<string>} $expected  The terminals.
	 *
	 * @return void
	 */
	#[DataProvider('annotations')]
	public function testOf(mixed $lifecycle, array $expected): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);

		$this->assertSame($expected, (new LifecycleTerminals())->of(schema: $schema));
	}//end testOf()

	/**
	 * A schema without configuration has no terminals.
	 *
	 * @return void
	 */
	public function testOfAPlainSchema(): void {
		$this->assertSame([null, []], (new LifecycleTerminals())->of(schema: new Schema()));
	}//end testOfAPlainSchema()

	/**
	 * An object is terminal when its state field holds a final state, compared as strings.
	 *
	 * @return void
	 */
	public function testIsTerminal(): void {
		$terminals = new LifecycleTerminals();

		$this->assertTrue($terminals->isTerminal(terminals: ['status', ['closed', '3']], data: ['status' => 'closed']));
		$this->assertTrue($terminals->isTerminal(terminals: ['status', ['closed', '3']], data: ['status' => 3]));
		$this->assertFalse($terminals->isTerminal(terminals: ['status', ['closed']], data: ['status' => 'open']));
		$this->assertFalse($terminals->isTerminal(terminals: ['status', ['closed']], data: []));
		$this->assertTrue($terminals->isTerminal(terminals: ['status', ['']], data: []), 'a missing field reads as the empty state');
		$this->assertFalse($terminals->isTerminal(terminals: [null, ['closed']], data: ['status' => 'closed']), 'no field, nothing terminal');
	}//end testIsTerminal()
}//end class
