<?php

/**
 * DetectorEvaluationRunTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationService}:
 * `effectiveMethod()` reads the backend state, and `evaluate()` runs every
 * corpus document through the named backend, scores it against that backend's
 * detector version, stores the result and returns it; an unknown backend is
 * refused before anything is detected or stored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\BackendDisclosure;
use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation;
use OCA\OpenRegister\Service\Anonymisation\DetectorMeasurement;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationService;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationStore;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCA\OpenRegister\Service\Anonymisation\EvaluationCorpus;
use OCA\OpenRegister\Service\Anonymisation\EvaluationCorpusReader;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DetectorEvaluationService::class)]
#[UsesClass(DetectorEvaluation::class)]
#[UsesClass(DetectorMeasurement::class)]
#[UsesClass(DetectorEvaluationStore::class)]
#[UsesClass(BackendInfo::class)]
#[UsesClass(BackendState::class)]
#[UsesClass(EvaluationCorpus::class)]
#[UsesClass(EvaluationCorpusReader::class)]
#[UsesClass(DetectorVersion::class)]
#[UsesClass(ProbeResult::class)]
final class DetectorEvaluationRunTest extends TestCase {
	use InMemoryAppConfigTrait;

	/** @var TextEntityDetectorInterface&MockObject */
	private TextEntityDetectorInterface $recognition;

	/** @var AnonymisationBackendService&MockObject */
	private AnonymisationBackendService $backends;

	private IAppConfig $appConfig;

	private DetectorEvaluationService $service;

	/**
	 * Set up the doubles and the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->recognition = $this->createMock(TextEntityDetectorInterface::class);
		$this->backends    = $this->createMock(AnonymisationBackendService::class);
		$this->appConfig   = $this->inMemoryAppConfig();
		$time              = $this->createStub(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-06T10:00:00+00:00'));
		$this->service = new DetectorEvaluationService(
			recognition: $this->recognition,
			backends: $this->backends,
			appConfig: $this->appConfig,
			time: $time
		);
	}//end setUp()

	/**
	 * Backend state with a regex backend (with a detector version) and an llm one without.
	 *
	 * @return BackendState
	 */
	private static function state(): BackendState {
		$probe = new ProbeResult(reachable: true, latencyMs: 3, error: null, probedAt: '2026-12-06T09:59:00+00:00');
		return new BackendState(
			recognitionEnabled: true,
			activeMethod: 'llm',
			effectiveMethod: 'regex',
			backends: [
				'regex' => new BackendInfo(name: 'regex', configured: true, probe: $probe, disclosure: new BackendDisclosure(detector: new DetectorVersion(fields: ['engine' => 'regex', 'patternSetVersion' => '7']))),
				'llm'   => new BackendInfo(name: 'llm', configured: true, probe: $probe),
			]
		);
	}//end state()

	/**
	 * Two documents: one name, then one e-mail address.
	 *
	 * @return EvaluationCorpus
	 */
	private static function corpus(): EvaluationCorpus {
		return (new EvaluationCorpusReader())->fromArray(
			data: [
				'name' => 'mini',
				'version' => '2',
				'types' => ['PERSON', 'EMAIL'],
				'documents' => [
					['id' => 'a', 'text' => 'Jan Smit belde.', 'gold' => [['type' => 'PERSON', 'value' => 'Jan Smit', 'start' => 0, 'end' => 8]]],
					['id' => 'b', 'text' => 'Mail a@example.org.', 'gold' => [['type' => 'EMAIL', 'value' => 'a@example.org', 'start' => 5, 'end' => 18]]],
				],
			]
		);
	}//end corpus()

	/**
	 * The effective method is the backend state's.
	 *
	 * @return void
	 */
	public function testEffectiveMethodIsTheStates(): void {
		$this->backends->method('getState')->willReturn(self::state());

		$this->assertSame('regex', $this->service->effectiveMethod());
	}//end testEffectiveMethodIsTheStates()

	/**
	 * Every document is detected with the named method, scored, stored and returned.
	 *
	 * @return void
	 */
	public function testEvaluateScoresStoresAndReturns(): void {
		$this->backends->method('getState')->willReturn(self::state());
		$asked = [];
		$this->recognition->expects($this->exactly(2))->method('detectInText')->willReturnCallback(
			static function (string $text, string $method) use (&$asked): array {
				$asked[] = [$text, $method];
				if ($text === 'Jan Smit belde.') {
					return [['type' => 'PERSON', 'position_start' => 0, 'position_end' => 8, 'confidence' => 0.9]];
				}
				return [];
			}
		);

		$evaluation = $this->service->evaluate(corpus: self::corpus(), method: 'regex');

		$this->assertSame([['Jan Smit belde.', 'regex'], ['Mail a@example.org.', 'regex']], $asked);
		$this->assertSame('regex', $evaluation->method);
		$this->assertSame('mini', $evaluation->corpus);
		$this->assertSame('2', $evaluation->corpusVersion);
		$this->assertSame('7', $evaluation->detector['patternSetVersion']);
		$this->assertSame('2026-12-06T10:00:00+00:00', $evaluation->measuredAt);
		$this->assertSame(1, $evaluation->types['PERSON']['truePositives']);
		$this->assertSame(1, $evaluation->types['EMAIL']['falseNegatives']);
		$stored = (new DetectorEvaluationStore($this->appConfig))->latest('regex');
		$this->assertNotNull($stored);
		$this->assertSame($evaluation->jsonSerialize(), $stored->jsonSerialize());
	}//end testEvaluateScoresStoresAndReturns()

	/**
	 * A backend without a detector version is scored against an empty one.
	 *
	 * @return void
	 */
	public function testBackendWithoutDetectorVersionScoresAgainstAnEmptyOne(): void {
		$this->backends->method('getState')->willReturn(self::state());
		$methods = [];
		$this->recognition->method('detectInText')->willReturnCallback(
			static function (string $text, string $method) use (&$methods): array {
				$methods[] = $method;
				return [];
			}
		);

		$evaluation = $this->service->evaluate(corpus: self::corpus(), method: 'llm');

		$this->assertSame(['llm', 'llm'], $methods);

		$this->assertSame((new DetectorVersion(fields: []))->jsonSerialize(), $evaluation->detector);
		$this->assertNotNull((new DetectorEvaluationStore($this->appConfig))->latest('llm'));
		$this->assertNull((new DetectorEvaluationStore($this->appConfig))->latest('regex'));
	}//end testBackendWithoutDetectorVersionScoresAgainstAnEmptyOne()

	/**
	 * An unknown backend is refused before anything is detected or stored.
	 *
	 * @return void
	 */
	public function testUnknownBackendIsRefused(): void {
		$this->backends->method('getState')->willReturn(self::state());
		$this->recognition->expects($this->never())->method('detectInText');

		try {
			$this->service->evaluate(corpus: self::corpus(), method: 'presidio');
			$this->fail('an unknown backend was evaluated');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('No backend is called "presidio".', $e->getMessage());
		}

		$this->assertNull((new DetectorEvaluationStore($this->appConfig))->latest('presidio'));
	}//end testUnknownBackendIsRefused()
}//end class
