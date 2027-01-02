<?php

/**
 * ChatTranscriptRequest: the title a saved conversation gets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Integration;

use DateTimeImmutable;
use OCA\OpenRegister\Files\Service\Integration\ChatTranscriptRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/file-actions/spec.md#requirement-a-talk-action-saves-a-conversation-to-a-register-object
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\Integration\ChatTranscriptRequest::class)]
class ChatTranscriptRequestTest extends TestCase {

	public static function conversations(): array {
		return [
			'named'        => ['Team sync', 'Team sync'],
			'padded'       => ["  Team sync \n", 'Team sync'],
			'empty'        => ['', 'Chat'],
			'only spaces'  => ['   ', 'Chat'],
		];
	}

	#[DataProvider('conversations')]
	public function testTheTitleIsTheTrimmedConversationOrChat(string $conversation, string $expected): void {
		$request = new ChatTranscriptRequest(conversation: $conversation, messages: [], savedBy: 'alice', savedAt: new DateTimeImmutable('2026-12-30'));

		$this->assertSame(expected: $expected, actual: $request->title());
	}
}
