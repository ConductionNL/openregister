<?php

/**
 * Direct tests for SchemaListing::allOrSkip(): every schema unfiltered, or null with a note.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Repair\SchemaListing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Repair\SchemaListing::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SchemaListingTest extends TestCase {

	/**
	 * Every schema is listed past RBAC and multitenancy, and nothing is logged.
	 *
	 * @return void
	 */
	public function testListsEverySchemaUnfiltered(): void {
		$schemas = [new Schema(), new Schema()];
		$mapper  = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->once())->method('findAll')
			->willReturnCallback(
				function (...$args) use ($schemas): array {
					// Positions 6 and 7 are _rbac and _multitenancy.
					$this->assertFalse($args[6]);
					$this->assertFalse($args[7]);
					return $schemas;
				}
			);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());

		$this->assertSame($schemas, (new SchemaListing($mapper, $logger))->allOrSkip('Step'));
	}//end testListsEverySchemaUnfiltered()

	/**
	 * A failing listing gives null and an info line naming the step and the reason.
	 *
	 * @return void
	 */
	public function testAFailingListingIsSkippedWithANote(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAll')->willThrowException(new RuntimeException('no table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('[FillSomething] Could not list schemas, skipping: no table');

		$this->assertNull((new SchemaListing($mapper, $logger))->allOrSkip('FillSomething'));
	}//end testAFailingListingIsSkippedWithANote()

	/**
	 * An Error (not only an Exception) is caught too.
	 *
	 * @return void
	 */
	public function testAnErrorIsCaughtToo(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('findAll')->willThrowException(new \TypeError('bad'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');

		$this->assertNull((new SchemaListing($mapper, $logger))->allOrSkip('Step'));
	}//end testAnErrorIsCaughtToo()
}//end class
