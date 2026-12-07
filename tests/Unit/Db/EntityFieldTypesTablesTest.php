<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every `lib/Db/<Entity>/<Entity>FieldTypes` table is what its entity
 * registers: a fresh entity reports each column in the table with exactly
 * that type, and each column is a real property of the entity, so a typo
 * in a table key or a type that drifts from the entity fails here instead
 * of as a silent string cast at the database boundary. The tables use only
 * the type names Nextcloud's Entity understands, and a typed property is
 * declared as the PHP type its column is read into.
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
use ReflectionNamedType;
use ReflectionProperty;

class EntityFieldTypesTablesTest extends TestCase
{
    /**
     * The PHP property type each Entity column type is read into.
     */
    private const PHP_TYPE = [
        'string'   => 'string',
        'blob'     => 'string',
        'integer'  => 'int',
        'int'      => 'int',
        'boolean'  => 'bool',
        'bool'     => 'bool',
        'float'    => 'float',
        'double'   => 'float',
        'json'     => 'array',
        'array'    => 'array',
        'datetime' => 'DateTime',
    ];

    /**
     * @return array<string, array{class-string, class-string}>
     */
    public static function tables(): array
    {
        $cases = [];
        foreach (glob(__DIR__ . '/../../../lib/Db/*/*FieldTypes.php') as $file) {
            $entity = basename(dirname($file));
            $cases[$entity] = [
                'OCA\\OpenRegister\\Db\\' . $entity,
                'OCA\\OpenRegister\\Db\\' . $entity . '\\' . basename($file, '.php'),
            ];
        }

        return $cases;
    }

    public function testThereAreTablesToCheck(): void
    {
        $this->assertGreaterThanOrEqual(39, count(self::tables()));
    }

    /**
     * @param class-string $entityClass The entity.
     * @param class-string $tableClass  Its field-types table.
     *
     * @return void
     */
    #[DataProvider('tables')]
    public function testAFreshEntityRegistersEveryColumnOfItsTable(string $entityClass, string $tableClass): void
    {
        $entity = new $entityClass();
        $this->assertInstanceOf(Entity::class, $entity);

        $table = constant($tableClass . '::TYPES');
        $this->assertNotSame([], $table);

        $registered = $entity->getFieldTypes();
        foreach ($table as $column => $type) {
            $this->assertArrayHasKey($column, $registered, $entityClass . ' does not register ' . $column);
            $this->assertSame($type, $registered[$column], $entityClass . '::' . $column);
            $this->assertTrue(property_exists($entity, $column), $entityClass . ' has no property ' . $column);
            $this->assertArrayHasKey($type, self::PHP_TYPE, $tableClass . '::' . $column . ' is no Entity type');

            $declared = (new ReflectionProperty($entity, $column))->getType();
            if ($declared instanceof ReflectionNamedType) {
                $message = $entityClass . '::$' . $column . ' is not read as ' . $type;
                $this->assertSame(self::PHP_TYPE[$type], $declared->getName(), $message);
            }
        }
    }
}
