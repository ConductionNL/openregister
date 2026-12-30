<?php

/**
 * Unit tests for ContextChatCandidate's title and plain-text content.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Listener\ContextChatCandidate;
use PHPUnit\Framework\TestCase;

class ContextChatCandidateTest extends TestCase {

	private function candidate(array $data, array $writeOnly = []): ContextChatCandidate {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setObject($data);
		$schema = $this->createMock(Schema::class);
		$schema->method('getWriteOnlyProperties')->willReturn($writeOnly);

		return new ContextChatCandidate(object: $object, schema: $schema);
	}

	public function testTheTitleIsTheName(): void {
		$this->assertSame('Permit', $this->candidate(data: ['name' => 'Permit', 'summary' => 'A permit'])->title());
	}

	public function testTheTitleFallsBackToTheSummary(): void {
		$this->assertSame('A permit', $this->candidate(data: ['name' => '', 'summary' => 'A permit'])->title());
	}

	public function testTheTitleFallsBackToTheUuid(): void {
		$this->assertSame('uuid-1', $this->candidate(data: [])->title());
	}

	public function testTheContentListsScalarPropertiesOnly(): void {
		$content = $this->candidate(
			data: ['@self' => ['id' => 1], 'name' => 'Permit', 'secret' => 'x', 'tags' => ['a'], 'count' => 3],
			writeOnly: ['secret']
		)->content();

		$this->assertStringContainsString('name: Permit' . PHP_EOL . 'count: 3', $content);
		$this->assertStringNotContainsString('secret', $content);
		$this->assertStringNotContainsString('tags', $content);
		$this->assertStringNotContainsString('@self', $content);
	}
}
