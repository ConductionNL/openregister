<?php

/**
 * Tests for the write checks of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\ObjectSource\DbalWritePayload;
use PHPUnit\Framework\TestCase;

/**
 * A write payload is limited to scalar columns, and its errors are sanitized.
 */
final class DbalWritePayloadTest extends TestCase {

	/**
	 * The id and metadata keys are dropped; columns pass through.
	 *
	 * @return void
	 */
	public function testWriteValuesKeepsColumns(): void {
		$values = (new DbalWritePayload())->writeValues(
			data: ['id' => '1', '@self' => [], 'name' => 'A', 'age' => null],
			columns: ['name', 'age']
		);
		$this->assertSame(['name' => 'A', 'age' => null], $values);
	}//end testWriteValuesKeepsColumns()

	/**
	 * A property that is not a column is refused with a 400.
	 *
	 * @return void
	 */
	public function testWriteValuesRefusesUnknownColumn(): void {
		try {
			(new DbalWritePayload())->writeValues(data: ['other' => 'x'], columns: ['name']);
			$this->fail('An unknown column was written.');
		} catch (DbalWriteException $e) {
			$this->assertSame(400, $e->getStatusCode());
			$this->assertSame('Property "other" is not a column of the external table.', $e->getMessage());
		}
	}//end testWriteValuesRefusesUnknownColumn()

	/**
	 * A value that is not scalar is refused with a 400.
	 *
	 * @return void
	 */
	public function testWriteValuesRefusesNonScalar(): void {
		$this->expectException(DbalWriteException::class);
		$this->expectExceptionMessage('Property "name" must be a scalar value.');
		(new DbalWritePayload())->writeValues(data: ['name' => ['x']], columns: ['name']);
	}//end testWriteValuesRefusesNonScalar()

	/**
	 * A composite id must have one part per key column.
	 *
	 * @return void
	 */
	public function testWriteIdPairs(): void {
		$payload = new DbalWritePayload();
		$this->assertSame([['a', '1'], ['b', '2']], $payload->writeIdPairs(idColumns: ['a', 'b'], id: '1::2'));
		$this->assertSame([['id', '1::2']], $payload->writeIdPairs(idColumns: ['id'], id: '1::2'));

		try {
			$payload->writeIdPairs(idColumns: ['a', 'b'], id: '1');
			$this->fail('A short composite id was accepted.');
		} catch (DbalWriteException $e) {
			$this->assertSame(400, $e->getStatusCode());
		}
	}//end testWriteIdPairs()

	/**
	 * A unique-constraint violation becomes a sanitized 409.
	 *
	 * @return void
	 */
	public function testTranslateWriteErrorMapsConstraint(): void {
		$driver    = $this->createMock(\Doctrine\DBAL\Driver\Exception::class);
		$exception = new UniqueConstraintViolationException($driver, null);
		$error     = (new DbalWritePayload())->translateWriteError(exception: $exception);
		$this->assertSame(409, $error->getStatusCode());
		$this->assertSame('A unique constraint on the external table was violated.', $error->getMessage());
		$this->assertSame($exception, $error->getPrevious());
	}//end testTranslateWriteErrorMapsConstraint()
}//end class
