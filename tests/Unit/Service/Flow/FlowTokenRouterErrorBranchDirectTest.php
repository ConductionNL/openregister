<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for FlowTokenRouter methods no test called before: stepFor
 * (the node whose trimmed id is the transition, or nothing) and
 * keepSucceededOffTheErrorBranch (under onError: branch, once a failed item
 * is routed to the error exit, the untagged items are routed to the one
 * normal exit; in every other case the items are left alone).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowNodeExits;
use OCA\OpenRegister\Service\Flow\FlowTokenRouter;
use PHPUnit\Framework\TestCase;

class FlowTokenRouterErrorBranchDirectTest extends TestCase
{
    /**
     * A flow whose step `call` has a normal and an error exit.
     *
     * @param string|null $onError The step's error policy.
     *
     * @return array<string, mixed> The flow.
     */
    private static function flow(?string $onError = 'branch'): array
    {
        $call = ['id' => 'call', 'type' => 'http'];
        if ($onError !== null) {
            $call['onError'] = $onError;
        }

        return [
            'nodes' => ['not a node', ['id' => 'start'], $call],
            'edges' => [
                ['from' => 'call', 'to' => 'ok'],
                ['from' => 'call', 'to' => 'fail', 'fromExit' => 'error'],
            ],
        ];
    }

    public function testTheStepIsTheNodeWhoseIdIsTheTransition(): void
    {
        $router = new FlowTokenRouter();
        $flow   = ['nodes' => ['skip', ['id' => ' call ', 'type' => 'http'], ['id' => 'call', 'type' => 'second']]];

        self::assertSame(['id' => ' call ', 'type' => 'http'], $router->stepFor($flow, 'call'));
        self::assertSame([], $router->stepFor($flow, 'missing'));
        self::assertSame([], $router->stepFor([], 'call'));
    }

    public function testSucceededItemsGoToTheNormalExitOnceOneFailed(): void
    {
        $items = [
            ['json' => ['n' => 1]],
            ['json' => ['n' => 2], 'output' => 'error'],
            ['json' => ['n' => 3], 'output' => 'elsewhere'],
        ];

        self::assertSame(
            [
                ['json' => ['n' => 1], 'output' => 'ok'],
                ['json' => ['n' => 2], 'output' => 'error'],
                ['json' => ['n' => 3], 'output' => 'elsewhere'],
            ],
            (new FlowTokenRouter())->keepSucceededOffTheErrorBranch(new FlowNodeExits(self::flow(), 'call', ['ok', 'fail']), $items)
        );
    }

    public function testItemsAreLeftAloneOutsideThatCase(): void
    {
        $router = new FlowTokenRouter();
        $failed = [['json' => ['n' => 1]], ['json' => ['n' => 2], 'output' => 'error']];
        $clean  = [['json' => ['n' => 1]], ['json' => ['n' => 2]]];

        self::assertSame($failed, $router->keepSucceededOffTheErrorBranch(new FlowNodeExits(self::flow('stop'), 'call', ['ok', 'fail']), $failed));
        self::assertSame($failed, $router->keepSucceededOffTheErrorBranch(new FlowNodeExits(self::flow(null), 'call', ['ok', 'fail']), $failed));
        self::assertSame($clean, $router->keepSucceededOffTheErrorBranch(new FlowNodeExits(self::flow(), 'call', ['ok', 'fail']), $clean));
        self::assertSame(
            $failed,
            $router->keepSucceededOffTheErrorBranch(new FlowNodeExits(self::flow(), 'call', ['ok', 'also', 'fail']), $failed),
            'two normal exits: no single place to send them'
        );
    }
}
