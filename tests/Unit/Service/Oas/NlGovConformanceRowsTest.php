<?php

/**
 * Tests for the conformance port the report engine reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\ApiConformanceRows;
use OCA\OpenRegister\Service\Oas\NlGovConformanceRows;
use OCA\OpenRegister\Service\Oas\NlGovConformanceService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NlGovConformanceRows::class)]
#[UsesClass(ApiConformanceRows::class)]
class NlGovConformanceRowsTest extends TestCase {
	public function testTheRulesOfTheJudgedDocumentBecomeRowsForThatRegister(): void {
		$service = $this->createMock(NlGovConformanceService::class);
		$service->expects($this->once())->method('report')->with('7')->willReturn(
			['rules' => [['id' => 'r1', 'title' => 'One', 'kind' => 'must', 'result' => 'fail', 'findings' => [['path' => '/a', 'message' => 'm']]]]]
		);

		$rows = (new NlGovConformanceRows($service))->rows(register: '7');

		$this->assertSame([['id' => 'r1', 'title' => 'One', 'level' => 'must', 'result' => 'fail', 'findingCount' => 1, 'findings' => '/a: m', 'deviation' => '', 'ruleset' => '', 'probedAt' => '', 'registerId' => '7']], $rows);
	}

	public function testWithoutARegisterTheCombinedDocumentIsJudged(): void {
		$service = $this->createMock(NlGovConformanceService::class);
		$service->expects($this->once())->method('report')->with(null)->willReturn(['rules' => []]);

		$this->assertSame([], (new NlGovConformanceRows($service))->rows(register: null));
	}
}
