<?php

/**
 * CountableSearchTrailTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SearchTrail;

use DateTime;
use OCA\OpenRegister\Db\ComplianceMapperBindings;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\CountableSearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailLogInterface;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Kernel\Contracts\CountableSearchTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\DateSpan;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\SearchTrailWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */
#[CoversClass(CountableSearchTrail::class)]
#[UsesClass(SearchTrail::class)]
#[UsesClass(SearchTrailCriteria::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(SearchTrailWindow::class)]
#[UsesClass(DateSpan::class)]
final class CountableSearchTrailTest extends TestCase {

	public function testCountPassesTheFiltersAndRangeAsCriteria(): void {
		$from = new DateTime('2026-03-01 00:00:00');
		$to = new DateTime('2026-03-31 23:59:59');
		$log = $this->createMock(SearchTrailLogInterface::class);
		$log->expects($this->once())->method('count')
			->with($this->callback(static fn (SearchTrailCriteria $c): bool => $c->filters === ['register' => 4] && $c->from === $from && $c->to === $to))
			->willReturn(7);

		$this->assertSame(7, (new CountableSearchTrail($log))->count(new SearchTrailWindow(['register' => 4], new DateSpan($from, $to))));
	}

	public function testRowsAsksForTheLimitAndAnswersSerialisedEntries(): void {
		$entry = new SearchTrail();
		$entry->setRegister(2);
		$entry->setUser('ada');
		$log = $this->createMock(SearchTrailLogInterface::class);
		$log->expects($this->once())->method('findAll')
			->with(
				$this->callback(static fn (ListQuery $q): bool => $q->limit === 11),
				$this->callback(static fn (SearchTrailCriteria $c): bool => $c->filters === ['expires' => 'IS NULL'])
			)
			->willReturn([$entry]);

		$rows = (new CountableSearchTrail($log))->rows(new SearchTrailWindow(['expires' => 'IS NULL'], new DateSpan(new DateTime('2026-01-01'), new DateTime('2026-12-31'))), 11);

		$this->assertCount(1, $rows);
		$this->assertSame(2, $rows[0]['register']);
		$this->assertSame('ada', $rows[0]['user']);
	}

	public function testEveryDependencyIsBoundSoTheContainerCanBuildIt(): void {
		$this->assertSame(CountableSearchTrail::class, ComplianceMapperBindings::BINDINGS[CountableSearchTrailInterface::class] ?? null);
		foreach ((new ReflectionClass(CountableSearchTrail::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			$type = $parameter->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$bound = ComplianceMapperBindings::BINDINGS[$type->getName()] ?? null;
			$this->assertNotNull($bound, $type->getName() . ' is bound');
			$this->assertTrue(is_subclass_of($bound, $type->getName()), $bound . ' implements ' . $type->getName());
		}
	}
}
