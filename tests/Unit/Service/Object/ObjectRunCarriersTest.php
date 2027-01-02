<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Object carriers no test named: the render,
 * delete-caller and write-back settings start from their documented
 * defaults (RBAC and tenancy on, nothing removed from the source); the run
 * carriers keep what they were built with, read-only where declared, and
 * collect into their mutable fields; the collaborator bundles hand back the
 * exact instances they were given.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use ArrayObject;
use Error;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\BatchCascadeRun;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\MoveReporting;
use OCA\OpenRegister\Service\Object\ObjectStateRecording;
use OCA\OpenRegister\Service\Object\PageRender;
use OCA\OpenRegister\Service\Object\SaveObject\WriteBackSettings;
use OCA\OpenRegister\Service\Object\SearchPageRun;
use OCA\OpenRegister\Service\Object\TransitionAuthorizationRun;
use OCA\OpenRegister\Service\Object\ValidationMappers;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ObjectRunCarriersTest extends TestCase
{
    public function testAPageRenderStartsWithNothingNarrowedAndBothGatesOn(): void
    {
        $render = new PageRender();

        $this->assertSame([], $render->extend);
        $this->assertNull($render->filter);
        $this->assertNull($render->fields);
        $this->assertNull($render->unset);
        $this->assertTrue($render->rbac);
        $this->assertTrue($render->multitenancy);

        $render->filter = 'name';
        $render->fields = ['name', 'status'];
        $render->rbac   = false;
        $this->assertSame('name', $render->filter);
        $this->assertSame(['name', 'status'], $render->fields);
        $this->assertFalse($render->rbac);
    }

    public function testADeleteCallerDefaultsToAnAnonymousCallerWithBothGatesOn(): void
    {
        $caller = new DeleteCaller();

        $this->assertNull($caller->userId);
        $this->assertTrue($caller->rbac);
        $this->assertTrue($caller->multitenancy);
        $this->assertNull($caller->reach);
    }

    public function testADeleteCallerKeepsItsCallerAndReachAndCannotBeChanged(): void
    {
        $reach  = static fn (): bool => true;
        $caller = new DeleteCaller(userId: 'anouk', rbac: false, multitenancy: false, reach: $reach);

        $this->assertSame('anouk', $caller->userId);
        $this->assertFalse($caller->rbac);
        $this->assertFalse($caller->multitenancy);
        $this->assertSame($reach, $caller->reach);

        $this->expectException(Error::class);
        $caller->rbac = true;
    }

    public function testWriteBackSettingsStartUnsetAndRemoveNothingFromTheSource(): void
    {
        $settings = new WriteBackSettings();

        $this->assertNull($settings->inverseProperty);
        $this->assertNull($settings->targetSchema);
        $this->assertNull($settings->targetRegister);
        $this->assertFalse($settings->removeFromSource);

        $settings->inverseProperty  = 'members';
        $settings->removeFromSource = true;
        $this->assertSame('members', $settings->inverseProperty);
        $this->assertTrue($settings->removeFromSource);
    }

    public function testASearchPageRunKeepsItsQueryAndSharesItsMetrics(): void
    {
        $metrics = new ArrayObject(['started' => 1]);
        $run     = new SearchPageRun(query: ['_limit' => 20], metrics: $metrics);

        $this->assertSame(['_limit' => 20], $run->query);
        $this->assertSame($metrics, $run->metrics);
        $this->assertSame([], $run->scope);
        $this->assertSame([], $run->countQuery);

        $run->metrics['count'] = 7;
        $this->assertSame(7, $metrics['count']);

        $run->scope      = ['register' => 2];
        $run->countQuery = ['_count' => true];
        $this->assertSame(['register' => 2], $run->scope);
        $this->assertSame(['_count' => true], $run->countQuery);

        $this->expectException(Error::class);
        $run->query = [];
    }

    public function testATransitionAuthorizationRunHasNoRoleMapUntilOneIsResolved(): void
    {
        $schema = new Schema();
        $run    = new TransitionAuthorizationRun(userGroupSet: ['admin' => true], schema: $schema);

        $this->assertSame(['admin' => true], $run->userGroupSet);
        $this->assertSame($schema, $run->schema);
        $this->assertNull($run->roleGroupMap);

        $run->roleGroupMap = ['approver' => ['admin']];
        $this->assertSame(['approver' => ['admin']], $run->roleGroupMap);

        $this->expectException(Error::class);
        $run->userGroupSet = [];
    }

    public function testABatchCascadeRunCollectsHandledAndDeletedUnderItsOrigin(): void
    {
        $origin  = new CascadeDeleteOrigin(userId: 'anouk', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'uuid-1', schemaSlug: 'zaak'));
        $targets = [['property' => 'documents']];
        $run     = new BatchCascadeRun(cascadeTargets: $targets, origin: $origin);

        $this->assertSame($targets, $run->cascadeTargets);
        $this->assertSame($origin, $run->origin);
        $this->assertSame([], $run->handled);
        $this->assertSame([], $run->deleted);

        $run->handled['uuid-2'] = true;
        $run->deleted[]         = 'uuid-2';
        $this->assertSame(['uuid-2' => true], $run->handled);
        $this->assertSame(['uuid-2'], $run->deleted);

        $this->expectException(Error::class);
        $run->cascadeTargets = [];
    }

    public function testTheAuditBundlesHandBackTheirOwnCollaborators(): void
    {
        $audit  = $this->createStub(AuditTrailMapperInterface::class);
        $logger = $this->createStub(LoggerInterface::class);

        $move = new MoveReporting(audit: $audit, logger: $logger);
        $this->assertSame($audit, $move->audit);
        $this->assertSame($logger, $move->logger);

        $state = new ObjectStateRecording(auditTrailMapper: $audit, logger: $logger);
        $this->assertSame($audit, $state->auditTrailMapper);
        $this->assertSame($logger, $state->logger);

        $this->expectException(Error::class);
        $state->logger = $this->createStub(LoggerInterface::class);
    }

    public function testValidationMappersKeepTheObjectAndMagicMapperApart(): void
    {
        $objects   = $this->createStub(MagicMapperInterface::class);
        $magic     = $this->createStub(MagicMapperInterface::class);
        $registers = $this->createStub(RegisterMapperInterface::class);
        $schemas   = $this->createStub(SchemaMapperInterface::class);

        $mappers = new ValidationMappers(
            objectEntityMapper: $objects,
            registerMapper: $registers,
            schemaMapper: $schemas,
            magicMapper: $magic
        );

        $this->assertSame($objects, $mappers->objectEntityMapper);
        $this->assertSame($magic, $mappers->magicMapper);
        $this->assertNotSame($mappers->objectEntityMapper, $mappers->magicMapper);
        $this->assertSame($registers, $mappers->registerMapper);
        $this->assertSame($schemas, $mappers->schemaMapper);
    }
}
