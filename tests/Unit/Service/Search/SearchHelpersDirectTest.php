<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for search methods no test called before:
 * StemmedHeadline::passage (the marked text escaped as <mark>, a long text
 * cut to a window around the first hit with ellipses and balanced marks, no
 * passage without a hit), TextSearchConfiguration::isPostgres, ::validated
 * and ::metadataIndexSql, and the ObjectSearchHit ids.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Search\ObjectSearchHit;
use OCA\OpenRegister\Service\Search\StemmedHeadline;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use OCA\OpenRegister\Service\Search\TextSearchSql;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SearchHelpersDirectTest extends TestCase
{
    private const S = StemmedHeadline::START;
    private const E = StemmedHeadline::STOP;

    /**
     * A headline whose database marks the text as given.
     *
     * @param string|false $marked What ts_headline answers.
     *
     * @return StemmedHeadline The headline.
     */
    private function headline(string|false $marked): StemmedHeadline
    {
        $result = $this->createMock(IResult::class);
        $result->method('fetchOne')->willReturn($marked);
        $db = $this->createMock(IDBConnection::class);
        $db->method('executeQuery')->willReturn($result);
        $config = $this->createMock(TextSearchConfiguration::class);
        $config->method('active')->willReturn('dutch');

        return new StemmedHeadline($db, $config, $this->createMock(LoggerInterface::class));
    }

    public function testAShortMarkedTextIsEscapedWhole(): void
    {
        $marked = 'De <b> '.self::S.'fietsen'.self::E.' & '.self::S.'fiets'.self::E;

        self::assertSame(
            'De &lt;b&gt; <mark>fietsen</mark> &amp; <mark>fiets</mark>',
            $this->headline($marked)->passage('ignored', 'fiets', 200)
        );
    }

    public function testATextOfExactlyTheMaximumLengthIsNotCut(): void
    {
        $marked = str_repeat('a', 10).self::S.'hit'.self::E.str_repeat('b', 7);

        self::assertSame(str_repeat('a', 10).'<mark>hit</mark>'.str_repeat('b', 7), $this->headline($marked)->passage('t', 'hit', 22));
    }

    public function testALongTextIsCutAroundTheFirstHitWithEllipses(): void
    {
        $marked  = str_repeat('a', 50).self::S.'hit'.self::E.str_repeat('b', 50);
        $passage = $this->headline($marked)->passage('t', 'hit', 22);

        self::assertSame('…'.str_repeat('a', 6).'<mark>hit</mark>'.str_repeat('b', 9).'…', $passage);
    }

    public function testAHitAtTheStartHasNoLeadingEllipsis(): void
    {
        $marked = self::S.'hit'.self::E.str_repeat('b', 50);

        self::assertSame('<mark>hit</mark>'.str_repeat('b', 15).'…', $this->headline($marked)->passage('t', 'hit', 22));
    }

    public function testAHitNearTheEndHasNoTrailingEllipsis(): void
    {
        $marked = str_repeat('a', 50).self::S.'hit'.self::E;

        self::assertSame('…'.str_repeat('a', 15).'<mark>hit</mark>', $this->headline($marked)->passage('t', 'hit', 22));
    }

    public function testAWindowCuttingAMarkIsBalanced(): void
    {
        $marked = str_repeat('a', 4).self::S.str_repeat('h', 30).self::E.str_repeat('b', 30);

        self::assertSame('aaaa<mark>'.str_repeat('h', 15).'</mark>…', $this->headline($marked)->passage('t', 'h', 22));
    }

    public function testNoHitIsNoPassage(): void
    {
        self::assertNull($this->headline('plain text')->passage('plain text', 'x', 50));
        self::assertNull($this->headline(false)->passage('plain text', 'x', 50));
        self::assertNull($this->headline('a '.self::S.'b'.self::E)->passage('  ', 'b', 50));
    }

    private function configuration(object $platform, string $available = 'dutch'): TextSearchConfiguration
    {
        $result = $this->createMock(IResult::class);
        $result->method('fetchAll')->willReturn([$available, 'simple']);
        $db = $this->createMock(IDBConnection::class);
        $db->method('getDatabasePlatform')->willReturn($platform);
        $db->method('executeQuery')->willReturn($result);

        return new TextSearchConfiguration($db, $this->createMock(IAppConfig::class));
    }

    public function testOnlyPostgresStems(): void
    {
        self::assertTrue($this->configuration(new PostgreSQLPlatform())->isPostgres());
        self::assertFalse($this->configuration(new SqlitePlatform())->isPostgres());
    }

    public function testAKnownConfigurationIsValidatedTrimmedAndLowerCase(): void
    {
        self::assertSame('dutch', $this->configuration(new PostgreSQLPlatform())->validated(' Dutch '));
    }

    public function testAnUnknownOrMalformedConfigurationIsRefusedNamingTheKnownOnes(): void
    {
        $config = $this->configuration(new PostgreSQLPlatform());
        foreach (['german', 42, 'dutch; drop', ''] as $name) {
            try {
                $config->validated($name);
                self::fail('refused: '.var_export($name, true));
            } catch (InvalidArgumentException $e) {
                self::assertSame('Unknown text search configuration for search.textSearchConfig. Known: dutch, simple.', $e->getMessage());
            }
        }
    }

    public function testAnotherDatabaseRefusesAConfiguration(): void
    {
        $this->expectExceptionMessage('search.textSearchConfig applies to PostgreSQL only; this database does not stem.');
        $this->configuration(new SqlitePlatform())->validated('dutch');
    }

    public function testTheMetadataIndexCoversNameDescriptionAndSummary(): void
    {
        self::assertSame(
            "CREATE INDEX IF NOT EXISTS t1_tsv_idx ON oc_t1 USING GIN (to_tsvector('dutch', "
            ."COALESCE(CAST(_name AS TEXT), '') || ' ' || COALESCE(CAST(_description AS TEXT), '') || ' ' "
            ."|| COALESCE(CAST(_summary AS TEXT), '')))",
            TextSearchSql::metadataIndexSql('dutch', 't1', 'oc_t1')
        );
    }

    public function testAHitReadsItsIdsFromSelfFirst(): void
    {
        $self = new ObjectSearchHit(['@self' => ['register' => '3', 'schema' => 7, 'id' => 'u-1'], 'register' => 9, 'id' => 'other']);
        $flat = new ObjectSearchHit(['register' => 4, 'schema' => '5', 'id' => 'u-2', '@self' => 'not a block']);
        $none = new ObjectSearchHit([]);

        self::assertSame(3, $self->registerId());
        self::assertSame(7, $self->schemaId());
        self::assertSame('u-1', $self->uuid());
        self::assertSame(['uuid' => 'u-2', 'register' => 4, 'schema' => 5], $flat->ids());
        self::assertSame(['uuid' => '', 'register' => 0, 'schema' => 0], $none->ids());
    }
}
