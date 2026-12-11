<?php

/**
 * DoriathRowFields::stringOf(): a row field as text, empty when it is not text or cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DoriathRowFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(DoriathRowFields::class)]
final class DoriathRowFieldsTest extends TestCase {

	public function testAFieldIsReadAsTextOrEmpty(): void {
		$row = new class {
			public function getLabel(): string {
				return 'Production';
			}

			public function getCount(): int {
				return 3;
			}

			public function getBroken(): string {
				throw new RuntimeException('column missing');
			}
		};

		$this->assertSame('Production', DoriathRowFields::stringOf($row, 'getLabel'));
		$this->assertSame('', DoriathRowFields::stringOf($row, 'getCount'), 'a number is not text');
		$this->assertSame('', DoriathRowFields::stringOf($row, 'getBroken'), 'a getter that throws reads as empty');
	}
}
