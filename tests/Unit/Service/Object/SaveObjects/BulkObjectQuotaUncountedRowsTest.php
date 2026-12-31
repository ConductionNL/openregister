<?php

/**
 * Unit tests for BulkObjectQuota over rows it cannot count: a row whose `@self`
 * is no map, and a schema lookup that answers no schema. Both pass unchecked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/tenant-quotas/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObjects;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectQuotaInterface;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkObjectQuota;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(BulkObjectQuota::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObjects\BulkQuotaTallies::class)]
final class BulkObjectQuotaUncountedRowsTest extends TestCase {

	public function testARowWhoseSelfIsNoMapPassesWithoutALookup(): void {
		$quotas = $this->createMock(ObjectQuotaInterface::class);
		$quotas->expects($this->never())->method($this->anything());
		$looked = 0;
		$schemaOf = static function () use (&$looked) {
			$looked++;
			return null;
		};

		$rows = [['naam' => 'a', '@self' => 'broken']];
		[$passed, $refused] = (new BulkObjectQuota($quotas, new NullLogger()))->screen($rows, [], $schemaOf, static fn () => null);

		$this->assertSame($rows, $passed);
		$this->assertSame([], $refused);
		$this->assertSame(0, $looked);
	}//end testARowWhoseSelfIsNoMapPassesWithoutALookup()

	public function testASchemaLookupThatAnswersNoSchemaCountsNothing(): void {
		$quotas = $this->createMock(ObjectQuotaInterface::class);
		$quotas->expects($this->never())->method($this->anything());

		$rows = [
			['@self' => ['register' => 'r', 'schema' => 's', 'organisation' => 'o']],
			['@self' => ['register' => 'r', 'schema' => 's', 'organisation' => 'o']],
		];
		[$passed, $refused] = (new BulkObjectQuota($quotas, new NullLogger()))->screen($rows, [], static fn () => 'not-a-schema', static fn () => null);

		$this->assertSame($rows, $passed);
		$this->assertSame([], $refused);
	}//end testASchemaLookupThatAnswersNoSchemaCountsNothing()
}//end class
