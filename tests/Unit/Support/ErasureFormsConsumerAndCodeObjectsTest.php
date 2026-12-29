<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: ErasureScopeCounter::scopeCounts
 * (zero, with a warning, when the scope cannot be read), FormsAppRows (status
 * per state and expiry, submissionCount falls back to zero), ConsumerGrantListing
 * (row fallbacks for token id and name) and CodeRun::toRequest.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\ConsumerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Service\Consumer\ConsumerGrantListing;
use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunLimits;
use OCA\OpenRegister\Service\FormsAppRows;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter::class)]
#[CoversClass(\OCA\OpenRegister\Service\FormsAppRows::class)]
#[CoversClass(\OCA\OpenRegister\Service\Consumer\ConsumerGrantListing::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\CodeRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\CodeRunLimits::class)]
#[UsesClass(\OCA\OpenRegister\Db\Consumer::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ErasureFormsConsumerAndCodeObjectsTest extends TestCase {

	public function testScopeCountsReadsFilesAndTimeline(): void {
		$object = new ObjectEntity();
		$schema = new Schema();

		$schemas = $this->createStub(ErasureSchemaResolver::class);
		$schemas->method('schemaOf')->willReturn($schema);
		$scope = $this->createMock(ObjectDestructionInterface::class);
		$scope->expects($this->once())->method('previewDestruction')->with($object, $schema)
			->willReturn(['counts' => ['files' => '3', 'timeline' => 7, 'other' => 9]]);

		$counter = new ErasureScopeCounter($scope, $schemas, $this->createStub(LoggerInterface::class));

		$this->assertSame([ErasureBucket::FILES => 3, ErasureBucket::TIMELINE => 7], $counter->scopeCounts($object));
	}//end testScopeCountsReadsFilesAndTimeline()

	public function testScopeCountsAreZeroWhenTheScopeFails(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-1');

		$scope = $this->createStub(ObjectDestructionInterface::class);
		$scope->method('previewDestruction')->willThrowException(new RuntimeException('no files app'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('[ErasurePreview] Could not read the destruction scope', ['uuid' => 'u-1', 'error' => 'no files app']);

		$counter = new ErasureScopeCounter($scope, $this->createStub(ErasureSchemaResolver::class), $logger);

		$this->assertSame([ErasureBucket::FILES => 0, ErasureBucket::TIMELINE => 0], $counter->scopeCounts($object));
	}//end testScopeCountsAreZeroWhenTheScopeFails()

	public function testScopeCountsWithoutCounts(): void {
		$scope = $this->createStub(ObjectDestructionInterface::class);
		$scope->method('previewDestruction')->willReturn([]);

		$counter = new ErasureScopeCounter($scope, $this->createStub(ErasureSchemaResolver::class), $this->createStub(LoggerInterface::class));

		$this->assertSame([ErasureBucket::FILES => 0, ErasureBucket::TIMELINE => 0], $counter->scopeCounts(new ObjectEntity()));
	}//end testScopeCountsWithoutCounts()

	public function testFormsStatus(): void {
		$rows = new FormsAppRows($this->createStub(IDBConnection::class));
		$this->assertSame('archived', $rows->status(1, time() - 10));
		$this->assertSame('draft', $rows->status(2, 0));
		$this->assertSame('closed', $rows->status(0, time() - 10));
		$this->assertSame('closed', $rows->status(0, time()));
		$this->assertSame('open', $rows->status(0, time() + 3600));
		$this->assertSame('open', $rows->status(0, 0));
	}//end testFormsStatus()

	public function testSubmissionCountFallsBackToZero(): void {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('no forms table'));

		$this->assertSame(0, (new FormsAppRows($db))->submissionCount(4));
	}//end testSubmissionCountFallsBackToZero()

	public function testConsumerGrantsRows(): void {
		$named = new Consumer();
		$named->setUuid('c-1');
		$named->setUserId('anna');
		$named->setName('Zaaksysteem');
		$named->setAuthorizationConfiguration(['grant' => ['read' => ['meldingen']], 'other' => 1]);

		$bare = new Consumer();
		$bare->setId(12);

		$consumers = $this->createStub(ConsumerMapperInterface::class);
		$consumers->method('findAll')->willReturn(['x' => $named, 'y' => $bare]);

		$this->assertSame(
			[
				['tokenId' => 'c-1', 'holder' => 'anna', 'name' => 'Zaaksysteem', 'stored' => ['read' => ['meldingen']]],
				['tokenId' => '12', 'holder' => '', 'name' => '12', 'stored' => null],
			],
			(new ConsumerGrantListing($consumers))->consumerGrants()
		);
	}//end testConsumerGrantsRows()

	public function testCodeRunRequest(): void {
		$run = new CodeRun(source: 'return items;', mode: 'all', items: [['a' => 1]], limits: new CodeRunLimits(timeoutMs: 500, memoryMb: 64, egress: ['x' => 'api.example.org']));

		$this->assertSame(
			[
				'source' => 'return items;',
				'mode'   => 'all',
				'items'  => [['a' => 1]],
				'limits' => ['timeoutMs' => 500, 'memoryMb' => 64, 'egress' => ['api.example.org']],
			],
			$run->toRequest()
		);
	}//end testCodeRunRequest()
}//end class
