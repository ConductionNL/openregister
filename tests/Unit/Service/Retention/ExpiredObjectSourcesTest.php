<?php

/**
 * ExpiredObjectSources carries the mappers and the connection the sweeper reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Retention
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Retention\ExpiredObjectSources;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * ExpiredObjectSources carries the mappers and the connection the sweeper reads.
 */
#[CoversClass(ExpiredObjectSources::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryRequest::class)]
final class ExpiredObjectSourcesTest extends TestCase {
	public function testCarriesEverySource(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$magic     = $this->createMock(MagicMapperInterface::class);
		$audit     = $this->createMock(AuditTrailMapperInterface::class);
		$db        = $this->createMock(IDBConnection::class);

		$sources = new ExpiredObjectSources(catalog: $this->catalog(registers: $registers, schemas: $schemas, magic: $magic), audit: $audit, db: $db, expiry: new \OCA\OpenRegister\Service\Retention\ExpiryRequest());

		self::assertSame($registers, $sources->registers);
		self::assertSame($schemas, $sources->schemas);
		self::assertSame($magic, $sources->magic);
		self::assertSame($audit, $sources->audit);
		self::assertSame($db, $sources->db);
	}

	/**
	 * A catalog handing out the given register, schema and magic-table mappers.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param SchemaMapperInterface   $schemas   The schema mapper.
	 * @param MagicMapperInterface    $magic     The magic-table mapper.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalog(RegisterMapperInterface $registers, SchemaMapperInterface $schemas, MagicMapperInterface $magic): RegisterSchemaCatalogInterface {
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('tables')->willReturn($magic);
		return $catalog;
	}
}
