<?php

/**
 * SchemaNoticeLookup carries the schema and register mappers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Schema\SchemaNoticeLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * SchemaNoticeLookup carries the schema and register mappers.
 */
#[CoversClass(SchemaNoticeLookup::class)]
final class SchemaNoticeLookupTest extends TestCase {
	public function testCarriesBothMappers(): void {
		$schemas   = $this->createMock(SchemaMapperInterface::class);
		$registers = $this->createMock(RegisterMapperInterface::class);

		$lookup = new SchemaNoticeLookup(schemas: $schemas, registers: $registers);

		self::assertSame($schemas, $lookup->schemas);
		self::assertSame($registers, $lookup->registers);
	}
}
