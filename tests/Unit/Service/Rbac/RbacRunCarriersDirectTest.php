<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the eleven run and value carriers under lib/Service/Rbac
 * that were only reached through the services building them (the matrix
 * compiler, the written-rule gate, the reveal mask, the app rows, the grant
 * audit, token narrowing, the place report, the holders list and the folder
 * share scan, plus the grant holder a report lists). Each keeps exactly what
 * it is given: the same instances, the same values, a null where one is
 * allowed, and the one mutable carrier takes what a step writes.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AppRowsRun;
use OCA\OpenRegister\Service\Rbac\FolderShareScan;
use OCA\OpenRegister\Service\Rbac\GrantAuditEntry;
use OCA\OpenRegister\Service\Rbac\GrantHolder;
use OCA\OpenRegister\Service\Rbac\HoldersRun;
use OCA\OpenRegister\Service\Rbac\MatrixCaller;
use OCA\OpenRegister\Service\Rbac\MatrixCompileRun;
use OCA\OpenRegister\Service\Rbac\MatrixRowRun;
use OCA\OpenRegister\Service\Rbac\MatrixShape;
use OCA\OpenRegister\Service\Rbac\ReportedPlace;
use OCA\OpenRegister\Service\Rbac\RevealMaskRun;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantTarget;
use OCA\OpenRegister\Service\Rbac\TokenNarrowing;
use OCA\OpenRegister\Service\Rbac\WrittenRuleRun;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;

class RbacRunCarriersDirectTest extends TestCase
{
    private function register(int $id): Register
    {
        $register = new Register();
        $register->setId($id);
        return $register;
    }

    private function schema(int $id): Schema
    {
        $schema = new Schema();
        $schema->setId($id);
        return $schema;
    }

    public function testAMatrixCompileRunKeepsItsCallerAndFieldAndStartsWithNothingGathered(): void
    {
        $now    = new DateTimeImmutable('2026-12-06T12:00:00Z');
        $caller = new MatrixCaller(['afdeling-noord', 'team-vergunningen'], $now);
        $run    = new MatrixCompileRun($caller, 'afdeling');

        self::assertSame($caller, $run->caller);
        self::assertSame(['afdeling-noord', 'team-vergunningen'], $run->caller->ownValues);
        self::assertSame($now, $run->caller->now);
        self::assertSame('afdeling', $run->field);
        self::assertSame([], $run->gathered);

        $run->gathered[] = ['principal' => 'group:noord', 'verbs' => ['read']];

        self::assertSame([['principal' => 'group:noord', 'verbs' => ['read']]], $run->gathered);
    }

    public function testAMatrixRowRunKeepsTheRowNameAndTheShapeItIsReadAgainst(): void
    {
        $shape = new MatrixShape(['afdeling' => ['type' => 'string']], 'afdeling');
        $row   = new MatrixRowRun('noord', $shape);

        self::assertSame('noord', $row->name);
        self::assertSame($shape, $row->shape);
        self::assertSame(['afdeling' => ['type' => 'string']], $row->shape->properties);
        self::assertSame('afdeling', $row->shape->field);
    }

    public function testAWrittenRuleRunKeepsTheHandlerSchemaActionAndObjectOrNoObject(): void
    {
        $handler = $this->createStub(PermissionHandlerInterface::class);
        $schema  = $this->schema(12);
        $object  = new ObjectEntity();

        $withObject = new WrittenRuleRun($handler, $schema, 'update', $object);
        $create     = new WrittenRuleRun($handler, $schema, 'create', null);

        self::assertSame([$handler, $schema, 'update'], [$withObject->handler, $withObject->schema, $withObject->action]);
        self::assertSame($object, $withObject->object);
        self::assertSame([$handler, $schema, 'create'], [$create->handler, $create->schema, $create->action]);
        self::assertNull($create->object);
    }

