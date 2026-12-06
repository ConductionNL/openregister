<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ToolInvocation;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Mcp\ActingAgentContext;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationAudit;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationRecorder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The acting agent of an MCP call reaches the tool-invocation audit row, and
 * only while the caller's run is in progress.
 *
 * @covers \OCA\OpenRegister\Mcp\ActingAgentContext
 * @covers \OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationAudit
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditedObject
 * @uses \OCA\OpenRegister\Db\AuditTrail\ToolInvocation
 * @uses \OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationDigest
 * @uses \OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationRecorder
 * @uses \OCA\OpenRegister\Mcp\BuiltIn\ToolAuditTarget
 * @uses \OCA\OpenRegister\Mcp\BuiltIn\AuditedInvocation
 * @uses \OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationOutcome
 */
class ActingAgentContextTest extends TestCase
{

    /**
     * A call inside the agent's run names the agent; a call outside names none.
     *
     * @return void
     */
    public function testTheRowNamesTheAgentOnlyInsideItsRun(): void
    {
        $recorded = [];
        $recorder = $this->recorder($recorded);
        $context  = new ActingAgentContext();

        $context->run('agent-7', static function () use ($recorder): void {
            $recorder->record('shillinq.receipt.book', ['amount' => 12], ['id' => 'rcp-1']);
        });
        $recorder->record('shillinq.receipt.book', ['amount' => 12], ['id' => 'rcp-2']);

        $this->assertCount(2, $recorded);
        $this->assertSame('agent-7', $recorded[0]->agentId);
        $this->assertNull($recorded[1]->agentId);
        $this->assertNull($context->current());
    }//end testTheRowNamesTheAgentOnlyInsideItsRun()

    /**
     * Nested runs stack: the inner agent wins and the outer is back afterwards.
     *
     * @return void
     */
    public function testNestedRunsStack(): void
    {
        $context = new ActingAgentContext();
        $seen    = [];

        $answer = $context->run('outer', static function () use ($context, &$seen): string {
            $seen[] = $context->current();
            $context->run('inner', static function () use (&$seen): void {
                $seen[] = ActingAgentContext::active();
            });
            $seen[] = $context->current();
            return 'done';
        });

        $this->assertSame('done', $answer);
        $this->assertSame(['outer', 'inner', 'outer'], $seen);
        $this->assertNull(ActingAgentContext::active());
    }//end testNestedRunsStack()

    /**
     * A throwing operation still ends the run, so the agent never leaks onto later calls.
     *
     * @return void
     */
    public function testAThrowingOperationEndsTheRun(): void
    {
        $context = new ActingAgentContext();

        try {
            $context->run('agent-7', static function (): void {
                throw new RuntimeException('tool failed');
            });
            $this->fail('the operation threw');
        } catch (RuntimeException $e) {
            $this->assertSame('tool failed', $e->getMessage());
        }

        $this->assertNull($context->current());
    }//end testAThrowingOperationEndsTheRun()

    /**
     * An empty agent id is refused before anything runs.
     *
     * @return void
     */
    public function testAnEmptyAgentIdIsRefused(): void
    {
        $ran = false;
        $this->expectException(InvalidArgumentException::class);

        try {
            (new ActingAgentContext())->run('  ', static function () use (&$ran): void {
                $ran = true;
            });
        } finally {
            $this->assertFalse($ran);
        }
    }//end testAnEmptyAgentIdIsRefused()

    /**
     * A recorder whose mapper collects the invocations it is asked to write.
     *
     * @param array<int, ToolInvocation> $recorded Collects the written invocations.
     *
     * @return ToolInvocationRecorder
     */
    private function recorder(array &$recorded): ToolInvocationRecorder
    {
        $mapper = $this->createMock(AuditTrailMapperInterface::class);
        $mapper->method('recordToolInvocation')->willReturnCallback(
            static function (ToolInvocation $invocation) use (&$recorded): AuditTrail {
                $recorded[] = $invocation;
                return new AuditTrail();
            }
        );

        return new ToolInvocationRecorder(new ToolInvocationAudit($mapper, $this->createMock(LoggerInterface::class)));
    }//end recorder()
}//end class
