<?php

/**
 * Unit tests for the lastCheck blocks of a source update check run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\LastCheck;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * LastCheck builds each lastCheck block with the run's time, and keeps what an earlier check knew.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
#[CoversClass(LastCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\UpstreamVersion::class)]
final class LastCheckTest extends TestCase
{

    /**
     * The run's time.
     *
     * @var string
     */
    private const AT = '2026-12-30T04:00:00+00:00';

    /**
     * The builder under test.
     *
     * @var LastCheck
     */
    private LastCheck $check;

    /**
     * Build the run's block builder.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->check = new LastCheck(at: self::AT);

    }//end setUp()

    /**
     * An importSource block whose earlier check knew a version and a mark, plus a key that must not travel.
     *
     * @param bool $marked Whether the earlier check marked an update.
     *
     * @return array<string, mixed> The block.
     */
    private function source(bool $marked): array
    {
        return [
            'url'       => 'https://example.org/schema.json',
            'lastCheck' => [
                'at'              => '2026-12-29T04:00:00+00:00',
                'upstreamVersion' => '1.4.0',
                'updateAvailable' => $marked,
                'error'           => 'rate_limited',
            ],
        ];

    }//end source()

    /**
     * The run's time is kept as given.
     *
     * @return void
     */
    public function testKeepsTheRunsTime(): void
    {
        $this->assertSame(expected: self::AT, actual: $this->check->at);

    }//end testKeepsTheRunsTime()

    /**
     * A checked block carries the time, the version and the flag, in that order.
     *
     * @return void
     */
    public function testCheckedCarriesTheVersionAndTheFlag(): void
    {
        $this->assertSame(
            expected: ['at' => self::AT, 'upstreamVersion' => '2.0.0', 'updateAvailable' => true],
            actual: $this->check->checked(version: '2.0.0', updateAvailable: true)
        );

    }//end testCheckedCarriesTheVersionAndTheFlag()

    /**
     * A provider that gave no version leaves the version out.
     *
     * @return void
     */
    public function testCheckedWithoutAVersionLeavesItOut(): void
    {
        $this->assertSame(
            expected: ['at' => self::AT, 'updateAvailable' => false],
            actual: $this->check->checked(version: '', updateAvailable: false)
        );

    }//end testCheckedWithoutAVersionLeavesItOut()

    /**
     * An unchanged upstream keeps an earlier update mark, with the version read now.
     *
     * @return void
     */
    public function testUnchangedKeepsAnEarlierMark(): void
    {
        $upstream = new UpstreamVersion(record: ['version' => '1.5.0']);

        $this->assertSame(
            expected: ['at' => self::AT, 'upstreamVersion' => '1.5.0', 'updateAvailable' => true],
            actual: $this->check->unchanged(importSource: $this->source(marked: true), upstream: $upstream)
        );

    }//end testUnchangedKeepsAnEarlierMark()

    /**
     * Without an earlier mark, or with a mark that is not exactly true, an unchanged upstream is not marked.
     *
     * @return void
     */
    public function testUnchangedWithoutAnEarlierMarkIsNotMarked(): void
    {
        $upstream = new UpstreamVersion(record: ['version' => '']);

        $this->assertSame(
            expected: ['at' => self::AT, 'updateAvailable' => false],
            actual: $this->check->unchanged(importSource: $this->source(marked: false), upstream: $upstream)
        );
        $this->assertFalse(
            condition: $this->check->unchanged(importSource: [], upstream: $upstream)['updateAvailable']
        );
        $this->assertFalse(
            condition: $this->check->unchanged(
                importSource: ['lastCheck' => ['updateAvailable' => 'yes']],
                upstream: $upstream
            )['updateAvailable']
        );

    }//end testUnchangedWithoutAnEarlierMarkIsNotMarked()

    /**
     * A skipped schema says budget and keeps only the earlier version and mark.
     *
     * @return void
     */
    public function testSkippedKeepsTheEarlierVersionAndMarkOnly(): void
    {
        $this->assertSame(
            expected: [
                'at'              => self::AT,
                'skipped'         => 'budget',
                'upstreamVersion' => '1.4.0',
                'updateAvailable' => true,
            ],
            actual: $this->check->skipped(importSource: $this->source(marked: true))
        );
        $this->assertSame(
            expected: ['at' => self::AT, 'skipped' => 'budget'],
            actual: $this->check->skipped(importSource: [])
        );

    }//end testSkippedKeepsTheEarlierVersionAndMarkOnly()

    /**
     * A failed check names the error and keeps only the earlier version and mark, not an earlier error.
     *
     * @return void
     */
    public function testFailedNamesTheErrorAndKeepsTheEarlierVersionAndMark(): void
    {
        $this->assertSame(
            expected: [
                'at'              => self::AT,
                'error'           => 'provider_unreachable',
                'upstreamVersion' => '1.4.0',
                'updateAvailable' => false,
            ],
            actual: $this->check->failed(importSource: $this->source(marked: false), error: 'provider_unreachable')
        );
        $this->assertSame(
            expected: ['at' => self::AT, 'error' => 'reference_not_found'],
            actual: $this->check->failed(importSource: ['lastCheck' => null], error: 'reference_not_found')
        );

    }//end testFailedNamesTheErrorAndKeepsTheEarlierVersionAndMark()
}//end class