    public function testARevealMaskRunKeepsItsSchemaOrNoneAndTakesTheMaskedObjectAndIds(): void
    {
        $schema = $this->schema(4);
        $run    = new RevealMaskRun($schema, ['bsn' => '999993653', 'naam' => 'J. Jansen'], ['a1', 'b2']);

        self::assertSame($schema, $run->schema);
        self::assertSame(['bsn' => '999993653', 'naam' => 'J. Jansen'], $run->object);
        self::assertSame(['a1', 'b2'], $run->objectIds);

        $run->object['bsn'] = '*****3653';
        $run->objectIds[]   = 'c3';

        self::assertSame(['bsn' => '*****3653', 'naam' => 'J. Jansen'], $run->object);
        self::assertSame(['a1', 'b2', 'c3'], $run->objectIds);
        self::assertNull((new RevealMaskRun(null, [], []))->schema);
    }

    public function testAnAppRowsRunKeepsTheSchemaTheProviderAndTheField(): void
    {
        $schema = $this->schema(9);
        $run    = new AppRowsRun($schema, 'dossiq', 'behandelaar');

        self::assertSame($schema, $run->schema);
        self::assertSame(['dossiq', 'behandelaar'], [$run->provider, $run->field]);
    }

    public function testAGrantAuditEntryKeepsItsActionAndWhatChanged(): void
    {
        $entry = new GrantAuditEntry('grant.revoked', ['principal' => 'user:anouk', 'verbs' => ['update']]);

        self::assertSame('grant.revoked', $entry->action);
        self::assertSame(['principal' => 'user:anouk', 'verbs' => ['update']], $entry->changed);
    }

    public function testATokenNarrowingKeepsTheGrantTheTargetAndTheMoment(): void
    {
        $grant     = new TokenGrant(['read'], null, null, 'token-7');
        $target    = new TokenGrantTarget('zaak', 'zaken');
        $now       = new DateTimeImmutable('2026-12-06T08:30:00Z');
        $narrowing = new TokenNarrowing($grant, $target, $now);

        self::assertSame([$grant, $target, $now], [$narrowing->grant, $narrowing->target, $narrowing->now]);
        self::assertSame(['zaak', 'zaken'], [$narrowing->target->schemaSlug, $narrowing->target->registerSlug]);
        self::assertSame(['read'], $narrowing->grant->verbs);
        self::assertSame('token-7', $narrowing->grant->tokenId);
    }

    public function testAReportedPlaceKeepsItsRegisterAndSchemaEachOrNeither(): void
    {
        $register = $this->register(3);
        $schema   = $this->schema(8);

        $both    = new ReportedPlace($register, $schema);
        $neither = new ReportedPlace(null, null);
        $only    = new ReportedPlace($register, null);

        self::assertSame([$register, $schema], [$both->register, $both->schema]);
        self::assertSame([null, null], [$neither->register, $neither->schema]);
        self::assertSame($register, $only->register);
        self::assertNull($only->schema);
    }

    public function testAHoldersRunKeepsItsLevelAndTheRoleDefinitionsAsGiven(): void
    {
        $definitions = ['beheerder' => ['verbs' => ['read', 'update']]];

        $run         = new HoldersRun('schema', $definitions);

        self::assertSame(['schema', $definitions], [$run->level, $run->roleDefinitions]);
        self::assertNull((new HoldersRun('register', null))->roleDefinitions);
        self::assertSame('not-a-list', (new HoldersRun('object', 'not-a-list'))->roleDefinitions);
    }

    public function testAFolderShareScanKeepsTheFolderAndWhetherTheScanIsComplete(): void
    {
        $folder = $this->createStub(Folder::class);

        $complete = new FolderShareScan($folder, true);
        $partial  = new FolderShareScan($folder, false);

        self::assertSame($folder, $complete->folder);
        self::assertTrue($complete->complete);
        self::assertSame($folder, $partial->folder);
        self::assertFalse($partial->complete);
    }

    public function testAGrantHolderKeepsItsTypePrincipalAndVerbs(): void
    {
        $holder = new GrantHolder('group', 'vergunningverleners', ['read', 'update']);

        self::assertSame(['group', 'vergunningverleners', ['read', 'update']], [$holder->type, $holder->principalId, $holder->verbs]);
    }
}
