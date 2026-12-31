<?php

/**
 * Tests for the store that keeps each backend's latest detector evaluation.
 *
 * Pins that an evaluation is kept under its backend's own config key, that a new
 * run replaces the last one, that an unmeasured or unreadable backend reads as
 * null, and that the report says whether the stored evaluation still describes
 * the backend's current detector (hiding the figures when it does not).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationStore;
use OCA\OpenRegister\Service\Anonymisation\DetectorMeasurement;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DetectorEvaluationStore.
 */
class DetectorEvaluationStoreTest extends TestCase {

	/**
	 * @var array<string, string> The config values kept, by key.
	 */
	private array $config = [];

	private IAppConfig&MockObject $appConfig;

	private DetectorEvaluationStore $store;

	protected function setUp(): void {
		parent::setUp();
		$this->config    = [];
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->assertSame('openregister', $app);
				$this->config[$key] = $value;
				return true;
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default): string => ($this->config[$key] ?? $default)
		);
		$this->store = new DetectorEvaluationStore($this->appConfig);
	}

	private function detector(string $engineVersion): array {
		return ['engine' => 'presidio', 'engineVersion' => $engineVersion, 'model' => 'm', 'modelVersion' => '1', 'patternSetVersion' => 'p1', 'datasets' => []];
	}

	private function evaluation(string $method, string $engineVersion, string $corpusVersion = 'v1'): DetectorEvaluation {
		return new DetectorEvaluation(
			new DetectorMeasurement($method, $this->detector($engineVersion), '2026-12-01T10:00:00+00:00'),
			'dutch-names',
			$corpusVersion,
			['BSN' => ['precision' => 1.0, 'recall' => 0.5, 'support' => 2, 'truePositives' => 1, 'falsePositives' => 0, 'falseNegatives' => 1]]
		);
	}

	public function testABackendNeverMeasuredHasNoEvaluation(): void {
		$this->assertNull($this->store->latest('presidio'));
		$this->assertNull($this->store->reportFor('presidio', new DetectorVersion($this->detector('1'))));
	}

	public function testAnEvaluationIsKeptUnderItsBackendsOwnKeyAndReadBack(): void {
		$this->store->save($this->evaluation('presidio', '1'));

		$this->assertSame(['anonymisation_evaluation_presidio'], array_keys($this->config));
		$latest = $this->store->latest('presidio');
		$this->assertSame('presidio', $latest->method);
		$this->assertSame('dutch-names', $latest->corpus);
		$this->assertSame('v1', $latest->corpusVersion);
		$this->assertSame(0.5, $latest->types['BSN']['recall']);
		$this->assertNull($this->store->latest('regex'));
	}

	public function testANewRunReplacesTheLastOneOfThatBackendOnly(): void {
		$this->store->save($this->evaluation('presidio', '1', 'v1'));
		$this->store->save($this->evaluation('regex', '1', 'v9'));
		$this->store->save($this->evaluation('presidio', '1', 'v2'));

		$this->assertSame('v2', $this->store->latest('presidio')->corpusVersion);
		$this->assertSame('v9', $this->store->latest('regex')->corpusVersion);
	}

	public function testAnUnreadableStoredValueReadsAsNeverMeasured(): void {
		$this->config['anonymisation_evaluation_presidio'] = 'not json';

		$this->assertNull($this->store->latest('presidio'));
	}

	public function testTheReportKeepsTheFiguresWhileTheDetectorIsUnchanged(): void {
		$this->store->save($this->evaluation('presidio', '1'));

		$report = $this->store->reportFor('presidio', new DetectorVersion($this->detector('1')));

		$this->assertTrue($report['current']);
		$this->assertArrayHasKey('types', $report);
	}

	public function testTheReportHidesTheFiguresOnceTheDetectorHasChanged(): void {
		$this->store->save($this->evaluation('presidio', '1'));

		$report = $this->store->reportFor('presidio', new DetectorVersion($this->detector('2')));

		$this->assertFalse($report['current']);
		$this->assertArrayNotHasKey('types', $report);
		$this->assertSame('presidio', $report['method']);
	}
}
