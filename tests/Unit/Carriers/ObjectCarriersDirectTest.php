<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of the object, object-source, magic-mapper and
 * object-action carriers that tests only reached through their callers
 * (cache/or-indirect-only-remaining-2026-12-06T1040): each hands back exactly
 * what it was given, under the property name its callers read, optional
 * arguments default to nothing, no readonly property accepts a write after
 * construction, and the two mutable run records start empty.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Connection;
use Error;
use OCA\OpenRegister\Db\MagicMapper\FieldComparison;
use OCA\OpenRegister\Db\MagicMapper\MagicNumberWidening;
use OCA\OpenRegister\Db\MagicMapper\QuotedSqlColumn;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\BulkCreateCheck;
use OCA\OpenRegister\Service\Object\DraftExpiryPair;
use OCA\OpenRegister\Service\Object\ExpiredDraftListRun;
use OCA\OpenRegister\Service\Object\FileMove;
use OCA\OpenRegister\Service\Object\InheritFromPublicSetting;
use OCA\OpenRegister\Service\Object\InverseTarget;
use OCA\OpenRegister\Service\Object\LinkedEntityQuery;
use OCA\OpenRegister\Service\Object\NotSuppliedRules;
use OCA\OpenRegister\Service\Object\SafeguardRejection;
use OCA\OpenRegister\Service\Object\SaveObject\FieldValue;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget;
use OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt;
use OCA\OpenRegister\Service\Object\SaveObject\StreamRun;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkInverseEdge;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkObjectDefaults;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkObjectOwnership;
use OCA\OpenRegister\Service\Object\ValidationChunk;
use OCA\OpenRegister\Service\Object\ViewScopeRun;
use OCA\OpenRegister\Service\Object\WithheldProperties;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionBody;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionExecution;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionIdentity;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionOffer;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionPresentation;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionRunPolicy;
use OCA\OpenRegister\Service\ObjectAction\SecretCopies;
use OCA\OpenRegister\Service\ObjectSource\DbalAggregation;
use OCA\OpenRegister\Service\ObjectSource\DbalAggregationQuery;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalTarget;
use OCA\OpenRegister\Service\ObjectSource\FederatedPeer;
use OCA\OpenRegister\Service\ObjectSource\SourcedObjectBinding;
use OCA\OpenRegister\Service\ObjectSource\TablesCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class ObjectCarriersDirectTest extends TestCase
{
    /**
     * A final carrier built without its constructor: the tests below only check it is passed through by identity.
     *
     * @param class-string $class The carrier class to instantiate.
     *
     * @return object The instance, its properties left uninitialised.
     */
    private static function opaque(string $class): object
    {
        return (new ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    /**
     * @return array<string, array{0: class-string, 1: array<string, mixed>}>
     */
    public static function scalarCarriers(): array
    {
        return [
            'QuotedSqlColumn'          => [QuotedSqlColumn::class, ['name' => 'zaaktype', 'connection' => new \stdClass()]],
            'FieldComparison'          => [FieldComparison::class, ['operator' => 'gte', 'operand' => 18]],
            'ValidationChunk'          => [ValidationChunk::class, ['objects' => [['id' => 1], ['id' => 2]], 'offset' => 100]],
            'LinkedEntityQuery'        => [
                LinkedEntityQuery::class,
                ['sql' => 'SELECT 1 WHERE uuid IN (?)', 'params' => [['u-1']], 'failure' => 'no table'],
            ],
            'InheritFromPublicSetting' => [InheritFromPublicSetting::class, ['value' => true, 'level' => 'schema', 'schemaId' => 12]],
            'ObjectWriteTarget'        => [ObjectWriteTarget::class, ['registerId' => 3, 'schemaId' => null, 'uuid' => 'a1b2']],
            'FieldValue'               => [FieldValue::class, ['name' => 'status', 'value' => ['open']]],
            'TablesCell'               => [TablesCell::class, ['value' => 'Kees', 'column' => ['id' => 4, 'type' => 'text']]],
            'NotSuppliedRules'         => [NotSuppliedRules::class, ['properties' => ['bsn'], 'reasons' => ['bsn' => 'withheld']]],
            'MagicNumberWidening'      => [MagicNumberWidening::class, ['column' => 'bedrag', 'type' => 'bigint']],
            'ViewScopeRun'             => [ViewScopeRun::class, ['viewIds' => [7, 8], 'required' => true]],
            'SafeguardRejection'       => [SafeguardRejection::class, ['object' => ['naam' => 'x'], 'reason' => 'too large', 'index' => 4]],
            'SecretCopies'             => [SecretCopies::class, ['secrets' => ['token' => 's'], 'numbers' => ['token' => 1]]],
            'BulkObjectOwnership'      => [BulkObjectOwnership::class, ['owner' => 'admin', 'organisation' => null]],
            'BulkInverseEdge'          => [BulkInverseEdge::class, ['inversedBy' => 'zaak', 'sourceUuid' => 'u-9']],
        ];
    }

    #[DataProvider('scalarCarriers')]
    public function testScalarCarrierHandsBackWhatItWasGivenAndRefusesAWrite(string $class, array $arguments): void
    {
        $this->assertHandsBackAndRefusesAWrite($class, $arguments);
    }

    public function testCarriersOfConnectionsSchemasAndEntities(): void
    {
        $connection = $this->createMock(Connection::class);
        $schema     = new Schema();
        $source     = new ObjectEntity();
        $target     = new ObjectEntity();
        $ownership  = new BulkObjectOwnership('admin', 'org-1');
        $writeTo    = new ObjectWriteTarget(1, 2, 'u-1');

        $this->assertHandsBackAndRefusesAWrite(
            DbalAggregationQuery::class,
            [
                'connection' => $connection,
                'table' => 'zaken',
                'aggExpr' => 'COUNT(*)',
                'aggregation' => self::opaque(DbalAggregation::class),
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            DbalTarget::class,
            [
                'connection' => $connection,
                'ref' => self::opaque(DbalObjectRef::class),
                'columns' => ['id', 'naam'],
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            BulkCreateCheck::class,
            [
                'schema' => $schema,
                'owner' => 'admin',
                'userId' => null,
                'registerId' => '5',
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            FederatedPeer::class,
            [
                'binding' => self::opaque(SourcedObjectBinding::class),
                'baseUrl' => 'https://peer.example',
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(SharedWriteAttempt::class, ['target' => $writeTo, 'sourceOrganisation' => null]);
        $this->assertHandsBackAndRefusesAWrite(
            ExpiredDraftListRun::class,
            [
                'pair' => self::opaque(DraftExpiryPair::class),
                'query' => ['_limit' => 50],
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            ObjectActionPresentation::class,
            [
                'identity' => self::opaque(ObjectActionIdentity::class),
                'offer' => self::opaque(ObjectActionOffer::class),
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            ObjectActionExecution::class,
            [
                'run' => self::opaque(ObjectActionBody::class),
                'policy' => self::opaque(ObjectActionRunPolicy::class),
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(
            BulkObjectDefaults::class,
            [
                'registerId' => 3,
                'schemaId' => 'zaak',
                'schema' => $schema,
                'ownership' => $ownership,
            ]
        );
        $this->assertHandsBackAndRefusesAWrite(FileMove::class, ['source' => $source, 'target' => $target]);
        $this->assertHandsBackAndRefusesAWrite(WithheldProperties::class, ['schema' => $schema, 'removed' => ['bsn']]);
    }

    public function testOptionalArgumentsDefaultToNothing(): void
    {
        $this->assertNull((new LinkedEntityQuery('SELECT 1', []))->failure);
        $this->assertNull((new SafeguardRejection(['id' => 1], 'too deep'))->index);
    }

    public function testStreamRunStartsBeforeTheFirstRowAndIsFilledInAsItGoes(): void
    {
        $run = new StreamRun();

        $this->assertNull($run->register);
        $this->assertNull($run->schema);
        $this->assertNull($run->status);
        $this->assertSame(-1, $run->rowIndex);
        $this->assertNull($run->row);
        $this->assertFalse($run->dryRun);

        $register        = new Register();
        $status          = self::opaque(BatchOperationStatus::class);
        $run->register   = $register;
        $run->schema     = 'zaak';
        $run->status     = $status;
        $run->rowIndex   = 0;
        $run->row        = ['naam' => 'Kees'];
        $run->dryRun     = true;

        $this->assertSame($register, $run->register);
        $this->assertSame('zaak', $run->schema);
        $this->assertSame($status, $run->status);
        $this->assertSame(0, $run->rowIndex);
        $this->assertSame(['naam' => 'Kees'], $run->row);
        $this->assertTrue($run->dryRun);
    }

    public function testInverseTargetStartsEmptyAndIsFilledInAsItGoes(): void
    {
        $target = new InverseTarget();

        $this->assertSame([], $target->fields);
        $this->assertNull($target->schemaId);
        $this->assertFalse($target->isArray);
        $this->assertNull($target->entityUuid);

        $target->fields     = ['zaak'];
        $target->schemaId   = 4;
        $target->isArray    = true;
        $target->entityUuid = 'u-3';

        $this->assertSame(['zaak'], $target->fields);
        $this->assertSame(4, $target->schemaId);
        $this->assertTrue($target->isArray);
        $this->assertSame('u-3', $target->entityUuid);
    }

    /**
     * Construct with named arguments, read every one back by identity, then try one write.
     *
     * @param class-string         $class     The carrier class under test.
     * @param array<string, mixed> $arguments Constructor arguments by parameter name.
     *
     * @return void
     */
    private function assertHandsBackAndRefusesAWrite(string $class, array $arguments): void
    {
        $carrier = new $class(...$arguments);

        foreach ($arguments as $property => $value) {
            $this->assertSame($value, $carrier->$property, $class.'::'.$property);
        }

        $first = array_key_first($arguments);
        try {
            $carrier->$first = $arguments[$first];
            $this->fail($class.'::'.$first.' accepted a write after construction');
        } catch (Error $error) {
            $this->assertStringContainsString('readonly', $error->getMessage());
        }
    }
}
