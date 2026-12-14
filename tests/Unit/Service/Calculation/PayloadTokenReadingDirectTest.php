<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the PayloadTokenReading trait through a host class. A
 * `@self.<field>` token reads the injected system metadata first and the
 * object's own top-level field otherwise; a deeper `@self.` or `@ref.`
 * token walks the payload and answers null on a missing step; any other
 * string or value passes through; a `{year: token}` token answers the year
 * of the date it resolves to, null for an empty, non-string or unreadable
 * date; criteria resolve key by key; only named array declarations are
 * usable.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\PayloadTokenReading;
use PHPUnit\Framework\TestCase;

class PayloadTokenReadingDirectTest extends TestCase
{
    private const PAYLOAD = [
        '@self'       => ['id' => 'uuid-1', 'created' => '2025-03-04T10:00:00+00:00'],
        'journeyDate' => '2026-07-01',
        'id'          => 'data-id',
        'klant'       => ['adres' => ['plaats' => 'Zuiddrecht']],
        '@ref'        => ['zaak' => ['status' => 'open']],
    ];

    private function host(): object
    {
        return new class {
            use PayloadTokenReading;

            public function call(string $method, mixed ...$args): mixed
            {
                return $this->$method(...$args);
            }
        };
    }

    private function token(mixed $token): mixed
    {
        return $this->host()->call('resolveToken', self::PAYLOAD, $token);
    }

    public function testASelfTokenReadsTheSystemMetadataFirst(): void
    {
        $this->assertSame('uuid-1', $this->token('@self.id'));
        $this->assertSame('2025-03-04T10:00:00+00:00', $this->token('@self.created'));

        $nullInSelf = ['@self' => ['id' => null], 'id' => 'data-id'];
        $this->assertNull($this->host()->call('resolveToken', $nullInSelf, '@self.id'));
    }

    public function testASelfTokenFallsBackToTheObjectsOwnField(): void
    {
        $this->assertSame('2026-07-01', $this->token('@self.journeyDate'));
        $this->assertNull($this->token('@self.missing'));
        $payload = ['@self' => 'not-an-array', 'journeyDate' => '2026-07-01'];
        $this->assertSame('2026-07-01', $this->host()->call('resolveToken', $payload, '@self.journeyDate'));
    }

    public function testADeeperTokenWalksThePayloadAndStopsAtAMissingStep(): void
    {
        $this->assertSame('open', $this->token('@ref.zaak.status'));
        $this->assertSame(['status' => 'open'], $this->token('@ref.zaak'));
        $this->assertNull($this->token('@ref.zaak.status.code'));
        $this->assertNull($this->token('@ref.besluit.status'));
        $this->assertNull($this->token('@self.klant.adres'));
    }

    public function testAnyOtherTokenPassesThrough(): void
    {
        $this->assertSame('open', $this->token('open'));
        $this->assertSame('self.id', $this->token('self.id'));
        $this->assertSame(42, $this->token(42));
        $this->assertSame(['year' => 2026, 'month' => 7], $this->token(['year' => 2026, 'month' => 7]));
        $this->assertNull($this->token(null));
    }

    public function testAYearTokenAnswersTheYearOfTheDateItResolvesTo(): void
    {
        $this->assertSame(2026, $this->token(['year' => '@self.journeyDate']));
        $this->assertSame(2025, $this->token(['year' => '@self.created']));
        $this->assertSame(1999, $this->token(['year' => '1999-12-31']));
    }

    public function testAYearTokenWithoutAReadableDateAnswersNull(): void
    {
        $this->assertNull($this->token(['year' => '@self.missing']));
        $this->assertNull($this->token(['year' => '']));
        $this->assertNull($this->token(['year' => 2026]));
        $this->assertNull($this->token(['year' => 'no date at all']));
    }

    public function testCriteriaResolveKeyByKey(): void
    {
        $this->assertSame(
            ['zaak' => 'uuid-1', 'jaar' => 2026, 'status' => 'open', '7' => 'x'],
            $this->host()->call(
                'resolveTokens',
                self::PAYLOAD,
                ['zaak' => '@self.id', 'jaar' => ['year' => '@self.journeyDate'], 'status' => 'open', 7 => 'x']
            )
        );
    }

    public function testOnlyNamedArrayDeclarationsAreUsable(): void
    {
        $this->assertSame(
            ['tarief' => ['schema' => 'tarief']],
            $this->host()->call('usableDeclarations', ['tarief' => ['schema' => 'tarief'], '' => ['schema' => 'x'], 'naam' => 'string'])
        );
    }
}
