<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every `lib/Db/<Entity>/<Entity>FieldTypes` table against the entity that
 * registers it: each field it types is a property of that entity, and a new
 * entity carries exactly that type for it. A key the entity does not declare
 * (a typo, a renamed column) would make the mapper skip or mistype the field
 * without any error.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class EntityFieldTypeTablesTest extends TestCase
{
    /**
     * One case per field-type table under lib/Db.
     *
     * @return array<string, array{class-string, class-string<Entity>}>
     */
    public static function tables(): array
    {
        $cases = [];
        foreach (glob(__DIR__.'/../../../lib/Db/*/*FieldTypes.php') as $file) {
            $entity = basename(dirname($file));
            $cases[$entity] = [
                'OCA\\OpenRegister\\Db\\'.$entity.'\\'.basename($file, '.php'),
                'OCA\\OpenRegister\\Db\\'.$entity,
            ];
        }

        return $cases;
    }

    public function testEveryTableIsFound(): void
    {
        self::assertGreaterThanOrEqual(39, count(self::tables()));
    }

    #[DataProvider('tables')]
    public function testEachTypedFieldIsAPropertyOfItsEntity(string $table, string $entity): void
    {
        $types = constant($table.'::TYPES');
        self::assertIsArray($types);
        self::assertNotSame([], $types);

        $reflection = new ReflectionClass($entity);
        $missing    = array_values(array_filter(
            array_keys($types),
            static fn (string $field): bool => $reflection->hasProperty($field) === false
        ));

        self::assertSame([], $missing, $entity.' types fields it does not declare');
    }

    #[DataProvider('tables')]
    public function testANewEntityCarriesEveryTypeOfItsTable(string $table, string $entity): void
    {
        $types = constant($table.'::TYPES');

        $registered = (new $entity())->getFieldTypes();

        foreach ($types as $field => $type) {
            self::assertArrayHasKey($field, $registered, $entity.' does not register '.$field);
            self::assertSame($type, $registered[$field], $entity.'::'.$field);
        }
    }

    #[DataProvider('tables')]
    public function testTheTableUsesOnlyTypesTheMapperKnows(string $table, string $entity): void
    {
        $known = ['string', 'integer', 'int', 'boolean', 'bool', 'float', 'double', 'json', 'datetime', 'blob'];

        $unknown = array_diff(array_unique(array_values(constant($table.'::TYPES'))), $known);

        self::assertSame([], array_values($unknown), $table.' uses a type the mapper does not convert');
    }
}
