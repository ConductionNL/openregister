<?php

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ChatProbe;
use Exception;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Notifications\Db\MessageMapper;
use OCA\OpenRegister\Mcp\Service\Chat\ContextRetrievalHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationManagementHandler;
use OCA\OpenRegister\Mcp\Service\Chat\MessageHistoryHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ResponseGenerationHandler;
use OCA\OpenRegister\Mcp\Service\Chat\StreamYieldChannel;
use OCA\OpenRegister\Mcp\Service\Chat\ToolManagementHandler;
use OCA\OpenRegister\Mcp\Service\ChatService;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceStores;
use OCA\OpenRegister\Mcp\Service\Chat\ChatServiceHandlers;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatMessageRequest;
use OCA\OpenRegister\Mcp\Service\Chat\ReplyGrounding;
use OCA\OpenRegister\Kernel\Contracts\Value\TitleClaim;

class ChatServiceTest extends TestCase {

	/**
	 * @var ConversationMapper&MockObject
	 */
	private ConversationMapper $conversationMapper;

	/**
	 * @var MessageMapper&MockObject
	 */
	private MessageMapper $messageMapper;

	/**
	 * @var AgentMapper&MockObject
	 */
	private AgentMapper $agentMapper;

	/**
	 * @var ContextRetrievalHandler&MockObject
	 */
	private ContextRetrievalHandler $contextHandler;

	/**
	 * @var ResponseGenerationHandler&MockObject
	 */
	private ResponseGenerationHandler $responseHandler;

	/**
	 * @var ConversationManagementHandler&MockObject
	 */
	private ConversationManagementHandler $conversationHandler;

	/**
	 * @var MessageHistoryHandler&MockObject
	 */
	private MessageHistoryHandler $historyHandler;

	/**
	 * @var ToolManagementHandler&MockObject
	 */
	private ToolManagementHandler $toolHandler;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	private ChatService $service;

	protected function setUp(): void {
		$this->conversationMapper = $this->createMock(ConversationMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->agentMapper = $this->createMock(AgentMapper::class);
		$this->contextHandler = $this->createMock(ContextRetrievalHandler::class);
		$this->responseHandler = $this->createMock(ResponseGenerationHandler::class);
		$this->conversationHandler = $this->createMock(ConversationManagementHandler::class);
		$this->historyHandler = $this->createMock(MessageHistoryHandler::class);
		$this->toolHandler = $this->createMock(ToolManagementHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ChatService(
			new ChatServiceStores(
				$this->conversationMapper,
				$this->messageMapper,
				$this->agentMapper,
			),
			new ChatServiceHandlers(
				$this->contextHandler,
				$this->responseHandler,
				$this->conversationHandler,
				$this->historyHandler,
			),
			$this->logger,
			$this->allRights(),
		);
	}

	/**
	 * A reader of special rights that lets everybody use everything; ChatSpecialRightsTest covers refusals.
	 *
	 * @return ObjectGrantsInterface
	 */
	private function allRights(): ObjectGrantsInterface {
		$rights = $this->createMock(ObjectGrantsInterface::class);
		$rights->method('mayUse')->willReturn(true);

		return $rights;
	}

	// --- processMessage ---

	public function testProcessMessageSuccess(): void {
		$conversation = new Conversation();
		$reflection = new \ReflectionClass($conversation);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($conversation, 1);
		$conversation->setUserId('user1');
		$conversation->setTitle('Existing Title');

		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->with(1)
			->willReturn($conversation);

		$this->historyHandler
			->expects($this->once())
			->method('storeUserMessage');

		$this->historyHandler
			->expects($this->once())
			->method('storeAssistantMessage');

		$this->conversationHandler
			->expects($this->once())
			->method('checkAndSummarize');

		$this->contextHandler
			->expects($this->once())
			->method('retrieveContext')
			->willReturn(['sources' => [['title' => 'src1']], 'context' => 'some context']);

		$this->historyHandler
			->expects($this->once())
			->method('buildMessageHistory')
			->willReturn([]);

		$this->responseHandler
			->expects($this->once())
			->method('generateResponse')
			->willReturn('AI says hello');

		$this->messageMapper
			->expects($this->once())
			->method('countByConversation')
			->with(1)
			->willReturn(5);

		$result = $this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));

		$this->assertSame('AI says hello', $result['message']);
		$this->assertCount(1, $result['sources']);
		$this->assertArrayHasKey('timings', $result);
		$this->assertArrayHasKey('context', $result['timings']);
		$this->assertArrayHasKey('llm', $result['timings']);
	}

