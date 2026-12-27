<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the bulk endpoint responses (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkRefusals;
use PHPUnit\Framework\TestCase;

/**
 * The answers of the bulk endpoints: the delete summary and the refusals.
 */
class BulkRefusalsTest extends TestCase {

	/**
	 * A bulk delete that removed everything succeeds and counts the cascade.
	 *
	 * @return void
	 */
	public function testACompleteBulkDeleteSucceeds(): void {
		$response = BulkRefusals::bulkDeleteResponse(
			uuids: ['a', 'b'],
			result: ['deleted_uuids' => ['a', 'b'], 'skipped_uuids' => [], 'cascade_count' => 3]
		);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'success' => true, 'message' => 'Bulk delete operation completed successfully',
				'deleted_count' => 2, 'deleted_uuids' => ['a', 'b'], 'requested_count' => 2,
				'skipped_count' => 0, 'skipped_uuids' => [], 'skipped_reasons' => [], 'cascade_count' => 3, 'total_affected' => 5,
			],
			actual: $response->getData()
		);
	}//end testACompleteBulkDeleteSucceeds()

	/**
	 * A bulk delete that was refused some objects says how many, and why.
	 *
	 * @return void
	 */
	public function testAPartlyRefusedBulkDeleteSaysHowMany(): void {
		$data = BulkRefusals::bulkDeleteResponse(
			uuids: ['a', 'b', 'c'],
			result: ['deleted_uuids' => ['a'], 'skipped_uuids' => ['b', 'c'], 'skipped_reasons' => ['b' => 'locked'], 'cascade_count' => 0]
		)->getData();

		$this->assertFalse(condition: $data['success']);
		$this->assertSame(expected: 'Bulk delete completed with 2 of 3 objects refused; see skipped_reasons.', actual: $data['message']);
		$this->assertSame(expected: [2, ['b' => 'locked'], 1], actual: [$data['skipped_count'], $data['skipped_reasons'], $data['total_affected']]);
	}//end testAPartlyRefusedBulkDeleteSaysHowMany()

	/**
	 * The refusals answer with their status and say what is wrong.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$cases = [
			[BulkRefusals::rowWithoutSchema(), 400, 'Every object of a mixed-schema bulk write must name its schema in @self.schema.'],
			[BulkRefusals::arrayRequired(field: 'uuids'), 400, 'Invalid input. "uuids" array is required.'],
			[BulkRefusals::forbidden(error: 'Not yours'), 403, 'Not yours'],
			[BulkRefusals::invalidId(what: 'schema'), 400, 'Invalid schema ID. Must be numeric.'],
		];

		foreach ($cases as [$response, $status, $error]) {
			$this->assertSame(expected: [$status, ['error' => $error]], actual: [$response->getStatus(), $response->getData()]);
		}
	}//end testRefusals()

	/**
	 * Deleting a schema's objects reports what was deleted and whether hard.
	 *
	 * @return void
	 */
	public function testSchemaDeleteResponses(): void {
		$result = ['deleted_count' => 2, 'deleted_uuids' => ['a', 'b'], 'schema_id' => 7, 'register_id' => 3];

		$this->assertSame(
			expected: [
				'success' => true, 'message' => 'Schema objects deletion completed successfully',
				'deleted_count' => 2, 'deleted_uuids' => ['a', 'b'], 'schema_id' => 7, 'hard_delete' => true,
			],
			actual: BulkRefusals::schemaDeleteResponse(result: $result, hardDelete: true)->getData()
		);
		$this->assertSame(
			expected: ['register_id' => 3, 'schema_id' => 7, 'hard_delete' => false],
			actual: array_intersect_key(
				BulkRefusals::schemaObjectsDeleteResponse(result: $result, hardDelete: false)->getData(),
				['register_id' => 0, 'schema_id' => 0, 'hard_delete' => 0]
			)
		);
	}//end testSchemaDeleteResponses()
}//end class
