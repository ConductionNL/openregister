<?php

/**
 * RetentionMagicSources: the schema ids preloaded for a retention walk are the numeric ones, once each.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Archival\RetentionMagicSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Archival\RetentionMagicSources::class)]
final class RetentionMagicSourcesSchemaIdsTest extends TestCase {

	/**
	 * The preloaded schema ids of these registers.
	 *
	 * @param array<int, mixed> $registers The registers.
	 *
	 * @return array<int, int>
	 */
	private static function schemaIdsOf(array $registers): array {
		return (new ReflectionMethod(RetentionMagicSources::class, 'schemaIdsOf'))->invoke(null, $registers);
	}//end schemaIdsOf()

	/**
	 * A register naming these schemas.
	 *
	 * @param array<int, mixed> $schemas The schema ids.
	 *
	 * @return Register
	 */
	private function register(array $schemas): Register {
		$register = $this->createMock(Register::class);
		$register->method('getSchemas')->willReturn($schemas);

		return $register;
	}//end register()

	/**
	 * Numeric ids from every register are kept once, as integers, in first-seen order.
	 *
	 * @return void
	 */
	public function testNumericIdsAreKeptOnce(): void {
		$ids = self::schemaIdsOf([$this->register([3, '7', 'slug']), $this->register(['3', 9])]);

		self::assertSame([3, 7, 9], $ids);
	}//end testNumericIdsAreKeptOnce()

	/**
	 * A register whose schemas cannot be read, and anything that is no register, are skipped.
	 *
	 * @return void
	 */
	public function testUnreadableRegistersAndNonRegistersAreSkipped(): void {
		$broken = $this->createMock(Register::class);
		$broken->method('getSchemas')->willThrowException(new RuntimeException('broken'));

		self::assertSame([5], self::schemaIdsOf([$broken, 'not a register', $this->register([5])]));
	}//end testUnreadableRegistersAndNonRegistersAreSkipped()
}//end class
