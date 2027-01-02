<?php

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ChatProbe;
use OCA\OpenRegister\Mcp\Service\ChatService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The chat service answers only the LLM settings page's chat test now that the chat engine is retired.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Service\ChatService::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ChatProbe::class)]
class ChatServiceTest extends TestCase {

	public function testTestChatReturnsTheStaticFacadeResultAndLogsTheProvider(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->with(
				'[ChatService] Testing chat functionality',
				$this->callback(static fn (array $context): bool => $context['provider'] === 'openai')
			);

		$result = (new ChatService($logger))->testChat(new ChatProbe(provider: 'openai', config: ['model' => 'gpt-4']));

		$this->assertSame(
			[
				'success' => true,
				'message' => 'Chat testing method simplified in facade. Use ResponseGenerationHandler for detailed testing.',
				'note' => 'Full testChat implementation preserved in ChatService_ORIGINAL_2156.php backup.',
			],
			$result
		);
	}

	public function testTestChatIgnoresACustomMessage(): void {
		$logger = $this->createStub(LoggerInterface::class);

		$result = (new ChatService($logger))->testChat(new ChatProbe(provider: 'ollama', config: ['model' => 'llama2'], testMessage: 'Custom test'));

		$this->assertTrue($result['success']);
	}
}
