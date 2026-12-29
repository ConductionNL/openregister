<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: RelationLoadRun (start and done log
 * context), ObjectSlugChangeSet (withChanges, withCounters merge),
 * ConsentPropertyWrite (entries re-indexed, non-arrays empty) and BoundedRun
 * (clampFirst truncation, consume, deadline with an injected clock).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use GraphQL\Error\Error;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\GraphQL\BoundedRun;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsentPropertyWrite;
use OCA\OpenRegister\Service\Object\ObjectSlugChangeSet;
use OCA\OpenRegister\Service\Object\RelationLoadRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\RelationLoadRun::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectSlugChangeSet::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\ConsentPropertyWrite::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\BoundedRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class RunContextChangeSetAndBoundObjectsTest extends TestCase {

	public function testRelationLoadRunContexts(): void {
		$run = new RelationLoadRun(requested: 120, batches: 3, start: microtime(true) - 0.3);

		$this->assertSame(
			['totalRelationships' => 120, 'batchSize' => 50, 'totalBatches' => 3, 'strategy' => 'batched_sequential'],
			$run->startContext()
		);

		$done = $run->doneContext(117);
		$this->assertSame(120, $done['totalRequested']);
		$this->assertSame(117, $done['totalLoaded']);
		$this->assertMatchesRegularExpression('/^\d+(\.\d+)?ms$/D', $done['totalTime']);
		$this->assertGreaterThanOrEqual(300.0, (float) $done['totalTime']);
		$this->assertEqualsWithDelta((float) $done['totalTime'] / 3, (float) $done['avgPerBatch'], 0.02);
	}//end testRelationLoadRunContexts()

	public function testObjectSlugChangeSetCopies(): void {
		$register = new Register();
		$schema   = new Schema();
		$set      = new ObjectSlugChangeSet(register: $register, schema: $schema, changes: [['old' => 'a']], summary: ['planned' => 1, 'renamed' => 0]);

		$changed = $set->withChanges([['old' => 'b']]);
		$counted = $set->withCounters(['renamed' => 1, 'skipped' => 2]);

		$this->assertSame([['old' => 'a']], $set->changes);
		$this->assertSame([['old' => 'b']], $changed->changes);
		$this->assertSame(['planned' => 1, 'renamed' => 0], $changed->summary);
		$this->assertSame($register, $changed->register);
		$this->assertSame($schema, $counted->schema);
		$this->assertSame(['planned' => 1, 'renamed' => 1, 'skipped' => 2], $counted->summary);
		$this->assertSame([['old' => 'a']], $counted->changes);
	}//end testObjectSlugChangeSetCopies()

	public function testConsentPropertyWriteEntries(): void {
		$write = new ConsentPropertyWrite(
			name: 'consents',
			annotation: [],
			incoming: ['x' => ['purpose' => 'mail'], 'y' => ['purpose' => 'sms']],
			persisted: 'not a list'
		);

		$this->assertSame([['purpose' => 'mail'], ['purpose' => 'sms']], $write->incomingEntries());
		$this->assertSame([], $write->persistedEntries());
		$this->assertSame([], (new ConsentPropertyWrite('c', [], null, null))->incomingEntries());
	}//end testConsentPropertyWriteEntries()

	public function testBoundedRunClampsAndMarksTruncation(): void {
		$run = new BoundedRun(rowCap: 10, deadline: PHP_FLOAT_MAX);

		$this->assertSame(4, $run->clampFirst(4));
		$this->assertFalse($run->truncated());
		$run->consume(4);
		$run->consume(-3);
		$this->assertSame(4, $run->rowsReturned());

		$this->assertSame(6, $run->clampFirst(6));
		$this->assertFalse($run->truncated());
		$this->assertSame(6, $run->clampFirst(7));
		$this->assertTrue($run->truncated());

		$run->consume(50);
		$this->assertSame(10, $run->rowsReturned());
		$this->assertSame(0, $run->clampFirst(1));
	}//end testBoundedRunClampsAndMarksTruncation()

	public function testBoundedRunNegativeRequestIsZeroWithoutTruncation(): void {
		$run = new BoundedRun(rowCap: 5, deadline: PHP_FLOAT_MAX);

		$this->assertSame(0, $run->clampFirst(-2));
		$this->assertFalse($run->truncated());
	}//end testBoundedRunNegativeRequestIsZeroWithoutTruncation()

	public function testBoundedRunDeadline(): void {
		$run = new BoundedRun(rowCap: 5, deadline: 100.0);

		$run->assertWithinDeadline(static fn (): float => 100.0);

		try {
			$run->assertWithinDeadline(static fn (): float => 100.5);
			$this->fail('Expected a timeout error.');
		} catch (Error $error) {
			$this->assertSame(BoundedRun::TIMEOUT_CODE, $error->getExtensions()['code']);
		}

		$this->expectException(Error::class);
		$run->assertWithinDeadline();
	}//end testBoundedRunDeadline()
}//end class
