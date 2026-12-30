<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An act of the shipped-configuration guard is recorded under the signed-in
 * user, or under the system when nobody is signed in.
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditRow;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedAuditRow::class)]
class ShippedAuditRowTest extends TestCase
{
    public function testARowBySignedInUserCarriesTheirIdAndName(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('getDisplayName')->willReturn('Alice A.');

        $row = ShippedAuditRow::of(action: 'shipped.decided', changed: ['path' => 'a.b'], user: $user);

        $this->assertSame('shipped.decided', $row->getAction());
        $this->assertSame('alice', $row->getUser());
        $this->assertSame('Alice A.', $row->getUserName());
        $this->assertSame(['path' => 'a.b'], $row->getChanged());
        $this->assertInstanceOf(DateTime::class, $row->getCreated());
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $row->getUuid());
    }

    public function testARowWithoutUserIsTheSystems(): void
    {
        $row = ShippedAuditRow::of(action: 'shipped.recorded', changed: [], user: null);

        $this->assertSame('system', $row->getUser());
        $this->assertSame('System', $row->getUserName());
    }

    public function testEveryRowGetsItsOwnUuid(): void
    {
        $a = ShippedAuditRow::of(action: 'x', changed: [], user: null);
        $b = ShippedAuditRow::of(action: 'x', changed: [], user: null);

        $this->assertNotSame($a->getUuid(), $b->getUuid());
    }
}
