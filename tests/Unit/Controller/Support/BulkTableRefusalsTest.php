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
 * @spec exclude Unit test of the whole-table bulk delete answers (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\BulkTableRefusals;
use PHPUnit\Framework\TestCase;

/**
 * The answers of the whole-table delete endpoints and the refusal of a non-numeric id.
 */
class BulkTableRefusalsTest extends TestCase {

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
			actual: BulkTableRefusals::schemaDeleteResponse(result: $result, hardDelete: true)->getData()
		);
		$this->assertSame(
			expected: ['register_id' => 3, 'schema_id' => 7, 'hard_delete' => false],
			actual: array_intersect_key(
				BulkTableRefusals::schemaObjectsDeleteResponse(result: $result, hardDelete: false)->getData(),
				['register_id' => 0, 'schema_id' => 0, 'hard_delete' => 0]
			)
		);
	}//end testSchemaDeleteResponses()

	/**
	 * An id that is not numeric is refused with a 400 that names what the id is for.
	 *
	 * @return void
	 */
	public function testAnIdThatIsNotNumericIsRefused(): void {
		foreach (['schema', 'register'] as $what) {
			$response = BulkTableRefusals::invalidId(what: $what);
			$this->assertSame(expected: [400, ['error' => 'Invalid ' . $what . ' ID. Must be numeric.']], actual: [$response->getStatus(), $response->getData()]);
		}
	}//end testAnIdThatIsNotNumericIsRefused()

	/**
	 * Deleting every object of a register reports what was deleted and whether hard.
	 *
	 * @return void
	 */
	public function testRegisterDeleteResponseCountsTheRegister(): void {
		$result = ['deleted_count' => 1, 'deleted_uuids' => ['a'], 'register_id' => 3];

		$this->assertSame(
			expected: [
				'success' => true, 'message' => 'Register objects deletion completed successfully',
				'deleted_count' => 1, 'deleted_uuids' => ['a'], 'register_id' => 3, 'hard_delete' => false,
			],
			actual: BulkTableRefusals::registerDeleteResponse(result: $result, hardDelete: false)->getData()
		);
	}//end testRegisterDeleteResponseCountsTheRegister()
}//end class
