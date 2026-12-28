<?php

/**
 * Tests for an app's seed hook in an example set: applied after an install, reverted on remove.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedHookInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedHooks;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A hook that records its calls; the first apply creates a board, later ones create nothing.
 */
class RecordingSeedHook implements ExampleSetSeedHookInterface {
	/** @var list<array<int, mixed>> */
	public array $applied = [];

	/** @var list<array<int, mixed>> */
	public array $reverted = [];

	public function apply(string $seed, array $options): array {
		$this->applied[] = [$seed, $options];
		if (count($this->applied) === 1) {
			return ['dashboards' => ['uuid-1']];
		}

		return [];
	}

	public function revert(string $seed, array $record): void {
		$this->reverted[] = [$seed, $record];
	}
}

class ExampleSetSeedHookTest extends TestCase {
	/** @var array<string, array<string, string>> In-memory app config by app. */
	private array $config = [];

	/** @var array<string, object> Services the container resolves. */
	private array $services = [];

	private ExampleSetSeedHooks $hooks;

	protected function setUp(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$app][$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$app][$key] = $value;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->config[$app][$key]);
		});

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id): object {
			if (isset($this->services[$id]) === false) {
				throw new RuntimeException('not found: '.$id);
			}

			return $this->services[$id];
		});

		$this->hooks = new ExampleSetSeedHooks(appConfig: $appConfig, container: $container, logger: $this->createMock(LoggerInterface::class));
	}

	/**
	 * A plan with launchpad's fragment naming the hook.
	 *
	 * @return array<string, mixed>
	 */
	private static function plan(string $hook='OCA\LaunchPad\Service\DemoSeedHook'): array {
		return [
			'cast'      => ['people' => [['key' => 'pieter', 'uid' => 'pieter.jansen'], ['key' => 'nobody']]],
			'fragments' => [
				['app' => 'openregister', 'file' => 'openregister/zuiddrecht.json'],
				['app' => 'launchpad', 'file' => 'launchpad/zuiddrecht.json', 'seed' => ['hook' => $hook, 'seed' => 'zuiddrecht-boards', 'options' => ['lang' => 'nl']]],
			],
		];
	}

	public function testTheHookGetsTheSeedOptionsAndAccountsAndItsRecordIsRevertedOnce(): void {
		$hook = new RecordingSeedHook();
		$this->services['OCA\LaunchPad\Service\DemoSeedHook'] = $hook;

		$this->assertSame(['launchpad' => 'applied'], $this->hooks->apply(set: 'zuiddrecht', plan: self::plan()));
		$this->assertSame([['zuiddrecht-boards', ['accounts' => ['pieter' => 'pieter.jansen'], 'lang' => 'nl']]], $hook->applied);

		// A refresh calls it again; it created nothing, so the record keeps only the first call.
		$this->hooks->apply(set: 'zuiddrecht', plan: self::plan());
		$this->assertCount(2, $hook->applied);

		$this->hooks->revert(set: 'zuiddrecht');
		$this->assertSame([['zuiddrecht-boards', ['dashboards' => ['uuid-1']]]], $hook->reverted);
		$this->assertArrayNotHasKey(ExampleSetSeedHooks::RECORD_PREFIX.'zuiddrecht', $this->config['openregister'] ?? []);
	}

	public function testTheRunPasswordReachesTheHookAsAnOptionAndIsNeverRecorded(): void {
		$hook = new RecordingSeedHook();
		$this->services['OCA\LaunchPad\Service\DemoSeedHook'] = $hook;

		$this->hooks->apply(set: 'zuiddrecht', plan: self::plan(), password: 'demo-pass');
		$this->assertSame(['accounts' => ['pieter' => 'pieter.jansen'], 'lang' => 'nl', 'password' => 'demo-pass'], $hook->applied[0][1]);
		$this->assertStringNotContainsString('demo-pass', $this->config['openregister'][ExampleSetSeedHooks::RECORD_PREFIX.'zuiddrecht']);
	}

	public function testAHookThatCannotBeResolvedIsARefusalAndAFailureIsReportedNotThrown(): void {
		$this->assertSame([], $this->hooks->refusals(plan: ['fragments' => []]));
		$refusals = $this->hooks->refusals(plan: self::plan());
		$this->assertCount(1, $refusals);
		$this->assertStringContainsString('launchpad/zuiddrecht.json: seed hook OCA\LaunchPad\Service\DemoSeedHook cannot be used', $refusals[0]);

		$this->assertStringStartsWith('failed: ', $this->hooks->apply(set: 'zuiddrecht', plan: self::plan())['launchpad']);
		$this->assertArrayNotHasKey(ExampleSetSeedHooks::RECORD_PREFIX.'zuiddrecht', $this->config['openregister'] ?? []);
	}

	public function testAnObjectWithoutApplyAndRevertIsNoHook(): void {
		$this->services['OCA\LaunchPad\Service\DemoSeedHook'] = new \stdClass();
		$this->assertStringContainsString('needs apply() and revert()', $this->hooks->refusals(plan: self::plan())[0]);
	}

	public function testTheFragmentShapeKeepsAValidSeedBlockAndRefusesOneWithoutAnAppClass(): void {
		$shape  = new ExampleSetFragmentShape(app: 'launchpad', file: 'launchpad/zuiddrecht.json');
		$shaped = $shape->shape(fragment: ['seed' => ['hook' => 'OCA\LaunchPad\Service\DemoSeedHook', 'seed' => 'zuiddrecht-boards']]);
		$this->assertSame(['hook' => 'OCA\LaunchPad\Service\DemoSeedHook', 'seed' => 'zuiddrecht-boards', 'options' => []], $shaped['seed']);
		$this->assertArrayNotHasKey('seed', $shape->shape(fragment: []));

		$this->expectException(ExampleSetException::class);
		$shape->shape(fragment: ['seed' => ['hook' => 'Evil\Thing', 'seed' => 'x']]);
	}

	/**
	 * The stored record names the hook, the seed and what the call made.
	 *
	 * @return void
	 */
	public function testTheRecordNamesTheHookTheSeedAndWhatItMade(): void {
		$this->services['OCA\LaunchPad\Service\DemoSeedHook'] = new RecordingSeedHook();

		$this->hooks->apply(set: 'zuiddrecht', plan: self::plan());

		$this->assertSame(
			expected: [
				'launchpad' => ['hook' => 'OCA\LaunchPad\Service\DemoSeedHook', 'seed' => 'zuiddrecht-boards', 'made' => [['dashboards' => ['uuid-1']]]],
			],
			actual: json_decode(json: $this->config['openregister'][ExampleSetSeedHooks::RECORD_PREFIX.'zuiddrecht'], associative: true)
		);
	}

	/**
	 * A hook that cannot be resolved is logged with the set it ran for, and reported as failed.
	 *
	 * @return void
	 */
	public function testAFailingHookIsLoggedWithItsSet(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ExampleSetSeedHooks] A seed hook failed',
			$this->callback(
				callback: static fn (array $context): bool => $context['set'] === 'zuiddrecht' && $context['hook'] === 'OCA\LaunchPad\Service\DemoSeedHook'
			)
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not found'));
		$hooks = new ExampleSetSeedHooks(appConfig: $this->createMock(originalClassName: IAppConfig::class), container: $container, logger: $logger);

		$this->assertSame(expected: ['launchpad' => 'failed: not found'], actual: $hooks->apply(set: 'zuiddrecht', plan: self::plan()));
	}
}
