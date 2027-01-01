<?php

/**
 * ContentPipelineReportTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\ContentPipelineReport;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The report of the anonymisation content pipeline: every step, its label, whether it runs and the files it applies to.
 */
#[CoversClass(ContentPipelineReport::class)]
#[UsesClass(BackendState::class)]
#[UsesClass(PipelineSteps::class)]
class ContentPipelineReportTest extends TestCase {

	private function report(bool $recognitionEnabled): array {
		$backend = $this->createStub(AnonymisationBackendServiceInterface::class);
		$backend->method('getState')->willReturn(
			new BackendState(recognitionEnabled: $recognitionEnabled, activeMethod: 'regex', effectiveMethod: 'regex', backends: [])
		);

		return (new ContentPipelineReport(backend: $backend, steps: new PipelineSteps()))->report();
	}//end report()

	private static function entry(array $report, string $step): array {
		foreach ($report as $entry) {
			if ($entry['step'] === $step) {
				return $entry;
			}
		}

		self::fail('No report entry for '.$step);
	}//end entry()

	public function testEveryPipelineStepIsReportedInOrder(): void {
		$report = $this->report(recognitionEnabled: true);

		$this->assertSame((new PipelineSteps())->ids(), array_column($report, 'step'));
		foreach ($report as $entry) {
			$this->assertSame(['step', 'label', 'state', 'setting', 'appliesTo'], array_keys($entry));
		}
	}//end testEveryPipelineStepIsReportedInOrder()

	public function testTheAnonymiserIsOnWhenRecognitionIsEnabled(): void {
		$entry = self::entry(report: $this->report(recognitionEnabled: true), step: PipelineSteps::ANONYMISER);

		$this->assertSame(ContentPipelineReport::STATE_ON, $entry['state']);
		$this->assertSame('entityRecognitionEnabled', $entry['setting']);
		$this->assertNull($entry['appliesTo']);
		$this->assertSame('Anonymiser (detected entities replaced by placeholders)', $entry['label']);
	}//end testTheAnonymiserIsOnWhenRecognitionIsEnabled()

	public function testTheAnonymiserIsOffWhenRecognitionIsDisabled(): void {
		$entry = self::entry(report: $this->report(recognitionEnabled: false), step: PipelineSteps::ANONYMISER);

		$this->assertSame(ContentPipelineReport::STATE_OFF, $entry['state']);
	}//end testTheAnonymiserIsOffWhenRecognitionIsDisabled()

	public function testStepsWithoutASettingAreAlwaysOnWhateverTheBackend(): void {
		foreach ([true, false] as $enabled) {
			$entry = self::entry(report: $this->report(recognitionEnabled: $enabled), step: PipelineSteps::PDF_TEXT_REPLACER);

			$this->assertSame(ContentPipelineReport::STATE_ALWAYS_ON, $entry['state']);
			$this->assertNull($entry['setting']);
			$this->assertSame(['application/pdf'], $entry['appliesTo']);
		}
	}//end testStepsWithoutASettingAreAlwaysOnWhateverTheBackend()
}//end class
