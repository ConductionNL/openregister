<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for CaseNodeBase's shared rules, through CaseOpenNode. A case
 * step is a service task in the objects category, available to admin and
 * user flows only. It acts as the run's runAs identity, else the signed-in
 * user, and refuses to run as nobody. Its targets are the received items'
 * own uuid (else id), or a configured template rendered against the item;
 * one object received twice is one target; the item's register and schema
 * anchor only its own object, read from digit strings or integers; an item
 * that names no object is refused.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CasePlanService;
use OCA\OpenRegister\Service\Case\Nodes\CaseNodeBase;
use OCA\OpenRegister\Service\Case\Nodes\CaseOpenNode;
use OCA\OpenRegister\Service\Case\Nodes\CaseStepRunner;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CaseNodeBaseDirectTest extends TestCase
{
    private function node(?string $signedIn = null): CaseNodeBase
    {
        $session = $this->createStub(IUserSession::class);
        if ($signedIn !== null) {
            $user = $this->createStub(IUser::class);
            $user->method('getUID')->willReturn($signedIn);
            $session->method('getUser')->willReturn($user);
        }

        $l10n = $this->createStub(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);

        return new CaseOpenNode(
            steps: new CaseStepRunner(
                plans: $this->createStub(CasePlanService::class),
                scope: $this->createStub(FlowRunAsScope::class),
                session: $session
            ),
            presentation: new FlowNodePresentation($l10n, $this->createStub(IURLGenerator::class))
        );
    }

    private function call(CaseNodeBase $node, string $method, mixed ...$args): mixed
    {
        return (fn (): mixed => $this->$method(...$args))->call($node);
    }

    private static function item(array $json): array
    {
        return ['json' => $json];
    }

    public function testACaseStepIsAServiceTaskForAdminAndUserFlows(): void
    {
        $node = $this->node();

        $this->assertSame(IFlowNodeTaxonomy::KIND_SERVICE_TASK, $node->getKind());
        $this->assertSame(IFlowNodeTaxonomy::CATEGORY_OBJECTS, $node->getCategory());
        $this->assertTrue($node->isAvailableForScope(IManager::SCOPE_ADMIN));
        $this->assertTrue($node->isAvailableForScope(IManager::SCOPE_USER));
        $this->assertFalse($node->isAvailableForScope(99));
    }

    public function testItActsAsTheRunAsIdentityBeforeTheSignedInUser(): void
    {
        $this->assertSame('robot', $this->call($this->node('anouk'), 'actingUid', ['runAs' => ' robot ']));
        $this->assertSame('anouk', $this->call($this->node('anouk'), 'actingUid', ['runAs' => '  ']));
        $this->assertSame('anouk', $this->call($this->node('anouk'), 'actingUid', []));
    }

    public function testItRefusesToActAsNobody(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A case step must act as someone');
        $this->call($this->node(), 'actingUid', []);
    }

    public function testATargetIsTheItemsOwnObjectAnchoredToItsRegisterAndSchema(): void
    {
        $targets = $this->call(
            $this->node(),
            'targets',
            [
                self::item(['uuid' => 'uuid-1', '@self' => ['register' => '2', 'schema' => 9]]),
                self::item(['id' => 'id-2', '@self' => ['register' => 'zaken', 'schema' => '9a']]),
                self::item(['uuid' => 'uuid-1', '@self' => ['register' => 2, 'schema' => 9]]),
            ],
            []
        );

        $this->assertSame(['uuid-1', 'id-2'], array_keys($targets));
        $this->assertEquals(new CaseAnchor(objectUuid: 'uuid-1', registerId: 2, schemaId: 9), $targets['uuid-1']);
        $this->assertEquals(new CaseAnchor(objectUuid: 'id-2', registerId: null, schemaId: null), $targets['id-2']);
    }

    public function testAConfiguredObjectIsRenderedAndAnchoredToNeither(): void
    {
        $targets = $this->call(
            $this->node(),
            'targets',
            [self::item(['uuid' => 'child', 'parent' => 'parent-1', '@self' => ['register' => 2, 'schema' => 9]])],
            ['uuid' => '{{ parent }}']
        );

        $this->assertEquals(['parent-1' => new CaseAnchor(objectUuid: 'parent-1', registerId: null, schemaId: null)], $targets);
    }

    public function testAConfiguredTemplateNamingTheItemItselfKeepsTheAnchor(): void
    {
        $targets = $this->call(
            $this->node(),
            'targets',
            [self::item(['uuid' => 'own', '@self' => ['register' => 2, 'schema' => 9]])],
            ['uuid' => '{{ uuid }}']
        );

        $this->assertEquals(['own' => new CaseAnchor(objectUuid: 'own', registerId: 2, schemaId: 9)], $targets);
    }

    public function testABlankConfiguredObjectFallsBackToTheItem(): void
    {
        $targets = $this->call($this->node(), 'targets', [self::item(['uuid' => 'own'])], ['uuid' => '   ']);

        $this->assertSame(['own'], array_keys($targets));
    }

    public function testAnItemThatNamesNoObjectIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('could not work out which object');
        $this->call($this->node(), 'targets', [self::item(['title' => 'no id']), 'not-an-item'], []);
    }

    public function testTheObjectFieldIsAnOptionalUuidText(): void
    {
        $field = $this->call($this->node(), 'objectField');

        $this->assertSame('uuid', $field['key']);
        $this->assertSame('text', $field['type']);
        $this->assertSame('Object', $field['label']);
    }
}
