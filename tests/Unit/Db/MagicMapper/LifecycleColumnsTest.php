<?php

/**
 * LifecycleColumnsTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\LifecycleColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Lifecycle columns know which of them a table lacks, by exact name.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
class LifecycleColumnsTest extends TestCase {

	public function testAMissingColumnIsLacked(): void {
		$columns = new LifecycleColumns(prefix: '_', missing: ['_deleted', '_expires']);

		$this->assertTrue($columns->lacks('_deleted'));
		$this->assertTrue($columns->lacks('_expires'));
		$this->assertSame('_', $columns->prefix);
	}//end testAMissingColumnIsLacked()

	public function testAPresentColumnIsNotLacked(): void {
		$columns = new LifecycleColumns(prefix: '_', missing: ['_deleted']);

		$this->assertFalse($columns->lacks('_published'));
		$this->assertFalse($columns->lacks('deleted'));
		$this->assertFalse($columns->lacks('_DELETED'));
	}//end testAPresentColumnIsNotLacked()

	public function testNothingIsLackedByDefault(): void {
		$this->assertFalse((new LifecycleColumns(prefix: '_'))->lacks('_deleted'));
	}//end testNothingIsLackedByDefault()
}//end class
