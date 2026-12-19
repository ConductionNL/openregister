<?php

/**
 * SchemaReadBatchTest: several schema reads answered in one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SchemaReadBatch;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each read is answered through the single read, in the order asked, with
 * its status and body; identical reads run once; a malformed batch is refused
 * whole and answers nothing.
 *
 * @spec openspec/changes/schema-reads-in-one-request/specs/runtime-schema-api/spec.md#requirement-several-schema-reads-can-be-asked-in-one-request
 */
class SchemaReadBatchTest extends TestCase {
	/**
	 * The single reads the batch made, as [schema, register, extend].
	 *
	 * @var array<int, array{0: string, 1: string|null, 2: array<int, string>}>
	 */
	private array $calls = [];

	/**
	 * A single read: 404 for schema 'missing', else the schema with what it was asked.
	 *
	 * @return callable
	 */
	private function readOne(): callable {
		return function (string $schema, ?string $register, array $extend): JSONResponse {
			$this->calls[] = [$schema, $register, $extend];
			if ($schema === 'missing') {
				return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: 404);
			}

			return new JSONResponse(data: ['slug' => $schema, 'register' => $register, 'extend' => $extend]);
		};
	}//end readOne()

	/**
	 * Every read answered in order, refusals as the single read answers them.
	 *
	 * @return void
	 */
	public function testEachReadIsAnsweredInTheOrderAsked(): void {
		$response = (new SchemaReadBatch())->respond(
			reads: [
				['schema' => 'case', 'register' => 'dossiq'],
				['schema' => 'missing', 'register' => 'dossiq'],
				['schema' => '12', '_extend' => ['@self.stats']],
			],
			readOne: $this->readOne()
		);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[
				['status' => 200, 'data' => ['slug' => 'case', 'register' => 'dossiq', 'extend' => []]],
				['status' => 404, 'data' => ['error' => 'Schema not found']],
				['status' => 200, 'data' => ['slug' => '12', 'register' => null, 'extend' => ['@self.stats']]],
			],
			$response->getData()['results']
		);
	}//end testEachReadIsAnsweredInTheOrderAsked()

	/**
	 * Identical reads run once and each gets the answer; an empty register is no register.
	 *
	 * @return void
	 */
	public function testIdenticalReadsRunOnce(): void {
		$response = (new SchemaReadBatch())->respond(
			reads: [
				['schema' => 'case', 'register' => 'dossiq'],
				['schema' => 'task', 'register' => ''],
				['schema' => 'case', 'register' => 'dossiq'],
				['schema' => 'task'],
			],
			readOne: $this->readOne()
		);

		$this->assertSame([['case', 'dossiq', []], ['task', null, []]], $this->calls);
		$this->assertCount(4, $response->getData()['results']);
		$this->assertSame($response->getData()['results'][0], $response->getData()['results'][2]);
		$this->assertSame($response->getData()['results'][1], $response->getData()['results'][3]);
	}//end testIdenticalReadsRunOnce()

	/**
	 * Malformed batches.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformedBatches(): array {
		return [
			'missing'            => [null],
			'empty'              => [[]],
			'not a list'         => [['a' => ['schema' => 'case']]],
			'read not an object' => [['case']],
			'no schema'          => [[['register' => 'dossiq']]],
			'empty schema'       => [[['schema' => '']]],
			'schema not scalar'  => [[['schema' => ['case']]]],
			'register not scalar' => [[['schema' => 'case', 'register' => ['dossiq']]]],
			'extend not a list'  => [[['schema' => 'case', '_extend' => ['a' => '@self.stats']]]],
			'extend not strings' => [[['schema' => 'case', '_extend' => [1]]]],
			'too many'           => [array_fill(0, SchemaReadBatch::MAX_READS + 1, ['schema' => 'case'])],
		];
	}//end malformedBatches()

	/**
	 * A malformed batch is refused whole with 400 and answers no read.
	 *
	 * @param mixed $reads The `reads` body parameter.
	 *
	 * @return void
	 */
	#[DataProvider('malformedBatches')]
	public function testAMalformedBatchIsRefusedWhole(mixed $reads): void {
		$response = (new SchemaReadBatch())->respond(reads: $reads, readOne: $this->readOne());

		$this->assertSame(400, $response->getStatus());
		$this->assertArrayHasKey('error', $response->getData());
		$this->assertSame([], $this->calls);
	}//end testAMalformedBatchIsRefusedWhole()
}//end class
