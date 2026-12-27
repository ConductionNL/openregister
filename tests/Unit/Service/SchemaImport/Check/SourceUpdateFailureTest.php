<?php

/**
 * SourceUpdateFailure unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateFailure;
use PHPUnit\Framework\TestCase;

/**
 * A failed source update answers a relink hint for a reference the provider no longer has, and the failure itself otherwise.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class SourceUpdateFailureTest extends TestCase {

	/**
	 * A 404 from the provider asks for a relink and keeps the provider's reason.
	 *
	 * @return void
	 */
	public function testAMissingReferenceAsksForARelink(): void {
		$body = (new SourceUpdateFailure())->body(new SchemaImportException('Reference 42 is gone', 404));

		$this->assertSame('reference_not_found', $body['error']);
		$this->assertStringStartsWith('The provider no longer has this reference.', $body['message']);
		$this->assertSame(['action' => 'relink', 'reason' => 'Reference 42 is gone'], $body['detail']);
	}//end testAMissingReferenceAsksForARelink()

	/**
	 * Any other status is a plain update failure carrying the exception's message.
	 *
	 * @return void
	 */
	public function testAnyOtherStatusIsAnUpdateFailure(): void {
		foreach ([400, 403, 500, 502] as $status) {
			$this->assertSame(
				['error' => 'source_update_failed', 'message' => 'Provider down', 'detail' => []],
				(new SourceUpdateFailure())->body(new SchemaImportException('Provider down', $status))
			);
		}
	}//end testAnyOtherStatusIsAnUpdateFailure()
}//end class
