<?php

/**
 * Tests for the list of content-altering pipeline steps and their outcomes.
 *
 * Pins the step order, a step's label and MIME types (and the fallbacks for an
 * unknown step), and the outcome of every step in one run: `not-applicable` for
 * a file type the step does not serve, `ran` for a step that ran, and `skipped`
 * with a reason for an applicable step that did not run.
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
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-every-content-altering-step-reports-its-state-req-adi-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PipelineSteps.
 */
class PipelineStepsTest extends TestCase {

	private const PDF = 'application/pdf';

	private PipelineSteps $steps;

	protected function setUp(): void {
		parent::setUp();
		$this->steps = new PipelineSteps();
	}

	public function testTheStepsAreListedInPipelineOrder(): void {
		$this->assertSame(
			[
				'anonymiser',
				'pdf-text-replacer',
				'pdf-metadata-sanitiser',
				'docx-sanitiser',
				'odt-sanitiser',
				'xlsx-sanitiser',
				'pptx-sanitiser',
				'image-burner',
			],
			$this->steps->ids()
		);
	}

	public function testAStepHasALabelAndAnUnknownStepIsLabelledByItsId(): void {
		$this->assertSame('PDF text replacer', $this->steps->label(PipelineSteps::PDF_TEXT_REPLACER));
		$this->assertSame('no-such-step', $this->steps->label('no-such-step'));
	}

	public function testEveryStepHasANonEmptyLabel(): void {
		foreach ($this->steps->ids() as $step) {
			$this->assertNotSame($step, $this->steps->label($step), "Step $step has no label of its own.");
		}
	}

	public function testTheMimeTypesOfAStepAreNullForEveryTypeOtherwiseListed(): void {
		$this->assertNull($this->steps->mimeTypes(PipelineSteps::ANONYMISER));
		$this->assertSame([self::PDF], $this->steps->mimeTypes(PipelineSteps::PDF_TEXT_REPLACER));
		$this->assertNull($this->steps->mimeTypes('no-such-step'));
	}

	public function testTheImageBurnerServesImagesPdfAndTextDocuments(): void {
		$types = $this->steps->mimeTypes(PipelineSteps::IMAGE_BURNER);

		foreach ([...PipelineSteps::IMAGE_TYPES, self::PDF] as $expected) {
			$this->assertContains($expected, $types);
		}
		$this->assertNotContains('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $types);
	}

	public function testOutcomesForAPdfThatRanOnlyTheAnonymiserAndTheTextReplacer(): void {
		$outcomes = $this->steps->outcomes(['anonymiser', 'pdf-text-replacer'], self::PDF);

		$this->assertSame(['outcome' => 'ran'], $outcomes['anonymiser']);
		$this->assertSame(['outcome' => 'ran'], $outcomes['pdf-text-replacer']);
		$this->assertSame(
			['outcome' => 'skipped', 'reason' => 'the step did not run for this file'],
			$outcomes['pdf-metadata-sanitiser']
		);
		$this->assertSame(['outcome' => 'skipped', 'reason' => 'the step did not run for this file'], $outcomes['image-burner']);
		$this->assertSame(['outcome' => 'not-applicable'], $outcomes['docx-sanitiser']);
		$this->assertSame(['outcome' => 'not-applicable'], $outcomes['xlsx-sanitiser']);
		$this->assertSame($this->steps->ids(), array_keys($outcomes));
	}

	public function testAStepThatDoesNotApplyIsNotApplicableEvenWhenItIsReportedAsRun(): void {
		$outcomes = $this->steps->outcomes(['docx-sanitiser'], self::PDF);

		$this->assertSame(['outcome' => 'not-applicable'], $outcomes['docx-sanitiser']);
	}

	public function testAnUnknownFileTypeLeavesOnlyTheAnonymiserApplicable(): void {
		$outcomes = $this->steps->outcomes([], 'text/plain');

		$this->assertSame('skipped', $outcomes['anonymiser']['outcome']);
		unset($outcomes['anonymiser']);
		$this->assertSame(['not-applicable'], array_values(array_unique(array_column($outcomes, 'outcome'))));
	}
}
