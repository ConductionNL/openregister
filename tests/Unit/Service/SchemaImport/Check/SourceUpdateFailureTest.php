<?php

/**
 * Tests for SourceUpdateFailure, the response body of a schema source update that failed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateFailure;
use PHPUnit\Framework\TestCase;

/**
 * A reference the provider no longer has asks for a relink; any other failure passes its message on.
 */
final class SourceUpdateFailureTest extends TestCase {

	/**
	 * A 404 from the provider becomes reference_not_found with a relink action and the original reason.
	 *
	 * @return void
	 */
	public function testMissingReferenceAsksForARelink(): void {
		$body = (new SourceUpdateFailure())->body(exception: new SchemaImportException(message: 'objecttype 12 not found', httpStatus: 404));

		self::assertSame(expected: 'reference_not_found', actual: $body['error']);
		self::assertStringContainsString(needle: 'Relink the schema', haystack: $body['message']);
		self::assertSame(expected: ['action' => 'relink', 'reason' => 'objecttype 12 not found'], actual: $body['detail']);
	}//end testMissingReferenceAsksForARelink()

	/**
	 * Any other status becomes source_update_failed with the exception's own message and no detail.
	 *
	 * @return void
	 */
	public function testOtherFailuresPassTheirMessageOn(): void {
		foreach ([400, 409, 502] as $status) {
			$body = (new SourceUpdateFailure())->body(exception: new SchemaImportException(message: 'provider said no', httpStatus: $status));

			self::assertSame(
				expected: ['error' => 'source_update_failed', 'message' => 'provider said no', 'detail' => []],
				actual: $body
			);
		}
	}//end testOtherFailuresPassTheirMessageOn()
}//end class
