<?php

/**
 * A trailing newline never passes an observability identifier check: a metric name, a groupBy
 * or filter field, a label-map column, a table column, an appEnabled app id.
 *
 * A metric name ends up as a line of the Prometheus exposition, so `name\n` would break it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\HealthCheckDescriptor;
use OCA\OpenRegister\AppHost\Observability\MetricDescriptor;
use OCA\OpenRegister\AppHost\Observability\ObservabilityValidationException;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class ObservabilityIdentifierLineEndingTest extends TestCase {

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function metricsWithALineEnding(): array {
		$table = ['kind' => 'tableCount', 'table' => 'oc_jobs'];
		$cases = ['kind' => 'objectCount', 'schema' => 'case'];
		return [
			'a metric name' => [
				['name' => "ok\n", 'source' => $cases],
				'Metric "name" must be a valid Prometheus metric name.',
			],
			'a groupBy field' => [
				['name' => 'ok', 'source' => $cases + ['groupBy' => ["status\n"]]],
				"Metric \"ok\" groupBy field \"status\n\" is invalid.",
			],
			'a labelMap column' => [
				['name' => 'ok', 'source' => $table + ['labelMap' => ["s\n" => 'status']]],
				"Metric \"ok\" labelMap column \"s\n\" is invalid.",
			],
			'a labelDefaults column' => [
				['name' => 'ok', 'source' => $table + ['labelDefaults' => ["s\n" => 0]]],
				"Metric \"ok\" labelDefaults column \"s\n\" is invalid.",
			],
		];
	}//end metricsWithALineEnding()

	#[DataProvider('metricsWithALineEnding')]
	public function testAMetricIdentifierWithALineEndingIsRefused(array $raw, string $message): void {
		$this->expectException(ObservabilityValidationException::class);
		$this->expectExceptionMessage($message);

		MetricDescriptor::fromArray($raw);
	}//end testAMetricIdentifierWithALineEndingIsRefused()

	public function testTheSameIdentifiersWithoutTheLineEndingAreAccepted(): void {
		$table = ['kind' => 'tableCount', 'table' => 'oc_jobs', 'groupBy' => ['s'], 'labelMap' => ['s' => 'status'], 'labelDefaults' => ['s' => 0]];

		$this->assertSame('ok', MetricDescriptor::fromArray(['name' => 'ok', 'source' => $table])->name);
		$grouped = ['kind' => 'objectCount', 'schema' => 'case', 'groupBy' => ['status']];
		$this->assertSame('ok', MetricDescriptor::fromArray(['name' => 'ok', 'source' => $grouped])->name);
	}//end testTheSameIdentifiersWithoutTheLineEndingAreAccepted()

	public function testAnAppIdWithALineEndingIsRefused(): void {
		$this->expectException(ObservabilityValidationException::class);
		$this->expectExceptionMessage('appEnabled check requires a valid "app" id.');

		HealthCheckDescriptor::fromArray(['type' => 'appEnabled', 'app' => "mail\n"]);
	}//end testAnAppIdWithALineEndingIsRefused()

	public function testATableColumnWithALineEndingIsRefused(): void {
		$source = new TableMetricSource($this->createMock(IDBConnection::class), $this->createMock(LoggerInterface::class));
		$assert = new ReflectionMethod(TableMetricSource::class, 'assertColumn');
		$assert->invoke($source, 'status');

		$this->expectException(ObservabilityValidationException::class);
		$this->expectExceptionMessage("Unsafe column identifier \"status\n\".");

		$assert->invoke($source, "status\n");
	}//end testATableColumnWithALineEndingIsRefused()
}//end class
