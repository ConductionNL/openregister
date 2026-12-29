<?php

/**
 * HardeningTemplateReport loads the seeded template by its slug and answers from it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Search\Service\Reporting\HardeningReportAnswer;
use OCA\OpenRegister\Search\Service\Reporting\HardeningTemplateReport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\HardeningTemplateReport
 */
final class HardeningTemplateReportTest extends TestCase {

	public function testTheTemplateFoundByItsSlugIsAnswered(): void {
		$template = ['slug' => 'hardening-report', 'sections' => [['key' => 'controls']]];
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($template);

		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->expects($this->once())->method('find')->with('hardening-report')->willReturn($entity);

		$answer = $this->createMock(HardeningReportAnswer::class);
		$answer->expects($this->once())->method('answer')->with($template)->willReturn(['meetsAllFloors' => false, 'failing' => ['csp']]);

		$report = (new HardeningTemplateReport(objects: $objects, answer: $answer))->report();

		$this->assertSame(['meetsAllFloors' => false, 'failing' => ['csp']], $report);
	}

	public function testAMissingTemplateIsNotAnsweredAndThrows(): void {
		$objects = $this->createMock(MagicObjectFinderInterface::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('no template'));

		$answer = $this->createMock(HardeningReportAnswer::class);
		$answer->expects($this->never())->method('answer');

		$this->expectException(DoesNotExistException::class);
		(new HardeningTemplateReport(objects: $objects, answer: $answer))->report();
	}
}
