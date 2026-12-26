<?php

/**
 * Tests for PersonalTokenGrantDescription: how a stored token grant is shown.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\PersonalTokenGrantDescription;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PersonalTokenGrantDescription::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PersonalTokenActor::class)]
final class PersonalTokenGrantDescriptionTest extends TestCase {

	public function testALabelIsTrimmedCappedAndEmptyBecomesNull(): void {
		$description = new PersonalTokenGrantDescription();

		$this->assertSame('ci', $description->labelOf('  ci  '));
		$this->assertSame(200, mb_strlen((string) $description->labelOf(str_repeat('a', 300))));
		$this->assertNull($description->labelOf('   '));
		$this->assertNull($description->labelOf(12));
	}

	public function testARecordWithoutAGrantIsNotReadable(): void {
		$answer = (new PersonalTokenGrantDescription())->describe('7', ['label' => 'x', 'grant' => 'broken']);

		$this->assertSame('7', $answer['tokenId']);
		$this->assertNull($answer['grant']);
		$this->assertFalse($answer['readable']);
		$this->assertSame([], $answer['renewals']);
	}

	public function testARecordWithAGrantIsReadable(): void {
		$answer = (new PersonalTokenGrantDescription())->describe('7', ['grant' => ['verbs' => []], 'issuedBy' => 'ann']);

		$this->assertTrue($answer['readable']);
		$this->assertSame('ann', $answer['issuedBy']);
	}
}
