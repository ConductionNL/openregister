<?php

/**
 * A result whose data is not an object has no list to download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\GraphQL;

use OCA\OpenRegister\Exception\NoTabularResultException;
use OCA\OpenRegister\Service\GraphQL\AdminQueryExport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The first list of a result whose `data` is a scalar.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */
#[CoversClass(AdminQueryExport::class)]
#[UsesClass(NoTabularResultException::class)]
class AdminQueryExportTailTest extends TestCase {

	public function testScalarDataIsNotTabular(): void {
		$this->expectException(NoTabularResultException::class);
		$this->expectExceptionMessage('The result has no list to download.');

		(new AdminQueryExport())->tableOf(result: ['data' => 'not an object']);
	}//end testScalarDataIsNotTabular()
}//end class
