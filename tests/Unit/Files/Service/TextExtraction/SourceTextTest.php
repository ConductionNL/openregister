<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SourceText, directly: the chunk source it builds from the payload, with the
 * owner and organisation the payload names, and an object uuid only for an
 * object source whose metadata names a non-empty string uuid.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\SourceText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SourceTextTest extends TestCase
{
    public function testConstructorKeepsPayloadAndTimestamp(): void
    {
        $payload = ['source_type' => 'file', 'source_id' => 7, 'text' => 'Hallo'];
        $text    = new SourceText($payload, 1700000000);

        $this->assertSame($payload, $text->payload);
        $this->assertSame(1700000000, $text->sourceTimestamp);
    }

    public function testFileSourceCarriesTypeIdTimestampAndOwnership(): void
    {
        $text = new SourceText(
            [
                'source_type'  => 'file',
                'source_id'    => 42,
                'owner'        => 'jan',
                'organisation' => 'org-1',
                'metadata'     => ['uuid' => 'not-used-for-files'],
            ],
            1234
        );

        $source = $text->chunkSource();

        $this->assertSame('file', $source->sourceType);
        $this->assertSame(42, $source->sourceId);
        $this->assertSame(1234, $source->sourceTimestamp);
        $this->assertSame('jan', $source->owner);
        $this->assertSame('org-1', $source->organisation);
        $this->assertNull($source->objectUuid(), 'Only an object source carries an object uuid.');
    }

    public function testMissingOwnerAndOrganisationAreNull(): void
    {
        $source = (new SourceText(['source_type' => 'file', 'source_id' => 1], 5))->chunkSource();

        $this->assertNull($source->owner);
        $this->assertNull($source->organisation);
    }

    public function testObjectSourceCarriesTheMetadataUuid(): void
    {
        $text = new SourceText(
            [
                'source_type' => 'object',
                'source_id'   => 9,
                'owner'       => 'ines',
                'metadata'    => ['uuid' => 'a1b2c3d4-0000-4000-8000-000000000001'],
            ],
            99
        );

        $source = $text->chunkSource();

        $this->assertSame('object', $source->sourceType);
        $this->assertSame(9, $source->sourceId);
        $this->assertSame(99, $source->sourceTimestamp);
        $this->assertSame('ines', $source->owner);
        $this->assertSame('a1b2c3d4-0000-4000-8000-000000000001', $source->objectUuid());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function objectPayloadsWithoutUsableUuid(): array
    {
        return [
            'no metadata'        => [['source_type' => 'object', 'source_id' => 3]],
            'null metadata'      => [['source_type' => 'object', 'source_id' => 3, 'metadata' => null]],
            'metadata no uuid'   => [['source_type' => 'object', 'source_id' => 3, 'metadata' => ['title' => 'x']]],
            'empty uuid'         => [['source_type' => 'object', 'source_id' => 3, 'metadata' => ['uuid' => '']]],
            'non-string uuid'    => [['source_type' => 'object', 'source_id' => 3, 'metadata' => ['uuid' => 123]]],
        ];
    }

    /**
     * @param array<string, mixed> $payload The payload.
     *
     * @return void
     */
    #[DataProvider('objectPayloadsWithoutUsableUuid')]
    public function testObjectSourceWithoutUsableUuidHasNone(array $payload): void
    {
        $source = (new SourceText($payload, 1))->chunkSource();

        $this->assertSame('object', $source->sourceType);
        $this->assertNull($source->objectUuid());
    }

    public function testMetadataGivenAsAnObjectIsReadAsAnArray(): void
    {
        $payload = ['source_type' => 'object', 'source_id' => 3, 'metadata' => (object) ['uuid' => 'u-1']];

        $this->assertSame('u-1', (new SourceText($payload, 1))->chunkSource()->objectUuid());
    }

    public function testChunkSourceIsBuiltFreshEachCall(): void
    {
        $text = new SourceText(['source_type' => 'object', 'source_id' => 2, 'metadata' => ['uuid' => 'u-2']], 1);

        $first  = $text->chunkSource();
        $second = $text->chunkSource();

        $this->assertNotSame($first, $second);
        $this->assertSame($first->objectUuid(), $second->objectUuid());
    }
}
