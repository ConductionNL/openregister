<?php

/**
 * InstanceFileCollectorUuidOfTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\Import\InstanceFileCollector::uuidOf}:
 * an exported object's uuid is its `@self.id`, else its `@self.uuid`; anything
 * without a non-empty string there has none.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\InstanceFileCollector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InstanceFileCollectorUuidOfTest extends TestCase {

	public static function objects(): array {
		return [
			'id'                     => [['@self' => ['id' => 'a-1', 'uuid' => 'b-2']], 'a-1'],
			'uuid when no id'        => [['@self' => ['uuid' => 'b-2']], 'b-2'],
			'null id falls to uuid'  => [['@self' => ['id' => null, 'uuid' => 'b-2']], 'b-2'],
			'empty id'               => [['@self' => ['id' => '', 'uuid' => 'b-2']], null],
			'integer id'             => [['@self' => ['id' => 7]], null],
			'no @self'               => [['id' => 'a-1'], null],
			'@self not an array'     => [['@self' => 'a-1'], null],
			'empty @self'            => [['@self' => []], null],
			'not an array'           => ['a-1', null],
			'null'                   => [null, null],
		];
	}

	#[DataProvider('objects')]
	public function testUuidOf(mixed $object, ?string $expected): void {
		$this->assertSame($expected, InstanceFileCollector::uuidOf($object));
	}
}
