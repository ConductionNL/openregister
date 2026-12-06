<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Controller/Support carriers no test named: each
 * keeps what it is given, the optional parts default as documented (no
 * logger for Deck, no user on a membership change yet), the membership
 * operations are join/leave, and a refused flow lifecycle step answers 409
 * with the refusal's message, reason, state and flow id.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Controller\Support\DeckControllerServices;
use OCA\OpenRegister\Controller\Support\FlowLifecycleRefusalTrait;
use OCA\OpenRegister\Controller\Support\GitHubPublishRun;
use OCA\OpenRegister\Controller\Support\MapLinksControllerServices;
use OCA\OpenRegister\Controller\Support\MembershipChangeRun;
use OCA\OpenRegister\Controller\Support\MigrationStart;
use OCA\OpenRegister\Controller\Support\ObjectCountScope;
use OCA\OpenRegister\Controller\Support\ObjectTask;
use OCA\OpenRegister\Controller\Support\ParentAssignmentRun;
use OCA\OpenRegister\Controller\Support\SchemaRemoval;
use OCA\OpenRegister\Controller\Support\SchemaRule;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Controller\Support\ServedExport;
use OCA\OpenRegister\Controller\Support\TermExplanationRequest;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\DeckCardServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefusedInterface;
use OCA\OpenRegister\Service\MapLinkServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ControllerSupportCarriersTest extends TestCase
{
    public function testRequestAndRunCarriersKeepTheirParts(): void
    {
        $export = new ServedExport('csv', 12);
        self::assertSame(['csv', 12], [$export->format, $export->rowCount]);

        $start = new MigrationStart(4, 2, ['add' => ['title']]);
        self::assertSame([4, 2, ['add' => ['title']]], [$start->schemaId, $start->registerId, $start->plan]);

        $caller = new ScopeCaller(null, false);
        self::assertNull($caller->userId);
        self::assertFalse($caller->isAdmin);
        self::assertTrue((new ScopeCaller('admin', true))->isAdmin);

        $parent = new ParentAssignmentRun('u-1', null);
        self::assertSame('u-1', $parent->uuid);
        self::assertNull($parent->newParent);

        $term = new TermExplanationRequest(['holidays' => []], '2026-12-06', ['days' => 8], [['after' => 4]]);
        self::assertSame(['holidays' => []], $term->calendar);
        self::assertSame('2026-12-06', $term->anchorAt);
        self::assertSame(['days' => 8], $term->sla);
        self::assertSame([['after' => 4]], $term->ladder);
    }

    public function testEntityCarriersKeepTheirEntity(): void
    {
        $object = new ObjectEntity();
        $task   = new ObjectTask($object, 'task-1', 'personal');
        self::assertSame([$object, 'task-1', 'personal'], [$task->object, $task->taskId, $task->calendarId]);

        $schema = new Schema();
        $rule   = new SchemaRule($schema, 'rule-1');
        self::assertSame([$schema, 'rule-1'], [$rule->schema, $rule->ruleId]);

        $removal = new SchemaRemoval($schema, 3, true);
        self::assertSame([$schema, 3, true], [$removal->schema, $removal->objectCount, $removal->force]);

        $configuration = new Configuration();
        $publish       = new GitHubPublishRun($configuration, ['branch' => 'main']);
        self::assertSame($configuration, $publish->configuration);
        self::assertSame(['branch' => 'main'], $publish->params);
    }

    public function testServiceBundlesKeepTheirServicesAndDeckHasNoLoggerByDefault(): void
    {
        $objects = $this->createStub(ObjectOperationsInterface::class);
        $maps    = $this->createStub(MapLinkServiceInterface::class);
        $bundle  = new MapLinksControllerServices($maps, $objects);
        self::assertSame([$maps, $objects], [$bundle->mapLinkService, $bundle->objectService]);

        $deck  = $this->createStub(DeckCardServiceInterface::class);
        $plain = new DeckControllerServices($deck, $objects);
        self::assertSame([$deck, $objects], [$plain->deckCardService, $plain->objectService]);
        self::assertNull($plain->logger);
        $logger = $this->createStub(LoggerInterface::class);
        self::assertSame($logger, (new DeckControllerServices($deck, $objects, $logger))->logger);

        $scope = new ObjectCountScope(true, false, $objects);
        self::assertSame([true, false, $objects], [$scope->rbac, $scope->multi, $scope->objectService]);
    }

    public function testAMembershipChangeIsAJoinOrLeaveWithoutAUserYet(): void
    {
        self::assertSame(['join', 'leave'], [MembershipChangeRun::JOIN, MembershipChangeRun::LEAVE]);
        $run = new MembershipChangeRun(MembershipChangeRun::LEAVE, 'org-1');
        self::assertSame([MembershipChangeRun::LEAVE, 'org-1'], [$run->operation, $run->uuid]);
        self::assertNull($run->userId);
    }

    public function testARefusedLifecycleStepAnswers409WithTheRefusal(): void
    {
        $refusal = new class ('Flow is archived') extends Exception implements FlowLifecycleRefusedInterface {
            public function getReason(): string
            {
                return 'archived';
            }

            public function getFlowId(): string
            {
                return 'flow-7';
            }

            public function getState(): ?string
            {
                return 'archived';
            }
        };
        $host = new class {
            use FlowLifecycleRefusalTrait;

            public function answer(FlowLifecycleRefusedInterface $refusal): JSONResponse
            {
                return $this->lifecycleRefusal($refusal);
            }
        };

        $response = $host->answer($refusal);
        self::assertSame(409, $response->getStatus());
        self::assertSame(
            ['error' => 'Flow is archived', 'reason' => 'archived', 'lifecycleStatus' => 'archived', 'flowId' => 'flow-7'],
            $response->getData()
        );
    }
}
