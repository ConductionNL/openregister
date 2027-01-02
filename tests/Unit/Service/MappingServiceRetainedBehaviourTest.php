<?php

/**
 * One mapping engine: the behaviours retained when Integriq's copy was removed
 * (flow-parity-mapping-and-webhooks 7.2).
 *
 * Until Integriq evaluated through OpenRegister (integriq#4365), a parity test
 * compared this engine with a recording of Integriq's copy, and every difference
 * had to match a decision in
 * openspec/changes/archive/2026-12-05-flow-parity-mapping-and-webhooks/consolidation.md (D-1 to D-6).
 * With one implementation left there is nothing to compare, so the answers it
 * agreed on are kept here as a fixture: fixtures/mapping-retained-behaviour.json,
 * over the cases of the two mapping goldens. A change in any answer fails, and
 * each decision is also asserted by name.
 *
 * Regenerate the fixture (only for an intended change, with a reason) with
 * MAPPING_RETAINED_RECORD=1.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/flow-mapping/spec.md#requirement-one-mapping-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Adbar\Dot;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Service\MappingService;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

foreach (['MappingServiceExecuteMappingGoldenTest', 'MappingServiceCastGoldenTest'] as $golden) {
	if (class_exists(__NAMESPACE__ . '\\' . $golden, false) === false) {
		require_once __DIR__ . '/' . $golden . '.php';
	}
}

#[CoversClass(\OCA\OpenRegister\Service\MappingService::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingKeyRewrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\MappingTwigSandbox::class)]
#[UsesClass(\OCA\OpenRegister\Db\ConfigurationValue::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingExtension::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingRuntimeLoader::class)]
#[UsesClass(\OCA\OpenRegister\Twig\MappingTwigInstaller::class)]
class MappingServiceRetainedBehaviourTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/mapping-retained-behaviour.json';

	/**
	 * The casts decision D-4 names: they cast an unexpected value to text instead of throwing.
	 *
	 * @var string[]
	 */
	private const LENIENT_CASTS = ['url', 'urlDecode', 'rawurl', 'rawurlDecode', 'html', 'htmlDecode', 'base64', 'base64Decode', 'utf8', 'bool', 'boolean', 'jsonToArray', 'coordinateStringToArray', 'moneyStringToInt'];

	/**
	 * Casts left out of the fixture: `date` formats the current time, so its answer changes every second.
	 * MappingServiceCastGoldenTest covers it.
	 *
	 * @var string[]
	 */
	private const CLOCK_CASTS = ['date'];

	public function testEveryAnswerIsTheRetainedOne(): void {
		$answers = $this->answers();
		if (getenv('MAPPING_RETAINED_RECORD') === '1') {
			file_put_contents(self::FIXTURE, json_encode($answers, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) . "\n");
		}

		$retained = json_decode((string)file_get_contents(self::FIXTURE), true);
		$changed  = [];
		foreach (['execute', 'cast'] as $part) {
			foreach ($retained[$part] as $case => $answer) {
				if (($answers[$part][$case] ?? null) !== $answer) {
					$changed[$part . ':' . $case] = ['now' => $answers[$part][$case] ?? null, 'retained' => $answer];
				}
			}
		}

		$this->assertSame([], $changed, 'A mapping answer changed from the retained behaviour.');
		$this->assertSame(array_keys($retained['execute']), array_keys($answers['execute']), 'The execute cases changed: re-record.');
		$this->assertSame(array_keys($retained['cast']), array_keys($answers['cast']), 'The cast cases changed: re-record.');
	}//end testEveryAnswerIsTheRetainedOne()

	public function testTheConsolidationDecisionsHold(): void {
		$answers = $this->answers();

		// D-1: the error names the mapping, and a nameless one "Unknown".
		$this->assertStringContainsString(' and message: ', $answers['execute']['twig error']['message']);
		$this->assertStringStartsWith('Error for mapping: Unknown,', $answers['execute']['twig error unnamed']['message']);
		// D-2: plain text on the root rule is a path; a missing path gives an empty document.
		$this->assertSame(['output' => []], $answers['execute']['root hash missing path']);
		// D-3: the nullable boolean keeps "not answered" apart from "no".
		$this->assertNull($answers['cast']['?bool']['empty']['document']['f']);
		$this->assertNull($answers['cast']['?boolean']['empty']['document']['f']);
		// D-4: the casts it names do not abort the mapping on a value they do not expect.
		foreach (self::LENIENT_CASTS as $cast) {
			foreach ($answers['cast'][$cast] as $label => $answer) {
				$this->assertArrayNotHasKey('threw', $answer, "$cast of $label threw");
			}
		}

		// D-5: no coordinates is an empty list.
		$this->assertSame([], $answers['cast']['coordinateStringToArray']['empty']['document']['f']);
		// D-6: money of an array is 0.
		$this->assertSame(0, $answers['cast']['moneyStringToInt']['list']['document']['f']);
	}//end testTheConsolidationDecisionsHold()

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
	 * This engine's answer for every case of the two mapping goldens.
	 *
	 * @return array{execute: array<string, array>, cast: array<string, array<string, array>>} The answers.
	 */
	private function answers(): array {
		$answers = ['execute' => [], 'cast' => []];
		foreach (MappingServiceExecuteMappingGoldenTest::cases() as $name => [$recipe, $input, $list]) {
			$answers['execute'][$name] = $this->execute(recipe: $recipe, input: $input, list: $list);
		}

		$values = (new \ReflectionMethod(MappingServiceCastGoldenTest::class, 'values'))->invoke(null);
		foreach (array_keys(MappingServiceCastGoldenTest::cases()) as $cast) {
			if (in_array($cast, self::CLOCK_CASTS, true) === true) {
				continue;
			}

			foreach ($values as $label => $value) {
				$answers['cast'][$cast][$label] = $this->cast(cast: (string)$cast, value: $value);
			}
		}

		return $answers;
	}//end answers()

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
		$service    = new \OCA\OpenRegister\Service\MappingCaster();
		$handleCast = new \ReflectionMethod(\OCA\OpenRegister\Service\MappingCaster::class, 'handleCast');
		$parseCast  = new \ReflectionMethod(\OCA\OpenRegister\Service\MappingCaster::class, 'parseCast');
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
