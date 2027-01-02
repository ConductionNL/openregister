<?php

/**
 * OpenRegister Chat Service
 *
 * The LLM settings page's chat test. The chat engine it once fronted (conversations,
 * messages, titles and RAG turns) was retired with the chat controllers; hermiq owns chat now.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

namespace OCA\OpenRegister\Mcp\Service;

use OCA\OpenRegister\Kernel\Contracts\ChatServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ChatProbe;
use Psr\Log\LoggerInterface;

/**
 * ChatService
 *
 * Answers the LLM settings page's chat test.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
class ChatService implements ChatServiceInterface {

	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The static answer of the facade's simplified chat test.
	 *
	 * @var array{success: bool, message: string, note: string}
	 */
	private const SIMPLIFIED_TEST_RESULT = [
		'success' => true,
		'message' => 'Chat testing method simplified in facade. Use ResponseGenerationHandler for detailed testing.',
		'note' => 'Full testChat implementation preserved in ChatService_ORIGINAL_2156.php backup.',
	];

	/**
	 * Test chat functionality with custom configuration
	 *
	 * NOTE: This is a simplified version. The full testChat implementation
	 * is preserved in ChatService_ORIGINAL_2156.php backup if needed.
	 *
	 * @param ChatProbe $probe The provider, its configuration and the test message.
	 *
	 * @return array Test result with success status, message, and optional error.
	 *
	 * @spec exclude Facade plumbing: simplified stub returning a static result; real testing goes through
	 *       ResponseGenerationHandler (chat-ai). No standalone contract.
	 */
	#[\Override]
	public function testChat(ChatProbe $probe): array {
		return $this->simplifiedChatTest(probe: $probe);
	}//end testChat()

	/**
	 * The facade's simplified chat test: log the attempt and answer with the static result.
	 *
	 * @param ChatProbe $probe The provider and its configuration.
	 *
	 * @return array Test result with success status, message, and optional error.
	 */
	private function simplifiedChatTest(ChatProbe $probe): array {
		$this->logger->info(
			message: '[ChatService] Testing chat functionality',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'provider' => $probe->provider,
				'model' => $probe->model(),
			]
		);

		// Simplified test method for facade.
		// Full implementation available in backup if needed.
		return self::SIMPLIFIED_TEST_RESULT;
	}//end simplifiedChatTest()
}//end class
