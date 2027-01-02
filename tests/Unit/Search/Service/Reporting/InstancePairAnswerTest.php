<?php

/**
 * Unit tests for one register and schema pair's answer to an instance-wide count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\InstancePairAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

#[CoversClass(InstancePairAnswer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(SchemaNotInRegisterException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
final class InstancePairAnswerTest extends TestCase {
	private function query(): AggregationQuery {
		return AggregationQuery::grouped(metric: 'count', field: null, filter: [], groupBy: null);
	}

	private function answerFailingWith(Throwable $failure, LoggerInterface $logger): ?array {
		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willThrowException($failure);

		return (new InstancePairAnswer($runner, $logger))->of(['1', '10'], $this->query());
	}

	public function testThePairsEnvelopeIsReturned(): void {
		$runner = $this->createMock(AdhocAggregationInterface::class);
		$runner->method('runAdhocByRef')->willReturn(['count' => 5]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertSame(['count' => 5], (new InstancePairAnswer($runner, $logger))->of(['1', '10'], $this->query()));
	}//end testThePairsEnvelopeIsReturned()

	public function testAPairTheReaderMayNotAggregateAddsNothingAndLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertNull($this->answerFailingWith(new NotAuthorizedException('no'), $logger));
	}//end testAPairTheReaderMayNotAggregateAddsNothingAndLogsNothing()

	public function testASchemaNotInItsRegisterCauseAddsNothingAndLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$failure = new RuntimeException('gone', 0, new SchemaNotInRegisterException(schemaSlug: '10', registerId: 1));

		$this->assertNull($this->answerFailingWith($failure, $logger));
	}//end testASchemaNotInItsRegisterCauseAddsNothingAndLogsNothing()

	public function testARegisterNotFoundCauseAddsNothingAndLogsNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$failure = new RuntimeException('gone', 0, new RegisterNotFoundException('1'));

		$this->assertNull($this->answerFailingWith($failure, $logger));
	}//end testARegisterNotFoundCauseAddsNothingAndLogsNothing()

	public function testADatabaseErrorWordedNotFoundIsLoggedAndRethrownNotCountedAsZero(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->anything(),
			$this->callback(static fn (array $context): bool => $context['register'] === '1' && $context['schema'] === '10')
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Base table or view not found');

		$this->answerFailingWith(new RuntimeException('SQLSTATE[42S02]: Base table or view not found'), $logger);
	}//end testADatabaseErrorWordedNotFoundIsLoggedAndRethrownNotCountedAsZero()
}//end class
