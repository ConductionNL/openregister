<?php

/**
 * Unit tests for MagicMapper's cross-table register and schema cache.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The registers and schemas a cross-table scan loads share one process cache, and clearing the static caches empties both.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class MagicMapperCrossTableCacheTest extends TestCase {

	protected function tearDown(): void {
		MagicMapper::clearAllStaticCaches();
	}//end tearDown()

	public function testClearingTheStaticCachesEmptiesTheRegistersAndTheSchemas(): void {
		$cache = new ReflectionProperty(MagicMapper::class, 'crossTableCache');
		$cache->setValue(null, ['registers' => ['search' => [1 => new Register()]], 'schemas' => ['search' => [2 => new Schema()]]]);

		MagicMapper::clearAllStaticCaches();

		$this->assertSame(['registers' => [], 'schemas' => []], $cache->getValue());
	}//end testClearingTheStaticCachesEmptiesTheRegistersAndTheSchemas()
}//end class
