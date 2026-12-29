<?php

/**
 * Tests for ExportRunFilters: the filters of the export run listing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ExportRunFilters;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(ExportRunFilters::class)]
final class ExportRunFiltersTest extends TestCase {

	private function filters(array $params): ExportRunFilters {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);
		return new ExportRunFilters($request, new DateTimeNormalizer(new NullLogger()));
	}

	public function testOnlyKnownNonEmptyFiltersAreKeptAsStrings(): void {
		$filters = $this->filters(['status' => 'done', 'format' => '', 'unknown' => 'x', 'actor' => 7]);

		$this->assertSame(['status' => 'done', 'actor' => '7'], $filters->requested());
	}

	public function testAnUnparsablePeriodIsRefusedWith400(): void {
		$filters = $this->filters([]);

		$refusal = $filters->periodRefusal(['from' => 'not a date at all']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $refusal?->getStatus());
		$this->assertNull($filters->periodRefusal(['from' => '2027-01-01', 'until' => '2027-02-01']));
	}

	public function testThePeriodBecomesDates(): void {
		$period = $this->filters([])->period(['from' => '2027-01-05', 'status' => 'done']);

		$this->assertSame(['from'], array_keys($period));
		$this->assertSame('2027-01-05', $period['from']->format('Y-m-d'));
	}

	public function testTheListQueryClampsThePageAndCarriesThePeriodAsDates(): void {
		$query = $this->filters(params: ['limit' => '500', 'offset' => '-3'])->listQuery(filters: ['status' => 'done', 'from' => '2027-01-05']);

		$this->assertSame(200, $query->limit);
		$this->assertSame(0, $query->offset);
		$this->assertSame('done', $query->filters['status']);
		$this->assertSame('2027-01-05', $query->filters['from']->format('Y-m-d'));
	}

	public function testTheListQueryDefaultsToFiftyFromTheStart(): void {
		$query = $this->filters(params: [])->listQuery(filters: []);

		$this->assertSame(50, $query->limit);
		$this->assertSame(0, $query->offset);
		$this->assertSame([], $query->filters);
	}
}
