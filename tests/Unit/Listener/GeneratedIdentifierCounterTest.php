<?php

/**
 * Unit tests for GeneratedIdentifierCounter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Listener\GeneratedIdentifierCounter;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclarationInterface;
use PHPUnit\Framework\TestCase;

/**
 * The scope key a named counter draws from, per period and partition.
 */
final class GeneratedIdentifierCounterTest extends TestCase {

	private function counter(string $sequence, string $partition=''): GeneratedIdentifierCounter {
		$declaration = $this->createMock(GeneratedIdentifierDeclarationInterface::class);
		$declaration->method('sequence')->willReturn($sequence);
		return new GeneratedIdentifierCounter(declaration: $declaration, partition: $partition);
	}

	public function testAnUnpartitionedCounterIsKeyedBySequenceAndPeriod(): void {
		self::assertSame('gen:case|2026', $this->counter(sequence: 'case')->scopeKey(period: '2026'));
	}

	public function testAPartitionIsEncodedBetweenSequenceAndPeriod(): void {
		self::assertSame('gen:case@team%7Ca|2026', $this->counter(sequence: 'case', partition: 'team|a')->scopeKey(period: '2026'));
	}

	public function testTwoPartitionsDrawFromTwoCounters(): void {
		$first  = $this->counter(sequence: 'case', partition: 'a')->scopeKey(period: '2026');
		$second = $this->counter(sequence: 'case', partition: 'b')->scopeKey(period: '2026');
		self::assertNotSame($first, $second);
	}

	public function testAKeyTooLongForTheColumnCarriesAHashAndStillEndsInThePeriod(): void {
		$partition = str_repeat('x', 80);
		$key       = $this->counter(sequence: 'case', partition: $partition)->scopeKey(period: '2026');
		self::assertSame('gen:#'.sha1('case@'.$partition).'|2026', $key);
		self::assertLessThanOrEqual(GeneratedIdentifierCounter::SCOPE_KEY_LENGTH, strlen($key));
	}
}//end class
