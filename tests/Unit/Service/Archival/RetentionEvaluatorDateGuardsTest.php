<?php

/**
 * RetentionEvaluator: a date property that is no name, and a destruction date
 * that looks like a date but is none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-a-schema-may-name-the-property-its-destruction-date-comes-from
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\RetentionClock;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The two private date readers, driven directly: their callers pass whatever
 * the schema declared, so a declaration that is no property name must read as
 * no date.
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\RetentionEvaluator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\RetentionClock::class)]
class RetentionEvaluatorDateGuardsTest extends TestCase {

	/**
	 * Call a private method on an evaluator built without its collaborators.
	 *
	 * @param string             $method    The method.
	 * @param array<int, mixed>  $arguments The arguments.
	 *
	 * @return mixed The result.
	 */
	private function call(string $method, array $arguments): mixed {
		$evaluator = (new ReflectionClass(RetentionEvaluator::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(RetentionEvaluator::class, $method))->invokeArgs($evaluator, $arguments);
	}//end call()

	/**
	 * A coverage property that is no text reads no date, whatever the row holds.
	 *
	 * @return void
	 */
	public function testACoveragePropertyThatIsNoNameReadsNoDate(): void {
		$row = ['start' => '2020-01-01'];

		$this->assertNull($this->call('rowDate', [$row, ['start']]));
		$this->assertNull($this->call('rowDate', [$row, '']));
		$this->assertSame('2020-01-01', $this->call('rowDate', [$row, 'start']));
	}//end testACoveragePropertyThatIsNoNameReadsNoDate()

	/**
	 * A destruction date property that is no text gives no expiry.
	 *
	 * @return void
	 */
	public function testADestructionPropertyThatIsNoNameGivesNoExpiry(): void {
		$this->assertNull((new RetentionClock())->declaredExpiry(7, ['7' => '2030-01-01']));
	}//end testADestructionPropertyThatIsNoNameGivesNoExpiry()

	/**
	 * A value shaped like a date that no calendar holds gives no expiry; a real one does.
	 *
	 * @return void
	 */
	public function testAnImpossibleDateGivesNoExpiry(): void {
		$this->assertNull((new RetentionClock())->declaredExpiry('vernietigOp', ['vernietigOp' => '2030-01-01 not a time']));
		$this->assertSame('2030-01-01T00:00:00+00:00', (new RetentionClock())->declaredExpiry('vernietigOp', ['vernietigOp' => '2030-01-01T00:00:00+00:00']));
	}//end testAnImpossibleDateGivesNoExpiry()
}//end class
