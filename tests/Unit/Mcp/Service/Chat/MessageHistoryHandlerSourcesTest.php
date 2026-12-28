<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use OCA\OpenRegister\Mcp\Service\Chat\MessageHistoryHandler;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Mcp\Service\Chat\ChatReply;

/**
 * An assistant message with RAG sources is stored, with the sources on the
 * entity's `sources` column.
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\MessageHistoryHandler::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\ChatReply::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\Message::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class MessageHistoryHandlerSourcesTest extends TestCase
{

    public function testMessageWithSourcesIsStoredWithItsSources(): void
    {
        $sources = [['type' => 'object', 'uuid' => 'u-1', 'name' => 'Doc']];
        $mapper  = $this->createMock(MessageMapperInterface::class);
        $mapper->expects($this->once())->method('insert')->willReturnArgument(0);
        $handler = new MessageHistoryHandler($mapper, $this->createMock(LoggerInterface::class));

        $message = $handler->storeAssistantMessage(5, new ChatReply('answer', $sources));

        $this->assertSame($sources, $message->getSources());
        $this->assertSame($sources, $message->jsonSerialize()['sources']);
    }

    public function testMessageWithoutSourcesLeavesTheColumnUntouched(): void
    {
        $mapper = $this->createMock(MessageMapperInterface::class);
        $mapper->method('insert')->willReturnArgument(0);
        $handler = new MessageHistoryHandler($mapper, $this->createMock(LoggerInterface::class));

        $message = $handler->storeAssistantMessage(5, new ChatReply('answer', []));

        $this->assertNull($message->getSources());
        $this->assertArrayNotHasKey('sources', $message->getUpdatedFields());
    }
}
