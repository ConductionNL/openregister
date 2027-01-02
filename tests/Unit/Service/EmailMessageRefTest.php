<?php

/**
 * EmailMessageRef: a Mail message as a link request names it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\EmailMessageRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/generic-integrations/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\EmailMessageRef::class)]
class EmailMessageRefTest extends TestCase {

	public function testNoUidMeansNothingToMatchOn(): void {
		$ref = new EmailMessageRef(2, '15');

		$this->assertSame(2, $ref->mailAccountId);
		$this->assertNull($ref->uidForMatch());
	}

	public function testWithUidReturnsACopyAndLeavesTheOriginal(): void {
		$ref  = new EmailMessageRef(2, '15');
		$copy = $ref->withUid('abc');

		$this->assertNotSame($ref, $copy);
		$this->assertSame('abc', $copy->uidForMatch());
		$this->assertNull($ref->uidForMatch());
		$this->assertSame('15', $copy->messageId);
	}

	public function testEmptyUidIsNoUid(): void {
		$this->assertNull((new EmailMessageRef(1, '1'))->withUid('abc')->withUid('')->uidForMatch());
	}

	public static function messageNumbers(): array {
		return [
			'plain number'   => ['15', 15],
			'not a number'   => ['abc', 0],
			'empty'          => ['', 0],
			'negative'       => ['-4', -4],
		];
	}

	#[DataProvider('messageNumbers')]
	public function testMessageNumber(string $messageId, int $expected): void {
		$this->assertSame($expected, (new EmailMessageRef(1, $messageId))->messageNumber());
	}
}
