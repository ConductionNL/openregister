<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The six *FieldTypes::types() maps (Schema, ObjectEntity, EntityRelation,
 * Register, EmailLink, AccessLink), which tests only reached through their
 * entity's constructor (cache/or-indirect-only-remaining-2026-12-06T1040):
 * every mapped field is a property the entity declares, its type is one the
 * entity layer knows, and a new entity registers exactly that type for it.
 * A map key without a property would be a column nobody can read or write.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FieldTypes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AccessLink;
use OCA\OpenRegister\Db\AccessLink\AccessLinkFieldTypes;
use OCA\OpenRegister\Db\EmailLink;
use OCA\OpenRegister\Db\EmailLink\EmailLinkFieldTypes;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelation\EntityRelationFieldTypes;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity\ObjectEntityFieldTypes;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Register\RegisterFieldTypes;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\SchemaFieldTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FieldTypesMatchTheEntityTest extends TestCase
{
    private const KNOWN_TYPES = ['string', 'json', 'datetime', 'boolean', 'integer', 'float', 'blob', 'bigint', 'smallint', 'text'];

    /**
     * @return array<string, array{0: class-string, 1: array<string, string>}>
     */
    public static function maps(): array
    {
        return [
            'Schema'         => [Schema::class, SchemaFieldTypes::types()],
            'ObjectEntity'   => [ObjectEntity::class, ObjectEntityFieldTypes::types()],
            'EntityRelation' => [EntityRelation::class, EntityRelationFieldTypes::types()],
            'Register'       => [Register::class, RegisterFieldTypes::types()],
            'EmailLink'      => [EmailLink::class, EmailLinkFieldTypes::types()],
            'AccessLink'     => [AccessLink::class, AccessLinkFieldTypes::types()],
        ];
    }

    #[DataProvider('maps')]
    public function testEveryMappedFieldIsADeclaredPropertyOfAKnownType(string $entityClass, array $types): void
    {
        $this->assertNotSame([], $types);

        $undeclared = [];
        $unknown    = [];
        foreach ($types as $field => $type) {
            if (property_exists($entityClass, $field) === false) {
                $undeclared[] = $field;
            }

            if (in_array($type, self::KNOWN_TYPES, true) === false) {
                $unknown[] = $field.':'.$type;
            }
        }

        $this->assertSame([], $undeclared, 'mapped fields without a property on '.$entityClass);
        $this->assertSame([], $unknown, 'mapped fields with a type the entity layer does not know');
    }

    #[DataProvider('maps')]
    public function testANewEntityRegistersExactlyTheMappedTypes(string $entityClass, array $types): void
    {
        $registered = (new $entityClass())->getFieldTypes();

        foreach ($types as $field => $type) {
            $this->assertArrayHasKey($field, $registered);
            $this->assertSame($type, $registered[$field], $entityClass.'::'.$field);
        }
    }
}
