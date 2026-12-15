<?php

/**
 * DashboardSizesThroughPortsTest: the size recalculation reaches Core only through its Kernel ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditTrailResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\MagicTableResaveInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Search\Service\DashboardSizes;
use OCA\OpenRegister\Search\Service\RegisterSchemaLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins that DashboardSizes is built from the two Core ports alone and re-saves through them.
 */
#[CoversClass(DashboardSizes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\DashboardScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\SizeTally::class)]
final class DashboardSizesThroughPortsTest extends TestCase {

	/**
	 * The log recalculation lists the trail for the scope and re-saves every row through the audit port.
	 *
	 * @return void
	 */
	public function testLogSizesAreResavedThroughTheAuditPort(): void {
		$first  = new AuditTrail();
		$second = new AuditTrail();

		$audit = $this->createMock(AuditTrailResaveInterface::class);
		$audit->expects($this->once())
			->method('findTrail')
			->with($this->callback(static fn (ListQuery $query): bool => $query->filters === ['register' => 3, 'schema' => 7]))
			->willReturn([$first, $second]);
		$audit->expects($this->exactly(2))->method('update')->willReturnArgument(0);

		$sizes = new DashboardSizes(
			objectMapper: $this->createMock(MagicTableResaveInterface::class),
			auditTrailMapper: $audit,
			lookup: $this->createMock(RegisterSchemaLookup::class),
			logger: new NullLogger(),
		);

		$this->assertSame(['processed' => 2, 'failed' => 0], $sizes->recalculateLogSizes(registerId: 3, schemaId: 7));
	}//end testLogSizesAreResavedThroughTheAuditPort()

	/**
	 * The object recalculation walks the pairs the table port lists; no pair means nothing to re-save.
	 *
	 * @return void
	 */
	public function testObjectSizesWalkThePairsOfTheTablePort(): void {
		$tables = $this->createMock(MagicTableResaveInterface::class);
		$tables->expects($this->once())->method('getAllRegisterSchemaPairs')->willReturn([]);
		$tables->expects($this->never())->method('update');

		$sizes = new DashboardSizes(
			objectMapper: $tables,
			auditTrailMapper: $this->createMock(AuditTrailResaveInterface::class),
			lookup: $this->createMock(RegisterSchemaLookup::class),
			logger: new NullLogger(),
		);

		$this->assertSame(['processed' => 0, 'failed' => 0], $sizes->recalculateSizes());
	}//end testObjectSizesWalkThePairsOfTheTablePort()

	/**
	 * Core's broad interfaces extend the ports and Core's map binds them, so the existing services serve them.
	 *
	 * @return void
	 */
	public function testCoreInterfacesExtendAndBindThePorts(): void {
		$this->assertTrue(is_subclass_of(MagicMapperInterface::class, MagicTableResaveInterface::class));
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, AuditTrailResaveInterface::class));
		$this->assertSame(MagicMapper::class, DbRegistrar::BINDINGS[MagicTableResaveInterface::class]);
		$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::BINDINGS[AuditTrailResaveInterface::class]);
	}//end testCoreInterfacesExtendAndBindThePorts()
}//end class
