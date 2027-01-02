<?php

/**
 * The area registrars Application runs come from a data file, in order, with the arguments they declare.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\AppInfo;

use OCA\OpenRegister\AppInfo\AreaRegistrars;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(AreaRegistrars::class)]
class AreaRegistrarsTest extends TestCase {

	/**
	 * What the recording registrar was called with, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	public static array $calls = [];

	public static function first(string $context): void {
		self::$calls[] = ['first', $context];
	}//end first()

	public static function second(string $context, string $appId): void {
		self::$calls[] = ['second', $context, $appId];
	}//end second()

	protected function setUp(): void {
		parent::setUp();
		self::$calls = [];
	}//end setUp()

	public function testASlotRunsItsStepsInOrderWithTheArgumentsTheyDeclare(): void {
		$self = self::class;
		$slots = new AreaRegistrars(slots: [
			'one' => [['class' => $self, 'method' => 'first'], ['class' => $self, 'method' => 'second']],
		]);

		$slots->run(slot: 'one', args: ['context' => 'ctx', 'appId' => 'openregister', 'server' => 'unused']);

		$this->assertSame([['first', 'ctx'], ['second', 'ctx', 'openregister']], self::$calls);
	}//end testASlotRunsItsStepsInOrderWithTheArgumentsTheyDeclare()

	public function testAnUnknownSlotOrAnUncallableStepIsRefused(): void {
		$slots = new AreaRegistrars(slots: ['bad' => [['class' => self::class, 'method' => 'missing']]]);

		try {
			$slots->run(slot: 'nothing', args: []);
			$this->fail('an unknown slot must throw');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString('nothing', $e->getMessage());
		}

		$this->expectException(UnexpectedValueException::class);
		$slots->run(slot: 'bad', args: []);
	}//end testAnUnknownSlotOrAnUncallableStepIsRefused()

	public function testEveryStepOfTheShippedFileIsCallableAndItsSlotsAreTheOnesApplicationRuns(): void {
		$slots = json_decode((string) file_get_contents(AreaRegistrars::SLOTS_FILE), true);

		$this->assertEqualsCanonicalizing(
			[
				'appHost', 'search', 'communication', 'processesAndAccess', 'configurationContracts', 'complianceServices',
				'configurationMappers', 'integrationsMappers', 'configurationServices', 'integrations', 'observability',
				'bootIntegrations', 'bootObjectSources', 'bootFederationAndFlows',
			],
			array_keys($slots)
		);
		foreach ($slots as $steps) {
			foreach ($steps as $step) {
				$this->assertTrue(is_callable([$step['class'], $step['method']]), $step['class'].'::'.$step['method']);
			}
		}

		$this->assertInstanceOf(AreaRegistrars::class, AreaRegistrars::fromFile());
	}//end testEveryStepOfTheShippedFileIsCallableAndItsSlotsAreTheOnesApplicationRuns()

	public function testAMissingFileIsRefused(): void {
		$this->expectException(UnexpectedValueException::class);
		AreaRegistrars::fromFile(path: '/nonexistent/area-registrars.json');
	}//end testAMissingFileIsRefused()
}//end class
