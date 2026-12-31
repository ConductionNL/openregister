<?php

/**
 * Unit tests for IterationSliceConfig, the editor fields and checks of a repeat step that runs in slices.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * IterationSliceConfig lists the slice fields and refuses a slice setting that cannot run.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\IterationSliceConfig::class)]
final class IterationSliceConfigTest extends TestCase {

	/**
	 * The editor gets four fields with their labels, types and help, in order.
	 *
	 * @return void
	 */
	public function testTheEditorGetsTheFourSliceFields(): void {
		$fields = $this->config()->fields();

		$this->assertSame(expected: ['passesPerRun', 'maxSecondsPerRun', 'collect', 'replaySafe'], actual: array_column($fields, 'key'));
		$this->assertSame(expected: ['number', 'number', 'boolean', 'boolean'], actual: array_column($fields, 'type'));
		$this->assertSame(expected: 'Seconds per slice', actual: $fields[1]['label']);
		$this->assertStringContainsString(needle: 'Defaults to 600', haystack: $fields[1]['help']);
	}//end testTheEditorGetsTheFourSliceFields()

	/**
	 * A step without slice settings passes, whatever its collect value, as long as it is a boolean.
	 *
	 * @return void
	 */
	public function testAStepWithoutSlicesPasses(): void {
		$config = $this->config();

		$config->assert(config: []);
		$config->assert(config: ['collect' => true]);
		$config->assert(config: ['passesPerRun' => 5, 'maxSecondsPerRun' => 60, 'collect' => false]);
		$this->addToAssertionCount(count: 3);
	}//end testAStepWithoutSlicesPasses()

	/**
	 * Settings that cannot run are refused, each with its own reason.
	 *
	 * @return void
	 */
	public function testSettingsThatCannotRunAreRefused(): void {
		$cases = [
			'collect not a boolean' => [['collect' => 'no'], 'The "collect" field must be true or false.'],
			'replaySafe not a boolean' => [['replaySafe' => 'yes'], 'The "replaySafe" field must be true or false.'],
			'zero passes' => [['passesPerRun' => 0, 'collect' => false], 'The "passesPerRun" field must be a positive whole number.'],
			'seconds as text' => [['maxSecondsPerRun' => '60', 'collect' => false], 'The "maxSecondsPerRun" field must be a positive whole number.'],
			'slices that collect' => [['passesPerRun' => 10], 'A repeat step that runs in slices needs "collect": false'],
		];

		foreach ($cases as $case => [$settings, $reason]) {
			try {
				$this->config()->assert(config: $settings);
				$this->fail(message: 'Accepted: '.$case);
			} catch (UnexpectedValueException $e) {
				$this->assertStringStartsWith(prefix: $reason, string: $e->getMessage(), message: $case);
			}
		}
	}//end testSettingsThatCannotRunAreRefused()

	/**
	 * A slice may be run again after its process died only when the step is sliced and declares replaySafe true.
	 *
	 * @return void
	 */
	public function testAReplaySafeSlicedStepMayBeRunAgain(): void {
		$this->assertTrue(condition: IterationSliceConfig::replaySafe(config: ['passesPerRun' => 5, 'collect' => false, 'replaySafe' => true]));
		$this->assertFalse(condition: IterationSliceConfig::replaySafe(config: ['passesPerRun' => 5, 'collect' => false]));
		$this->assertFalse(condition: IterationSliceConfig::replaySafe(config: ['passesPerRun' => 5, 'collect' => false, 'replaySafe' => 'true']));
		$this->assertFalse(condition: IterationSliceConfig::replaySafe(config: ['replaySafe' => true]));
	}//end testAReplaySafeSlicedStepMayBeRunAgain()

	/**
	 * The config under test, with a translator that fills in its parameters.
	 *
	 * @return IterationSliceConfig
	 */
	private function config(): IterationSliceConfig {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new IterationSliceConfig(l10n: $l10n);
	}//end config()
}//end class
