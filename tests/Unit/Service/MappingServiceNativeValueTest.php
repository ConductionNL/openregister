<?php

/**
 * Native-typed mapping results and function owners.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\RegisterMappingFunctionsEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\TwigFunction;

/**
 * A list or object from one variable or call keeps its form, structured()
 * keeps any type, every other value stays a string, and names clash loudly.
 *
 * @spec openspec/changes/archive/2026-12-24-mapping-structured-results/specs/flow-mapping/spec.md
 */
class MappingServiceNativeValueTest extends TestCase {

	/**
	 * The input every rule renders against.
	 *
	 * @var array<string, mixed>
	 */
	private const INPUT = [
		'tags' => ['a', 'b'],
		'owner' => ['name' => 'Ada', 'roles' => ['admin']],
		'count' => 3,
		'ratio' => 0.5,
		'active' => true,
		'archived' => false,
		'missing' => null,
		'title' => 'R&amp;D',
		'body' => 'one two three',
	];

	private function service(?IEventDispatcher $events = null, ?LoggerInterface $logger = null): MappingService {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		return new MappingService(
			$this->createMock(MappingMapperInterface::class),
			$factory,
			$logger ?? $this->createMock(LoggerInterface::class),
			$events
		);
	}

	/**
	 * A service whose dispatcher contributes the given functions.
	 *
	 * @param array<int, array{0: TwigFunction, 1: string|null}> $functions Function and owner pairs.
	 * @param LoggerInterface|null                                $logger    The logger, for clash warnings.
	 *
	 * @return MappingService The service.
	 */
	private function serviceWith(array $functions, ?LoggerInterface $logger = null): MappingService {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			static function (RegisterMappingFunctionsEvent $event) use ($functions): void {
				foreach ($functions as [$function, $owner]) {
					$event->registerFunction($function, $owner);
				}
			}
		);

