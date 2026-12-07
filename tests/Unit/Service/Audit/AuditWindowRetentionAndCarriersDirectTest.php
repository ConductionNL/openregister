<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * AuditAggregationService::setWindowSeconds (clamped before it is stored),
 * AdministrativeRetention::apply (expiry from the row's creation, or now,
 * plus the configured period; an invalid stored period falls back to
 * P10Y), PropertyTitles::assert, RelationTables::pair (looked up once per
 * pair, a failed lookup remembered as null), PaginatedResults::envelope,
 * CachedName::envelope and FileMetadataChange::values.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Audit\AdministrativeRetention;
use OCA\OpenRegister\Service\Audit\AuditAggregationService;
use OCA\OpenRegister\Service\File\FileMetadataChange;
use OCA\OpenRegister\Service\Integration\PaginatedResults;
use OCA\OpenRegister\Service\Object\CachedName;
use OCA\OpenRegister\Service\Object\RelationTables;
use OCA\OpenRegister\Service\Schemas\PropertyTitles;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class AuditWindowRetentionAndCarriersDirectTest extends TestCase
{
    public function testSetWindowSecondsStoresTheClampedValue(): void
    {
        $stored = [];
        $config = $this->createMock(IAppConfig::class);
        $config->method('setValueInt')->willReturnCallback(
            static function (string $app, string $key, int $value) use (&$stored): bool {
                $stored[] = [$app, $key, $value];
                return true;
            }
        );
        $service = new AuditAggregationService($config);

        $this->assertSame(0, $service->setWindowSeconds(-5));
        $this->assertSame(60, $service->setWindowSeconds(60));
        $this->assertSame(300, $service->setWindowSeconds(9000));
        $this->assertSame(
            [
                ['openregister', AuditAggregationService::CONFIG_KEY, 0],
                ['openregister', AuditAggregationService::CONFIG_KEY, 60],
                ['openregister', AuditAggregationService::CONFIG_KEY, 300],
            ],
            $stored
        );
    }

    private function retention(string $stored): AdministrativeRetention
    {
        $config = $this->createMock(IAppConfig::class);
        $config->method('getValueString')->willReturn($stored);
        return new AdministrativeRetention($config);
    }

    public function testApplyCountsFromTheRowsCreation(): void
    {
        $row = new AuditTrail();
        $row->setCreated(new DateTime('2026-01-15T10:00:00+00:00'));

        $applied = $this->retention('P2Y')->apply($row);

        $this->assertSame($row, $applied);
        $this->assertSame('P2Y', $row->getRetentionPeriod());
        $this->assertSame('2028-01-15T10:00:00+00:00', $row->getExpires()->format(DATE_ATOM));
        $this->assertSame('2026-01-15T10:00:00+00:00', $row->getCreated()->format(DATE_ATOM), 'creation is not moved');
    }

    public function testApplyWithoutCreationOrValidPeriodUsesNowAndTheDefault(): void
    {
        $row = new AuditTrail();

        $this->retention('tien jaar')->apply($row);

        $this->assertSame(AdministrativeRetention::DEFAULT_PERIOD, $row->getRetentionPeriod());
        $expected = (new DateTime())->add(new \DateInterval('P10Y'))->getTimestamp();
        $this->assertEqualsWithDelta($expected, $row->getExpires()->getTimestamp(), 5);
    }

    public function testPropertyTitlesAssert(): void
    {
        PropertyTitles::assert(['type' => 'string'], 'naam');
        PropertyTitles::assert(['titles' => []], 'naam');
        PropertyTitles::assert(['titles' => ['nl' => 'Naam', 'pt-BR' => 'Nome']], 'naam');

        $refusals = [
            [['titles' => ['Naam']], 'titles'],
            [['titles' => 'Naam'], 'titles'],
            [['titles' => ['Dutch' => 'Naam']], 'Dutch'],
            [['titles' => ['nl' => '  ']], 'nl'],
            [['titles' => ['nl' => 5]], 'nl'],
        ];
        foreach ($refusals as [$property, $key]) {
            try {
                PropertyTitles::assert($property, 'adres.naam');
                $this->fail('accepted '.json_encode($property));
            } catch (PropertyVocabularyException $e) {
                $error = $e->getErrors()[0];
                $this->assertSame(['property-vocabulary-invalid-titles', $key, 'adres.naam'], [$error['code'], $error['key'], $error['path']]);
            }
        }
    }

    public function testRelationTablesPairIsLookedUpOncePerPair(): void
    {
        $register  = new Register();
        $schema    = new Schema();
        $registers = $this->createMock(RegisterMapperInterface::class);
        $registers->expects($this->exactly(2))->method('find')->willReturnCallback(
            static function (int $id) use ($register): Register {
                if ($id === 99) {
                    throw new DoesNotExistException('gone');
                }
                return $register;
            }
        );
        $schemas = $this->createMock(SchemaMapperInterface::class);
        $schemas->method('find')->willReturn($schema);
        $catalog = $this->createMock(SchemaCatalogInterface::class);
        $catalog->method('registers')->willReturn($registers);
        $catalog->method('schemas')->willReturn($schemas);

        $tables = new RelationTables($catalog, new NullLogger());

        $this->assertSame(['register' => $register, 'schema' => $schema], $tables->pair(3, 7));
        $this->assertSame(['register' => $register, 'schema' => $schema], $tables->pair(3, 7));
        $this->assertNull($tables->pair(99, 7));
        $this->assertNull($tables->pair(99, 7));
    }

    public function testSmallEnvelopes(): void
    {
        $this->assertSame(
            ['items' => [['a' => 1]], 'results' => [['a' => 1]], 'total' => 12, 'nextCursor' => 'c2'],
            PaginatedResults::envelope(['results' => ['x' => ['a' => 1]], 'total' => '12', 'nextCursor' => 'c2'])
        );
        $this->assertSame(
            ['items' => [], 'results' => [], 'total' => 0, 'nextCursor' => null],
            PaginatedResults::envelope('niets')
        );

        $this->assertSame(['n' => 'Zaak 1', 'o' => 'org-1', 's' => 'magic'], (new CachedName('Zaak 1', 'org-1', 'magic'))->envelope());
        $this->assertSame(['n' => 'Zaak 1', 'o' => null, 's' => null], (new CachedName('Zaak 1'))->envelope());

        $this->assertSame(
            ['description' => 'Besluit', 'category' => null, 'labels' => ['woo']],
            (new FileMetadataChange(12, 'Besluit', null, ['woo']))->values()
        );
    }
}
