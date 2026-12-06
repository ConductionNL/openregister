<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ContactLinkJson directly: typed fields in declared order, metadata decoded
 * or null, dates as Y-m-d, primaryParty strictly boolean, and the derived
 * kind/active inserted after linkedAt and note.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ContactLink;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ContactLink\ContactLinkJson;
use PHPUnit\Framework\TestCase;

class ContactLinkJsonTest extends TestCase
{
    /**
     * @param array<string, mixed> $overrides Values replacing the defaults.
     *
     * @return array<string, mixed>
     */
    private function values(array $overrides = []): array
    {
        return array_merge(
            [
                'fieldTypes'   => ['id' => 'integer', 'linkedAt' => 'datetime', 'note' => 'string'],
                'id'           => 3,
                'linkedAt'     => new DateTimeImmutable('2026-12-01T10:00:00+00:00'),
                'note'         => 'eerste contact',
                'metadata'     => '{"source":"mail"}',
                'validFrom'    => new DateTimeImmutable('2026-01-02 13:00'),
                'validUntil'   => null,
                'primaryParty' => true,
            ],
            $overrides
        );
    }

    public function testSerialisesInDeclaredOrderWithDerivedEntriesInserted(): void
    {
        $json = (new ContactLinkJson())->serialise($this->values(), ['kind' => 'person', 'active' => true]);

        $this->assertSame(
            ['id', 'linkedAt', 'kind', 'note', 'active', 'metadata', 'validFrom', 'validUntil', 'primaryParty'],
            array_keys($json)
        );
        $this->assertSame('2026-12-01T10:00:00+00:00', $json['linkedAt']);
        $this->assertSame('person', $json['kind']);
        $this->assertTrue($json['active']);
        $this->assertSame(['source' => 'mail'], $json['metadata']);
        $this->assertSame('2026-01-02', $json['validFrom']);
        $this->assertNull($json['validUntil']);
        $this->assertTrue($json['primaryParty']);
    }

    public function testMetadataNullForEmptyInvalidOrScalarJson(): void
    {
        $json = new ContactLinkJson();
        foreach ([null, '', '{not json', '"just a string"', '42'] as $stored) {
            $out = $json->serialise($this->values(['metadata' => $stored]), ['kind' => 'x', 'active' => false]);
            $this->assertNull($out['metadata'], var_export($stored, true));
        }
    }

    public function testPrimaryPartyIsTrueOnlyForTrue(): void
    {
        $json = new ContactLinkJson();
        foreach ([null, 1, 'true', false] as $flag) {
            $out = $json->serialise($this->values(['primaryParty' => $flag]), ['kind' => 'x', 'active' => false]);
            $this->assertFalse($out['primaryParty'], var_export($flag, true));
        }
    }
}