		return $this->service($events, $logger);
	}

	private function map(MappingService $service, array $rules, array $input = self::INPUT, array $cast = []): array {
		$mapping = new Mapping();
		$mapping->setName('native');
		$mapping->setMapping($rules);
		$mapping->setUnset([]);
		$mapping->setCast($cast);
		$mapping->setPassThrough(false);

		return $service->executeMapping($mapping, $input);
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function nativeRules(): array {
		return [
			'list variable' => ['{{ tags }}', ['a', 'b']],
			'object variable' => ['{{ owner }}', ['name' => 'Ada', 'roles' => ['admin']]],
			'nested path' => ['{{ owner.roles }}', ['admin']],
			'bracket path' => ["{{ owner['name'] }}", 'Ada'],
			'whitespace control' => ['{{- tags -}}', ['a', 'b']],
			'surrounding blanks' => ["  {{ tags }}\n", ['a', 'b']],
			'function list' => ['{{ split(body) }}', ['one', 'two', 'three']],
			'function nested' => ['{{ pack(owner, tags) }}', ['who' => ['name' => 'Ada', 'roles' => ['admin']], 'what' => ['a', 'b']]],
			'explicit list' => ['{{ structured(tags|merge(["c"])) }}', ['a', 'b', 'c']],
			'explicit int' => ['{{ structured(count) }}', 3],
			'explicit int expression' => ['{{ structured(count + 1) }}', 4],
			'explicit float' => ['{{ structured(ratio) }}', 0.5],
			'explicit bool true' => ['{{ structured(active) }}', true],
			'explicit bool false' => ['{{ structured(isEven(count)) }}', false],
			'explicit null' => ['{{ structured(missing) }}', null],
			'explicit undefined is null' => ['{{ structured(nowhere.at.all) }}', null],
			'explicit string decoded' => ['{{ structured(title) }}', 'R&D'],
		];
	}

	#[DataProvider('nativeRules')]
	public function testAStructuredValueKeepsItsType(string $rule, mixed $expected): void {
		$service = $this->serviceWith(
			[
				[new TwigFunction('split', static fn (string $text): array => explode(' ', $text)), 'tests'],
				[new TwigFunction('pack', static fn (array $who, array $what): array => ['who' => $who, 'what' => $what]), 'tests'],
				[new TwigFunction('isEven', static fn (int $value): bool => $value % 2 === 0), 'tests'],
			]
		);

		$this->assertSame($expected, $this->map($service, ['out' => $rule])['out']);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function stringRules(): array {
		return [
			'int variable' => ['{{ count }}', '3'],
			'float variable' => ['{{ ratio }}', '0.5'],
			'bool true variable' => ['{{ active }}', '1'],
			'bool false variable' => ['{{ archived }}', ''],
			'null variable' => ['{{ missing }}', ''],
			'undefined variable' => ['{{ nowhere.at.all }}', ''],
			'bool function' => ['{{ isEven(count) }}', ''],
			'string variable decoded' => ['{{ title }}', 'R&D'],
			'text around' => ['n={{ count }}', 'n=3'],
			'two expressions' => ['{{ count }}{{ count }}', '33'],
			'filter' => ['{{ count|abs }}', '3'],
			'json filter' => ['{{ tags|json_encode }}', '["a","b"]'],
			'operator' => ['{{ count + 1 }}', '4'],
			'concatenated calls' => ['{{ isEven(count) ~ isEven(count) }}', ''],
			'call then filter' => ['{{ split(body)|join("-") }}', 'one-two-three'],
			'number literal' => ['{{ 7 }}', '7'],
			'block tag' => ['{% if active %}{{ count }}{% endif %}', '3'],
			'plain text' => ['fixed', 'fixed'],
			'entities kept as they are' => ['x {{ title }}', 'x R&amp;D'],
		];
	}

	#[DataProvider('stringRules')]
	public function testAnyOtherTemplateStaysAString(string $rule, string $expected): void {
		$service = $this->serviceWith(
			[
				[new TwigFunction('split', static fn (string $text): array => explode(' ', $text)), 'tests'],
				[new TwigFunction('isEven', static fn (int $value): bool => $value % 2 === 0), 'tests'],
			]
		);

		$this->assertSame($expected, $this->map($service, ['out' => $rule])['out']);
	}

	public function testAStructuredRootRuleIsTheWholeOutput(): void {
		$output = $this->map($this->service(), ['#' => '{{ tags }}']);

		$this->assertSame(['a', 'b'], $output);
	}

	public function testAJsonShapedObjectBecomesAnArray(): void {
		$service = $this->serviceWith([[new TwigFunction('record', static fn (): object => (object)['id' => 1, 'tags' => ['x']]), 'tests']]);

		$this->assertSame(['id' => 1, 'tags' => ['x']], $this->map($service, ['out' => '{{ record() }}'])['out']);
	}

	public function testANativeListNeedsNoJsonRoundTrip(): void {
		$output = $this->map($this->service(), ['parts' => '{{ tags }}'], self::INPUT, ['parts' => 'jsonToArray']);

		$this->assertSame(['a', 'b'], $output['parts']);
	}

	public function testANativeRuleIsStillSandboxed(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('key: out');

		$this->map($this->service(), ['out' => '{{ structured(title|capitalize) }}']);
	}

	public function testAnObjectWithoutAFormFails(): void {
		$service = $this->serviceWith([[new TwigFunction('opaque', static fn (): object => new \DateTimeZone('UTC')), 'tests']]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('DateTimeZone');

		$this->map($service, ['out' => '{{ opaque() }}']);
	}

	public function testNestedMappingFunctionsEachKeepTheirOwnValue(): void {
		$service = $this->serviceWith(
			[
				[new TwigFunction('inner', fn (array $input): array => $this->map($this->service(), ['v' => '{{ tags }}'], $input)), 'tests'],
			]
		);

		$this->assertSame(['v' => ['a', 'b']], $this->map($service, ['out' => '{{ inner(_context) }}'])['out']);
	}

	public function testAClashKeepsTheFirstOwnerAndWarnsWithEveryOwner(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('warning')->willReturnCallback(
			function (string $message, array $context): void {
				$this->assertStringContainsString('more than one owner', $message);
				$this->assertContains($context['function'], ['twice', 'max']);
				if ($context['function'] === 'twice') {
					$this->assertSame(['first', 'second'], $context['owners']);
				} else {
					$this->assertSame(['openregister', 'second'], $context['owners']);
				}
			}
		);

		$service = $this->serviceWith(
			[
				[new TwigFunction('twice', static fn (): string => 'from-first'), 'first'],
				[new TwigFunction('twice', static fn (): string => 'from-second'), 'second'],
				[new TwigFunction('max', static fn (): string => 'replaced'), 'second'],
			],
			$logger
		);

		$output = $this->map($service, ['a' => '{{ twice() }}', 'b' => '{{ max(1, 5) }}']);

		$this->assertSame('from-first', $output['a']);
		$this->assertSame('5', $output['b']);
	}
}
