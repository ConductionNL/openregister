<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Service\Chat\ToolManagementHandler;
use OCA\OpenRegister\Mcp\Service\ToolRegistry;
use OCA\OpenRegister\Mcp\Tool\ToolInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins agent tool loading.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\ToolManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\ToolParameterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Db\Agent::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ChatHistoryAndToolsCharacterisationTest extends TestCase
{

    /** @var array<int, array{0: string, 1: string, 2: array}> */
    private array $logged = [];

    private function logger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        foreach (['debug', 'info', 'warning'] as $level) {
            $logger->method($level)->willReturnCallback(
                function ($message, array $context = []) use ($level): void {
                    $this->logged[] = [$level, (string) $message, $context];
                }
            );
        }
        return $logger;
    }

    private function tool(): ToolInterface
    {
        return $this->createMock(ToolInterface::class);
    }

    private function toolHandler(array $registry): ToolManagementHandler
    {
        $reg = $this->createMock(ToolRegistry::class);
        $reg->method('getTool')->willReturnCallback(fn (string $id) => $registry[$id] ?? null);
        return new ToolManagementHandler($reg, $this->logger());
    }

    public function testNoAgentOrNoToolsGivesNothing(): void
    {
        $handler = $this->toolHandler(['a' => $this->tool()]);
        $this->assertSame([], $handler->getAgentTools(null, ['a']));
        $agent = new Agent();
        $this->assertSame([], $handler->getAgentTools($agent));
        $agent->setTools([]);
        $this->assertSame([], $handler->getAgentTools($agent));
        $this->assertSame([], $this->logged);
    }

    public function testLoadsRawThenPrefixedIdsAndLogsMissing(): void
    {
        $raw      = $this->tool();
        $prefixed = $this->tool();
        $dotted   = $this->tool();
        $agent    = new Agent();
        $agent->setTools(['openbuild', 'objects', 'x.y', 'ghost', 'other.missing']);
        $raw->expects($this->once())->method('setAgent')->with($agent);
        $prefixed->expects($this->once())->method('setAgent')->with($agent);
        $handler = $this->toolHandler(
            [
                'openbuild'            => $raw,
                'openregister.objects' => $prefixed,
                'openregister.x.y'     => $dotted,
            ]
        );

        $this->assertSame([$raw, $prefixed], $handler->getAgentTools($agent));
        $this->assertSame(
            [
                ['debug', '[ToolManagementHandler] Loaded tool', 'openbuild'],
                ['debug', '[ToolManagementHandler] Loaded tool', 'openregister.objects'],
                ['warning', '[ToolManagementHandler] Tool not found', 'x.y'],
                ['warning', '[ToolManagementHandler] Tool not found', 'ghost'],
                ['warning', '[ToolManagementHandler] Tool not found', 'other.missing'],
            ],
            array_map(fn ($l) => [$l[0], $l[1], $l[2]['id']], $this->logged)
        );
    }

    public function testSelectedToolsFilterAndLog(): void
    {
        $a     = $this->tool();
        $b     = $this->tool();
        $agent = new Agent();
        $agent->setTools(['a', 'b', 'c']);
        $handler = $this->toolHandler(['a' => $a, 'b' => $b]);

        $this->assertSame([$b], $handler->getAgentTools($agent, ['b', 'z']));
        $this->assertSame('[ToolManagementHandler] Filtering tools', $this->logged[0][1]);
        $this->assertSame(3, $this->logged[0][2]['agentTools']);
        $this->assertSame(2, $this->logged[0][2]['selectedTools']);
        $this->assertSame(1, $this->logged[0][2]['filteredTools']);
        $this->assertCount(2, $this->logged);
    }
}
