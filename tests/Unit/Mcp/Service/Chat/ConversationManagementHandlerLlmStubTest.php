<?php

/**
 * ConversationManagementHandler against a local LLM stub.
 *
 * Titles and summaries that a provider actually answers: one call per title,
 * Fireworks through its own OpenAI-compatible URL, a long title cut to 60
 * characters, and a summary stored in the conversation's metadata. The chat
 * API is the same local `php -S` stub ResponseGenerationGoldenTest uses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use DateTime;
use OCA\OpenRegister\Mcp\Db\Conversation;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationManagementHandler;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationStores;
use OCA\OpenRegister\Notifications\Db\Message;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Mcp\Service\Chat\ConversationManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\ChatProviderConfigs::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Db\Conversation::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\ConversationStores::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\FireworksBaseUrl::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Service\Chat\PromptTarget::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Db\Message::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ConversationManagementHandlerLlmStubTest extends TestCase {

	/** @var resource|null The `php -S` stub process. */
	private static $server = null;

	/** @var string The stub's base URL. */
	private static string $base = '';

	/** @var string The file the stub appends each request to. */
	private static string $requestLog = '';

	/** @var ConversationMapper&MockObject */
	private ConversationMapper&MockObject $conversationMapper;

	/** @var MessageMapperInterface&MockObject */
	private MessageMapperInterface&MockObject $messageMapper;

	/** @var list<array{0: string, 1: string, 2: array}> */
	private array $logged = [];

	/**
	 * Start the stub on a free local port.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		$port = (int)substr((string)strrchr((string)stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);

		self::$requestLog = (string)tempnam(sys_get_temp_dir(), 'llm-stub');
		self::$base = 'http://127.0.0.1:' . $port;
		$env = array_merge(getenv(), ['LLM_STUB_LOG' => self::$requestLog]);
		self::$server = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../../../Service/Chat/fixtures/llm-stub-router.php'],
			[['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
			$pipes,
			null,
			$env
		);
		for ($i = 0; $i < 100; $i++) {
			$socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
			if ($socket !== false) {
				fclose($socket);
				break;
			}

			usleep(50000);
		}

		putenv('OPENAI_BASE_URL=' . self::$base . '/v1');
	}//end setUpBeforeClass()

	/**
	 * Stop the stub.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void {
		if (is_resource(self::$server) === true) {
			proc_terminate(self::$server);
			proc_close(self::$server);
		}

		putenv('OPENAI_BASE_URL');
		@unlink(self::$requestLog);
	}//end tearDownAfterClass()

	/**
	 * Empty the request log and fresh mappers per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		file_put_contents(self::$requestLog, '');
		$this->conversationMapper = $this->createMock(ConversationMapper::class);
		$this->messageMapper = $this->createMock(MessageMapperInterface::class);
		$this->logged = [];
	}//end setUp()

	/**
	 * The handler over the given LLM settings, logging into $this->logged.
	 *
	 * @param array<string, mixed> $llm LLM settings.
	 *
	 * @return ConversationManagementHandler
	 */
	private function handler(array $llm): ConversationManagementHandler {
		$settings = $this->createMock(AppSettingsInterface::class);
		$settings->method('getLLMSettingsOnly')->willReturn($llm);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function ($message, array $context = []) use ($level): void {
					$this->logged[] = [$level, (string)$message, $context];
				}
			);
		}

		return new ConversationManagementHandler(
			new ConversationStores($this->conversationMapper, $this->messageMapper),
			$settings,
			$logger,
		);
	}//end handler()

	/**
	 * The requests the stub received, in order.
	 *
	 * @return list<array{method: string, path: string, auth: ?string, body: array}>
	 */
	private function requests(): array {
		$lines = array_filter(explode("\n", (string)file_get_contents(self::$requestLog)));
		return array_values(array_map(static fn (string $line): array => json_decode($line, true), $lines));
	}//end requests()

	/**
	 * Fireworks settings pointing at the stub under the given path.
	 *
	 * @param string $path Path under the stub.
	 *
	 * @return array<string, mixed>
	 */
	private function fireworks(string $path): array {
		return ['chatProvider' => 'fireworks', 'fireworksConfig' => ['apiKey' => 'fw-key', 'baseUrl' => self::$base . $path]];
	}//end fireworks()

	/**
	 * A Fireworks title is one call to the Fireworks URL with the Fireworks key and model.
	 *
	 * @return void
	 */
	public function testFireworksTitleIsOneCallToTheFireworksUrl(): void {
		$title = $this->handler($this->fireworks('/fw'))->generateConversationTitle('How do I renew a permit?');

		$this->assertSame('Answer from /fw/v1/chat/completions', $title);
		$requests = $this->requests();
		$this->assertCount(1, $requests);
		$this->assertSame('/fw/v1/chat/completions', $requests[0]['path']);
		$this->assertSame('Bearer fw-key', $requests[0]['auth']);
		$this->assertSame('accounts/fireworks/models/llama-v3p1-8b-instruct', $requests[0]['body']['model']);
		$this->assertSame(0.7, $requests[0]['body']['temperature']);
		$this->assertStringContainsString('"How do I renew a permit?"', $requests[0]['body']['messages'][0]['content']);
		$this->assertSame([], array_filter($this->logged, static fn (array $l): bool => $l[0] === 'warning'));
	}//end testFireworksTitleIsOneCallToTheFireworksUrl()

	/**
	 * A title longer than 60 characters is cut to 57 and an ellipsis.
	 *
	 * @return void
	 */
	public function testLongTitleIsCutToSixtyCharacters(): void {
		$path = '/' . str_repeat('d', 50);
		$title = $this->handler($this->fireworks($path))->generateConversationTitle('Hello');

		$this->assertSame(60, strlen($title));
		$this->assertSame(substr('Answer from ' . $path . '/v1/chat/completions', 0, 57) . '...', $title);
	}//end testLongTitleIsCutToSixtyCharacters()

	/**
	 * A title of exactly 60 characters is kept whole.
	 *
	 * @return void
	 */
	public function testSixtyCharacterTitleIsKept(): void {
		// "Answer from " (12) + path + "/v1/chat/completions" (20) = 60.
		$path = '/' . str_repeat('e', 27);
		$title = $this->handler($this->fireworks($path))->generateConversationTitle('Hello');

		$this->assertSame('Answer from ' . $path . '/v1/chat/completions', $title);
		$this->assertSame(60, strlen($title));

		$longer = '/' . str_repeat('e', 28);
		$cut = $this->handler($this->fireworks($longer))->generateConversationTitle('Hello');
		$this->assertSame(substr('Answer from ' . $longer . '/v1/chat/completions', 0, 57) . '...', $cut);
	}//end testSixtyCharacterTitleIsKept()

	/**
	 * An OpenAI title uses the OpenAI key and the small model.
	 *
	 * @return void
	 */
	public function testOpenAiTitleUsesKeyAndMiniModel(): void {
		$title = $this->handler(['chatProvider' => 'openai', 'openaiConfig' => ['apiKey' => 'sk-test']])
			->generateConversationTitle('Hello');

		$this->assertSame('Answer from /v1/chat/completions', $title);
		$requests = $this->requests();
		$this->assertCount(1, $requests);
		$this->assertSame('Bearer sk-test', $requests[0]['auth']);
		$this->assertSame('gpt-4o-mini', $requests[0]['body']['model']);
	}//end testOpenAiTitleUsesKeyAndMiniModel()

	/**
	 * A summary of all but the ten most recent messages is stored in the metadata.
	 *
	 * @return void
	 */
	public function testSummaryIsStoredInTheConversationMetadata(): void {
		$messages = [];
		for ($i = 0; $i < 13; $i++) {
			$message = new Message();
			$role = 'assistant';
			if ($i % 2 === 0) {
				$role = Message::ROLE_USER;
			}

			$message->setRole($role);
			$message->setContent('m' . $i);
			$messages[] = $message;
		}

		$this->messageMapper->expects($this->once())->method('findByConversation')->with(42)->willReturn($messages);
		$stored = null;
		$this->conversationMapper->expects($this->once())->method('update')->willReturnCallback(
			static function (Conversation $conversation) use (&$stored): Conversation {
				$stored = $conversation;
				return $conversation;
			}
		);
		$conversation = new Conversation();
		$conversation->setId(42);
		$conversation->setMetadata(['token_count' => 9000, 'other' => 'kept']);

		$before = time();
		$this->handler($this->fireworks('/fw'))->checkAndSummarize($conversation);

		$this->assertSame($conversation, $stored);
		$metadata = $stored->getMetadata();
		$this->assertSame('Answer from /fw/v1/chat/completions', $metadata['summary']);
		$this->assertSame(3, $metadata['summarized_messages']);
		$this->assertSame('kept', $metadata['other']);
		$this->assertSame(9000, $metadata['token_count']);
		$this->assertGreaterThanOrEqual($before, (new DateTime($metadata['last_summary_at']))->getTimestamp());
		$this->assertInstanceOf(DateTime::class, $stored->getUpdated());

		$requests = $this->requests();
		$this->assertCount(1, $requests);
		$prompt = $requests[0]['body']['messages'][0]['content'];
		$this->assertStringContainsString('User: m0', $prompt);
		$this->assertStringContainsString('Assistant: m1', $prompt);
		$this->assertStringContainsString('User: m2', $prompt);
		$this->assertStringNotContainsString('m3', $prompt);

		$info = array_values(array_filter($this->logged, static fn (array $l): bool => $l[0] === 'info'));
		$this->assertSame('[ConversationManagementHandler] Conversation summarized', end($info)[1]);
		$this->assertSame(42, end($info)[2]['conversationId']);
		$this->assertSame(strlen('Answer from /fw/v1/chat/completions'), end($info)[2]['summaryLength']);
		$this->assertSame([], array_filter($this->logged, static fn (array $l): bool => $l[0] === 'error'));
	}//end testSummaryIsStoredInTheConversationMetadata()

	/**
	 * A chat provider the handler does not know summarises through LLPhant's
	 * default OpenAI configuration, so the OPENAI_* environment decides the
	 * key and the URL; the summary lands in the metadata like any other.
	 *
	 * @return void
	 */
	public function testAnUnknownProviderSummarisesThroughTheEnvironmentOpenAiDefaults(): void {
		$messages = [];
		for ($i = 0; $i < 11; $i++) {
			$message = new Message();
			$message->setRole(Message::ROLE_USER);
			$message->setContent('m' . $i);
			$messages[] = $message;
		}

		$this->messageMapper->method('findByConversation')->willReturn($messages);
		$stored = null;
		$this->conversationMapper->expects($this->once())->method('update')->willReturnCallback(
			static function (Conversation $conversation) use (&$stored): Conversation {
				$stored = $conversation;
				return $conversation;
			}
		);
		$conversation = new Conversation();
		$conversation->setId(7);
		$conversation->setMetadata(['token_count' => 9000]);

		putenv('OPENAI_API_KEY=env-key');
		try {
			$this->handler(['chatProvider' => 'some-new-provider'])->checkAndSummarize($conversation);
		} finally {
			putenv('OPENAI_API_KEY');
		}

		$this->assertSame([], array_filter($this->logged, static fn (array $l): bool => $l[0] === 'error'));
		$this->assertSame('Answer from /v1/chat/completions', $stored->getMetadata()['summary']);
		$this->assertSame(1, $stored->getMetadata()['summarized_messages']);

		$requests = $this->requests();
		$this->assertCount(1, $requests);
		$this->assertSame('/v1/chat/completions', $requests[0]['path']);
		$this->assertSame('Bearer env-key', $requests[0]['auth']);
	}//end testAnUnknownProviderSummarisesThroughTheEnvironmentOpenAiDefaults()
}//end class
