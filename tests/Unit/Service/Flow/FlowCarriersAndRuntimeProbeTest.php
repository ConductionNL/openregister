<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the Service/Flow carriers no test named, and for the
 * IFlowNodeRuntime probe in the preflight: a node whose runtime check
 * throws is treated as available (the save is not blocked) and the failure
 * is logged once, with one prefix.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCA\OpenRegister\Service\Flow\ConsentWait;
use OCA\OpenRegister\Service\Flow\FlowNodeCallRun;
use OCA\OpenRegister\Service\Flow\FlowNodeCatalogueInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeHop;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowPruningRun;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowTaskRequest;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidationRun;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNode;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

class FlowCarriersAndRuntimeProbeTest extends TestCase
{
    public function testTheRunCarriersKeepWhatTheyAreGiven(): void
    {
        $now  = new DateTime('2026-12-06T10:00:00Z');
        $wait = new ConsentWait($now, 48);
        self::assertSame([$now, 48], [$wait->now, $wait->hours]);

        $task = new FlowTaskRequest(['title' => 'Check'], 'run-1', 'n-2', null);
        self::assertSame(['title' => 'Check'], $task->data);
        self::assertSame(['run-1', 'n-2'], [$task->runUuid, $task->nodeId]);
        self::assertNull($task->actor);
        self::assertSame('alice', (new FlowTaskRequest([], 'run-1', 'n-2', 'alice'))->actor);

        $run  = new FlowRun();
        $hop  = new FlowNodeHop('n-2', 'openregister.code', 1.5);
        $call = new FlowNodeCallRun($run, $hop, ['runAs' => 'alice'], 3);
        self::assertSame([$run, $hop], [$call->run, $call->hop]);
        self::assertSame(['runAs' => 'alice'], $call->context);
        self::assertSame(3, $call->itemsIn);

        $state = new FlowResumeState();
        $prune = new FlowPruningRun($state, 'run-1', 'e-7');
        self::assertSame([$state, 'run-1', 'e-7'], [$prune->state, $prune->runUuid, $prune->byTransition]);

        $registry   = new stdClass();
        $validation = new FlowTriggerValidationRun($registry, 'bob', true);
        self::assertSame([$registry, 'bob', true], [$validation->registry, $validation->savedBy, $validation->enabled]);
        self::assertNull((new FlowTriggerValidationRun($registry, null, false))->savedBy);
    }

    public function testARuntimeCheckThatThrowsDoesNotBlockTheSaveAndIsLoggedOnce(): void
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnArgument(0);
        $config = $this->createMock(IAppConfig::class);
        $config->method('getValueInt')->willReturnCallback(static fn (string $app, string $key, int $default): int => $default);
        $runner = $this->createMock(CodeRunnerClientInterface::class);
        $runner->method('isAvailable')->willThrowException(new RuntimeException('appapi down'));
        $node = new CodeNode($l10n, $this->createMock(IURLGenerator::class), $runner, $config);

        $registry = $this->createMock(FlowNodeCatalogueInterface::class);
        $registry->method('get')->willReturn($node);
        $logger   = $this->createMock(LoggerInterface::class);
        $messages = [];
        $logger->method('warning')->willReturnCallback(
            static function (string $message) use (&$messages): void {
                $messages[] = $message;
            }
        );

        $flow = [
            'name'  => 'hoofdletters',
            'nodes' => [
                [
                    'id'     => 'a',
                    'type'   => 'openregister.code',
                    'config' => ['language' => 'javascript', 'source' => 'return item;', 'mode' => 'perItem'],
                ],
                ['id' => 'b'],
            ],
            'edges' => [['id' => 'e1', 'from' => 'a', 'to' => 'b']],
        ];
        $blocking = (new FlowNodePreflight($registry, $this->createMock(IAppManager::class), $logger))->inspect(flow: $flow)['blocking'];

        self::assertSame([], array_values(array_filter($blocking, static fn (array $f): bool => $f['step'] === 'a')));
        $probe = array_values(array_filter($messages, static fn (string $m): bool => str_contains($m, 'runtime answers')));
        self::assertSame(['[FlowNodePreflight] Could not ask a node whether its runtime answers: appapi down'], $probe);
    }
}
