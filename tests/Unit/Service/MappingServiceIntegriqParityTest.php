<?php

/**
 * One mapping engine: OpenRegister's answers equal what Integriq's copy (the former
 * OpenConnector) answered, except where a recorded decision says otherwise
 * (flow-parity-mapping-and-webhooks 1.4).
 *
 * The Integriq answers are recorded in fixtures/mapping-integriq-parity.json by
 * scripts/record-integriq-mapping-parity.php, over the cases of the two mapping
 * goldens. Every difference must match a decision in
 * openspec/changes/flow-parity-mapping-and-webhooks/consolidation.md (D-1 to D-6),
 * and every explicitly listed difference must still occur, so a new drift or a
 * stale decision both fail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-mapping/spec.md#requirement-one-mapping-engine
 */

declare(strict_types=1);

namespace Unit\Service;

use Adbar\Dot;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Service\MappingService;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

foreach (['MappingServiceExecuteMappingGoldenTest', 'MappingServiceCastGoldenTest'] as $golden) {
	if (class_exists(__NAMESPACE__ . '\\' . $golden, false) === false) {
		require_once __DIR__ . '/' . $golden . '.php';
	}
}

/**
 * @covers \OCA\OpenRegister\Service\MappingService
 */
class MappingServiceIntegriqParityTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/mapping-integriq-parity.json';

	/**
	 * Differences decided case by case: case => decision.
	 *
	 * @var array<string, string>
	 */
	private const LISTED = [
		'execute:twig error' => 'D-1',
		'execute:twig error unnamed' => 'D-1',
		'execute:root hash missing path' => 'D-2',
		'cast:?bool/empty' => 'D-3',
		'cast:?boolean/empty' => 'D-3',
		'cast:coordinateStringToArray/empty' => 'D-5',
		'cast:moneyStringToInt/list' => 'D-6',
		'cast:moneyStringToInt/null map' => 'D-6',
		'cast:moneyStringToInt/filled map' => 'D-6',
		'cast:moneyStringToInt/empty list' => 'D-6',
	];

	public function testOpenRegisterAnswersWhatIntegriqAnsweredOrADecisionSaysWhy(): void {
		$recorded    = json_decode((string)file_get_contents(self::FIXTURE), true);
		$differences = [];

		foreach (MappingServiceExecuteMappingGoldenTest::cases() as $name => [$recipe, $input, $list]) {
			$ours = $this->execute(recipe: $recipe, input: $input, list: $list);
			if ($ours !== $recorded['execute'][$name]) {
				$differences['execute:' . $name] = [$ours, $recorded['execute'][$name]];
			}
		}

		$values = (new \ReflectionMethod(MappingServiceCastGoldenTest::class, 'values'))->invoke(null);
		foreach (array_keys(MappingServiceCastGoldenTest::cases()) as $cast) {
			foreach ($recorded['cast'][$cast] as $label => $theirs) {
				$ours = $this->cast(cast: (string)$cast, value: $values[$label]);
				if ($ours !== $theirs) {
					$differences['cast:' . $cast . '/' . $label] = [$ours, $theirs];
				}
			}
		}

		$unexplained = [];
		foreach ($differences as $case => [$ours, $theirs]) {
			if (isset(self::LISTED[$case]) === false && $this->isLenientCast(case: $case, ours: $ours, theirs: $theirs) === false) {
				$unexplained[$case] = ['openregister' => $ours, 'integriq' => $theirs];
			}
		}

		$this->assertSame([], $unexplained, 'A difference no decision in consolidation.md explains.');
		$this->assertSame([], array_values(array_diff(array_keys(self::LISTED), array_keys($differences))), 'A listed decision no longer differs: drop it.');
	}//end testOpenRegisterAnswersWhatIntegriqAnsweredOrADecisionSaysWhy()

	public function testRenderTemplateStringRendersAsIntegriqsCopyDid(): void {
		// Integriq renders a synchronisation endpoint this way: entities decoded, the context as variables.
		$this->assertSame(
			'https://example.org/zaken/42?q=a & b',
			$this->service()->renderTemplateString('https://example.org/zaken/{{ id }}?q={{ q }}', ['id' => 42, 'q' => 'a & b'])
		);
		$this->assertSame('plain', $this->service()->renderTemplateString('plain'));

		$this->expectException(\Twig\Error\Error::class);
		$this->service()->renderTemplateString('{{ id | nosuchfilter }}', ['id' => 1]);
	}//end testRenderTemplateStringRendersAsIntegriqsCopyDid()

	/**
	 * D-4: where Integriq's cast threw a TypeError or warned about a null argument,
	 * OpenRegister casts the value to text first and answers without throwing.
	 *
	 * @param string $case   The case.
	 * @param array  $ours   OpenRegister's outcome.
	 * @param array  $theirs Integriq's outcome.
	 *
	 * @return bool True when D-4 explains the difference.
	 */
	private function isLenientCast(string $case, array $ours, array $theirs): bool {
		if (str_starts_with($case, 'cast:') === false || isset($ours['threw']) === true) {
			return false;
		}

		if (($theirs['threw'] ?? null) === 'TypeError') {
			return true;
		}

		$nullWarnings = array_filter(
			($theirs['warnings'] ?? []),
			static fn (string $warning): bool => str_contains($warning, 'Passing null to parameter')
		);
		unset($theirs['warnings']);
		unset($ours['warnings']);

		return $nullWarnings !== [] && $ours === $theirs;
	}//end isLenientCast()

	/**
	 * OpenRegister's outcome for one execute case, shaped as the recording.
	 *
	 * @param array $recipe The mapping recipe.
	 * @param array $input  The input.
	 * @param bool  $list   Whether to map a list.
	 *
	 * @return array The outcome.
	 */
	private function execute(array $recipe, array $input, bool $list): array {
		$mapping = new Mapping();
		$mapping->hydrate([
			'name' => array_key_exists('name', $recipe) === true ? $recipe['name'] : 'GoldenMapping',
			'mapping' => json_encode($recipe['mapping'] ?? []),
			'passThrough' => $recipe['passThrough'] ?? false,
			'unset' => json_encode($recipe['unset'] ?? []),
			'cast' => json_encode($recipe['cast'] ?? []),
		]);

		return $this->outcome(
			fn (): array => ['output' => ($list === true ? $this->service()->executeListMapping($mapping, $input) : $this->service()->executeMapping($mapping, $input))]
		);
	}//end execute()

	/**
	 * OpenRegister's outcome for one cast of one value, shaped as the recording.
	 *
	 * @param string $cast  The cast.
	 * @param mixed  $value The value.
	 *
	 * @return array The outcome.
	 */
	private function cast(string $cast, mixed $value): array {
		$service    = $this->service();
		$handleCast = new \ReflectionMethod(MappingService::class, 'handleCast');
		$parseCast  = new \ReflectionMethod(MappingService::class, 'parseCast');
		$dot        = new Dot(['f' => $value, 'other' => [1, 2, 3], 'scalar' => 5]);

		return $this->outcome(
			static function () use ($handleCast, $parseCast, $service, $dot, $cast): array {
				$handleCast->invoke($service, $parseCast->invoke($service, $cast) + ['key' => 'f', 'dotArray' => $dot]);
				return ['document' => $dot->all(), 'hasKey' => $dot->has('f')];
			}
		);
	}//end cast()

	/**
	 * Run a call, catching what it throws and the warnings it raises.
	 *
	 * @param callable $call The call.
	 *
	 * @return array The outcome, JSON-normalised.
	 */
	private function outcome(callable $call): array {
		$warnings = [];
		set_error_handler(
			static function (int $errno, string $message) use (&$warnings): bool {
				$warnings[] = $message;
				return true;
			}
		);
		try {
			$result = $call();
		} catch (\Throwable $e) {
			$result = ['threw' => get_class($e), 'message' => $e->getMessage()];
		} finally {
			restore_error_handler();
		}

		if ($warnings !== []) {
			$result['warnings'] = $warnings;
		}

		return json_decode((string)json_encode($result, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true);
	}//end outcome()

	private function service(): MappingService {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));
		$cacheFactory->method('createLocal')->willReturn($this->createMock(ICache::class));

		return new MappingService(
			$this->createMock(MappingMapper::class),
			$cacheFactory,
			$this->createMock(LoggerInterface::class)
		);
	}//end service()
}//end class