	public function testProcessMessageDeniesAccessToOtherUserConversation(): void {
		$conversation = new Conversation();
		$conversation->setUserId('otheruser');

		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->with(1)
			->willReturn($conversation);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Access denied');

		$this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));
	}

	public function testProcessMessageWithAgentConfigured(): void {
		$conversation = new Conversation();
		$reflection = new \ReflectionClass($conversation);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($conversation, 1);
		$conversation->setUserId('user1');
		$conversation->setAgentId(5);
		$conversation->setTitle('Existing Title');

		$agent = new Agent();

		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->willReturn($conversation);

		$this->agentMapper
			->expects($this->once())
			->method('find')
			->with(5)
			->willReturn($agent);

		$this->contextHandler
			->method('retrieveContext')
			->willReturn(['sources' => [], 'context' => '']);

		$this->historyHandler
			->method('buildMessageHistory')
			->willReturn([]);

		$this->responseHandler
			->method('generateResponse')
			->willReturn('Response');

		$this->messageMapper
			->method('countByConversation')
			->willReturn(5);

		$result = $this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));

		$this->assertSame('Response', $result['message']);
	}

	public function testProcessMessageGeneratesTitleForNewConversation(): void {
		$conversation = new Conversation();
		$reflection = new \ReflectionClass($conversation);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($conversation, 1);
		$conversation->setUserId('user1');
		$conversation->setTitle('New Conversation');

		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->willReturn($conversation);

		$this->contextHandler
			->method('retrieveContext')
			->willReturn(['sources' => [], 'context' => '']);

		$this->historyHandler
			->method('buildMessageHistory')
			->willReturn([]);

		$this->responseHandler
			->method('generateResponse')
			->willReturn('Response');

		// messageCount = 2 and title starts with "New Conversation" -> should generate.
		$this->messageMapper
			->expects($this->once())
			->method('countByConversation')
			->willReturn(2);

		$this->conversationHandler
			->expects($this->once())
			->method('generateConversationTitle')
			->with('Hello')
			->willReturn('Generated Title');

		$this->conversationMapper
			->expects($this->once())
			->method('update');

		$result = $this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));

		$this->assertSame('Response', $result['message']);
	}

	public function testProcessMessageRethrowsExceptions(): void {
		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->willThrowException(new Exception('DB error'));

		$this->logger
			->expects($this->atLeastOnce())
			->method('error');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('DB error');

		$this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));
	}

	// --- generateConversationTitle ---

	public function testGenerateConversationTitleDelegatesToHandler(): void {
		$this->conversationHandler
			->expects($this->once())
			->method('generateConversationTitle')
			->with('My first message')
			->willReturn('Summary Title');

		$result = $this->service->generateConversationTitle('My first message');

		$this->assertSame('Summary Title', $result);
	}

	// --- ensureUniqueTitle ---

	public function testEnsureUniqueTitleDelegatesToHandler(): void {
		$this->conversationHandler
			->expects($this->once())
			->method('ensureUniqueTitle')
			->with(new TitleClaim(baseTitle: 'Title', userId: 'user1', agentId: 5))
			->willReturn('Title (2)');

		$result = $this->service->ensureUniqueTitle(new TitleClaim(baseTitle: 'Title', userId: 'user1', agentId: 5));

		$this->assertSame('Title (2)', $result);
	}

	// --- testChat ---

	public function testTestChatReturnsSuccess(): void {
		$result = $this->service->testChat(new ChatProbe(provider: 'openai', config: ['model' => 'gpt-4']));

		$this->assertTrue($result['success']);
		$this->assertArrayHasKey('message', $result);
	}

	public function testTestChatWithCustomMessage(): void {
		$result = $this->service->testChat(new ChatProbe(provider: 'ollama', config: ['model' => 'llama2'], testMessage: 'Custom test'));

		$this->assertTrue($result['success']);
	}

	public function testTestChatReturnsTheStaticFacadeResult(): void {
		$result = $this->service->testChat(new ChatProbe(provider: 'openai', config: ['model' => 'gpt-4']));

		$this->assertSame(
			[
				'success' => true,
				'message' => 'Chat testing method simplified in facade. Use ResponseGenerationHandler for detailed testing.',
				'note' => 'Full testChat implementation preserved in ChatService_ORIGINAL_2156.php backup.',
			],
			$result
		);
	}

	/**
	 * Characterisation: context, llm and total round to 2 decimals, history to 3, each with an "s".
	 */
	public function testReplyTimingsAreRoundedSeconds(): void {
		$timings = new \ReflectionMethod(ChatService::class, 'timings');

		$this->assertSame(
			['context' => '1.23s', 'history' => '0.457s', 'llm' => '2s', 'total' => '3.69s'],
			$timings->invoke(null, [1.234, 0.4567, 2.0])
		);
	}

	// --- processMessage channel forwarding (regression guard for ai-chat-companion-streaming §3.3) ---

	/**
	 * Regression guard for the streaming follow-up: when processMessage is
	 * called with a StreamYieldChannel, the same channel instance MUST be
	 * forwarded into ResponseGenerationHandler::generateResponse. The default
	 * (no channel) path keeps the legacy non-streaming behaviour.
	 *
	 * @spec openspec/changes/ai-chat-companion-streaming/tasks.md#task-3-3
	 */
	public function testProcessMessageForwardsChannelToResponseHandler(): void {
		$conversation = new Conversation();
		$reflection = new \ReflectionClass($conversation);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($conversation, 1);
		$conversation->setUserId('user1');
		$conversation->setTitle('Existing Title');

		$this->conversationMapper
			->expects($this->once())
			->method('find')
			->with(1)
			->willReturn($conversation);

		$this->contextHandler
			->method('retrieveContext')
			->willReturn(['sources' => [], 'context' => '']);

		$this->historyHandler
			->method('buildMessageHistory')
			->willReturn([]);

		$this->messageMapper
			->method('countByConversation')
			->willReturn(5);

		$channel = new StreamYieldChannel();

		$capturedChannel = null;
		$this->responseHandler
			->expects($this->once())
			->method('generateResponse')
			->willReturnCallback(function (
				ChatMessageRequest $request,
				ReplyGrounding $grounding,
			) use (&$capturedChannel): string {
				$capturedChannel = $request->channel;
				return 'AI says hello';
			});

		$request = new ChatMessageRequest(conversationId: 1, userId: 'user1', userMessage: 'Hello');
		$request->channel = $channel;
		$this->service->processMessage(request: $request);

		$this->assertSame($channel, $capturedChannel, 'ChatService must forward the exact StreamYieldChannel instance to ResponseGenerationHandler::generateResponse.');
	}

	/**
	 * Inverse of the above — calling processMessage without a channel results
	 * in `null` reaching the response handler (the default non-streaming
	 * branch on POST /api/chat/send).
	 *
	 * @spec openspec/changes/ai-chat-companion-streaming/tasks.md#task-3-3
	 */
	public function testProcessMessageDefaultsToNullChannel(): void {
		$conversation = new Conversation();
		$reflection = new \ReflectionClass($conversation);
		$idProp = $reflection->getProperty('id');
		$idProp->setAccessible(true);
		$idProp->setValue($conversation, 1);
		$conversation->setUserId('user1');
		$conversation->setTitle('Existing Title');

		$this->conversationMapper->method('find')->willReturn($conversation);
		$this->contextHandler->method('retrieveContext')->willReturn(['sources' => [], 'context' => '']);
		$this->historyHandler->method('buildMessageHistory')->willReturn([]);
		$this->messageMapper->method('countByConversation')->willReturn(5);

		$capturedChannel = 'unset';
		$this->responseHandler
			->expects($this->once())
			->method('generateResponse')
			->willReturnCallback(function (
				ChatMessageRequest $request,
				ReplyGrounding $grounding,
			) use (&$capturedChannel): string {
				$capturedChannel = $request->channel;
				return 'response';
			});

		$this->service->processMessage(new ChatMessageRequest(1, 'user1', 'Hello'));

		$this->assertNull($capturedChannel, 'Default processMessage call must pass null to generateResponse.');
	}
}
