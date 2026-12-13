<?php

/**
 * Entity field type catalogue test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Application;
use OCA\OpenRegister\Db\Application\ApplicationFieldTypes;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJob\BulkJobFieldTypes;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItem\CaseItemFieldTypes;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRun\ExportRunFieldTypes;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowFieldTypes;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimer\FlowTimerFieldTypes;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersion\FlowVersionFieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each entity registers exactly the column types its field-type catalogue lists.
 */
#[CoversClass(ApplicationFieldTypes::class)]
#[CoversClass(BulkJobFieldTypes::class)]
#[CoversClass(CaseItemFieldTypes::class)]
#[CoversClass(ExportRunFieldTypes::class)]
#[CoversClass(FlowFieldTypes::class)]
#[CoversClass(FlowTimerFieldTypes::class)]
#[CoversClass(FlowVersionFieldTypes::class)]
class EntityFieldTypesCatalogueTest extends TestCase
{
    /**
     * Entity class to its catalogue.
     *
     * @return array<string, array{0: class-string, 1: array<string, string>}>
     */
    public static function catalogues(): array
    {
        return [
            'application' => [Application::class, ApplicationFieldTypes::TYPES],
            'bulk job' => [BulkJob::class, BulkJobFieldTypes::TYPES],
            'case item' => [CaseItem::class, CaseItemFieldTypes::TYPES],
            'export run' => [ExportRun::class, ExportRunFieldTypes::TYPES],
            'flow' => [Flow::class, FlowFieldTypes::TYPES],
            'flow timer' => [FlowTimer::class, FlowTimerFieldTypes::TYPES],
            'flow version' => [FlowVersion::class, FlowVersionFieldTypes::TYPES],
        ];
    }

    /**
     * Every catalogue entry is a declared property of the entity, with a PHP type matching the column type.
     *
     * @param class-string          $entityClass Entity under test.
     * @param array<string, string> $types       Its catalogue.
     */
    #[DataProvider('catalogues')]
    public function testEveryCatalogueEntryIsADeclaredEntityProperty(string $entityClass, array $types): void
    {
        $reflection = new \ReflectionClass($entityClass);
        $registered = (new $entityClass())->getFieldTypes();
        $phpTypes   = [
            'string' => ['string'],
            'integer' => ['int'],
            'float' => ['float', 'int'],
            'boolean' => ['bool'],
            'datetime' => ['DateTime', 'DateTimeInterface', 'string'],
            'json' => ['array', 'string', 'mixed'],
        ];

        $this->assertNotEmpty($types);
        foreach ($types as $field => $type) {
            $this->assertTrue($reflection->hasProperty($field), "$entityClass declares no property $field");
            $this->assertArrayHasKey($field, $registered, "$entityClass does not register $field");
            $declared = $reflection->getProperty($field)->getType();
            if ($declared instanceof \ReflectionNamedType) {
                $this->assertContains(
                    $declared->getName(),
                    $phpTypes[$type],
                    "$entityClass::$field is {$declared->getName()} but the catalogue says $type"
                );
            }
        }
    }

    /**
     * Catalogue types are ones the Nextcloud entity layer understands, and names are unique and camelCase.
     *
     * @param class-string          $entityClass Entity under test.
     * @param array<string, string> $types       Its catalogue.
     */
    #[DataProvider('catalogues')]
    public function testCatalogueUsesKnownTypesAndCamelCaseNames(string $entityClass, array $types): void
    {
        $known = ['string', 'integer', 'float', 'boolean', 'datetime', 'json'];
        foreach ($types as $field => $type) {
            $this->assertContains($type, $known, "$entityClass: $field has unknown type $type");
            $this->assertMatchesRegularExpression('/^[a-z][A-Za-z0-9]*$/', (string) $field);
        }
    }
}
