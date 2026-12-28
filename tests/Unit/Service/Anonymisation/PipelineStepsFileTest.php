<?php

/**
 * Pins the anonymisation pipeline's step table, read from the JSON file beside PipelineSteps.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Service\Anonymisation\PipelineSteps
 */
final class PipelineStepsFileTest extends TestCase {

	public function testTheTableIsTheConstantItReplaced(): void {
		$steps = (new ReflectionMethod(PipelineSteps::class, 'steps'))->invoke(null);

		// The sha256 of json_encode() of the STEPS constant this file replaced.
		$this->assertSame('e57e7b9af9c3d4aba5d5cfcfeca3a9e6795074963c66abb3bd04745ca64415a0', hash('sha256', json_encode($steps)));
	}//end testTheTableIsTheConstantItReplaced()

	public function testEveryStepIdConstantIsAStepInTheFile(): void {
		$ids = [
			PipelineSteps::ANONYMISER, PipelineSteps::PDF_TEXT_REPLACER, PipelineSteps::PDF_METADATA_SANITISER,
			PipelineSteps::DOCX_SANITISER, PipelineSteps::ODT_SANITISER, PipelineSteps::XLSX_SANITISER,
			PipelineSteps::PPTX_SANITISER, PipelineSteps::IMAGE_BURNER,
		];

		$this->assertSame($ids, (new PipelineSteps())->ids());
	}//end testEveryStepIdConstantIsAStepInTheFile()

	public function testTheImageBurnerCoversEveryStandaloneImageType(): void {
		$types = (new PipelineSteps())->mimeTypes(PipelineSteps::IMAGE_BURNER);

		$this->assertSame(PipelineSteps::IMAGE_TYPES, array_slice($types, 0, count(PipelineSteps::IMAGE_TYPES)));
		$this->assertContains('application/pdf', $types);
	}//end testTheImageBurnerCoversEveryStandaloneImageType()
}//end class
