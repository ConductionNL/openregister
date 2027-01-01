<?php

/**
 * Unit tests for ChatContextPrompts: the app and retrieved-context sections of a chat's system prompt.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Mcp\Service\Chat\ChatContextPrompts;
use PHPUnit\Framework\TestCase;

/**
 * Each section is empty without input, and otherwise lists what the model needs.
 */
class ChatContextPromptsTest extends TestCase {

	/**
	 * Without an app context snapshot the section is empty.
	 *
	 * @return void
	 */
	public function testNoAppContextAddsNothing(): void {
		$this->assertSame('', (new ChatContextPrompts())->appContext(cnAiContext: []));
	}//end testNoAppContextAddsNothing()

	/**
	 * Scalar fields are listed as they are, others as JSON without escaped slashes.
	 *
	 * @return void
	 */
	public function testAppContextListsEveryField(): void {
		$prompt = (new ChatContextPrompts())->appContext(
			cnAiContext: ['app' => 'dossiq', 'objectId' => 42, 'route' => ['path' => '/cases/7']]
		);

		$this->assertStringStartsWith("\n\nCURRENT APP CONTEXT", $prompt);
		$this->assertStringContainsString("- app: dossiq\n", $prompt);
		$this->assertStringContainsString("- objectId: 42\n", $prompt);
		$this->assertStringContainsString("- route: {\"path\":\"/cases/7\"}\n", $prompt);
	}//end testAppContextListsEveryField()

	/**
	 * Without retrieved context the section is empty.
	 *
	 * @return void
	 */
	public function testNoRetrievedContextAddsNothing(): void {
		$prompts = new ChatContextPrompts();

		$this->assertSame('', $prompts->ragContext(contextText: ''));
		$this->assertSame('', $prompts->ragContext(contextText: null));
	}//end testNoRetrievedContextAddsNothing()

	/**
	 * Retrieved context is quoted and the model is told to cite its sources.
	 *
	 * @return void
	 */
	public function testRetrievedContextIsQuotedWithInstructions(): void {
		$prompt = (new ChatContextPrompts())->ragContext(contextText: 'Case 7 is open.');

		$this->assertStringContainsString("CONTEXT:\nCase 7 is open.\n\n", $prompt);
		$this->assertStringContainsString('say so honestly', $prompt);
		$this->assertStringEndsWith('Always cite which sources you used when answering.', $prompt);
	}//end testRetrievedContextIsQuotedWithInstructions()
}//end class
