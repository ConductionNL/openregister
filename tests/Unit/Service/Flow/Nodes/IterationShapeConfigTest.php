<?php

/**
 * IterationShapeConfig: the save-time checks of a repeat step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\IterationShapeConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/specs/flow-iteration/spec.md
 */
class IterationShapeConfigTest extends TestCase {

	/**
	 * The checks under test.
	 *
	 * @var IterationShapeConfig
	 */
	private IterationShapeConfig $config;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);

		$this->config = new IterationShapeConfig(l10n: $l10n);
	}

	/**
	 * @return array<string, mixed> A usable step configuration.
	 */
	private static function usable(): array {
		return [
			'source' => ['type' => 'call'],
			'body'   => [['type' => 'save']],
		];
	}

	public function testAUsableStepPasses(): void {
		$this->config->assert(config: self::usable());
		$this->config->assert(config: self::usable() + ['maxIterations' => '5', 'onLimit' => 'stop', 'paging' => 'cursor']);

		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function unusableSteps(): array {
		$usable = self::usable();

		return [
			'no source'          => [['body' => $usable['body']], 'A repeat step needs a source that produces each batch.'],
			'typeless source'    => [['source' => ['type' => ' ']] + $usable, 'A repeat step needs a source that produces each batch.'],
			'source not a step'  => [['source' => 'call'] + $usable, 'A repeat step needs a source that produces each batch.'],
			'no body'            => [['source' => $usable['source']], 'A repeat step needs at least one step to repeat.'],
			'empty body'         => [['body' => []] + $usable, 'A repeat step needs at least one step to repeat.'],
			'typeless body step' => [['body' => [['type' => 'save'], ['x' => 1]]] + $usable, 'Step 1 inside the repeat has no type.'],
			'zero limit'         => [$usable + ['maxIterations' => 0], 'A repeat step needs a positive iteration limit.'],
			'text limit'         => [$usable + ['maxIterations' => 'many'], 'A repeat step needs a positive iteration limit.'],
			'unknown on-limit'   => [$usable + ['onLimit' => 'retry'], 'A repeat step must either fail or stop when it hits its limit.'],
			'unknown paging'     => [$usable + ['paging' => 'offset'], 'A repeat step pages by "index" or by "cursor".'],
		];
	}

	/**
	 * @param array<string, mixed> $config  The step configuration.
	 * @param string               $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('unusableSteps')]
	public function testAnUnusableStepIsRefusedWithItsReason(array $config, string $message): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($message);

		$this->config->assert(config: $config);
	}

	public function testTheShapeIsCheckedBeforeTheBounds(): void {
		$this->expectExceptionMessage('A repeat step needs a source that produces each batch.');

		$this->config->assert(config: ['maxIterations' => 0, 'paging' => 'offset']);
	}

	public function testTheSliceChecksRunToo(): void {
		$this->expectException(UnexpectedValueException::class);

		$this->config->assert(config: self::usable() + ['passesPerRun' => 2, 'collect' => true]);
	}
}
