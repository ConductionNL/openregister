<?php

/**
 * A schema without a slug has no shipped baseline, so a reset of one of its
 * parts is refused with that reason before the guard is asked.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineResetService;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShippedBaselineResetService::class)]
#[UsesClass(SchemaUpgradeOptions::class)]
#[UsesClass(Schema::class)]
final class ShippedBaselineResetServiceSluglessTest extends TestCase {

	public function testAResetOnASluglessSchemaIsRefused(): void {
		$schema = new Schema();
		$schema->setId(12);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$guard = $this->createMock(ShippedConfigurationGuard::class);
		$guard->expects($this->never())->method($this->anything());

		$outcome = (new ShippedBaselineResetService(schemas: $schemas, guard: $guard))->reset(schema: 12, path: 'authorization.read');

		$this->assertFalse($outcome['applied']);
		$this->assertSame('the schema has no slug, so no shipped baseline can be recorded for it', $outcome['reason']);
		$this->assertSame(12, $outcome['schemaId']);
	}//end testAResetOnASluglessSchemaIsRefused()
}//end class
