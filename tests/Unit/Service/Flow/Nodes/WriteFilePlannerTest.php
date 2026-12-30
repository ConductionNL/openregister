<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Flow\Nodes\WriteFilePlanner;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The planner turns every item into a write before anything is written.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
 */
class WriteFilePlannerTest extends TestCase {

	private function planner(): WriteFilePlanner {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		return new WriteFilePlanner($l10n);
	}

	public function testPlansTheItemsOwnUuidAndContent(): void {
		$items = [['json' => ['uuid' => 'u-1', 'content' => 'hello', 'n' => '7']]];
		$plan  = $this->planner()->planAll($items, ['fileName' => 'receipt-{{n}}.txt']);
		$this->assertSame([['uuid' => 'u-1', 'name' => 'receipt-7.txt', 'content' => 'hello', 'share' => false]], $plan);
	}

	public function testFallsBackToTheSelfIdAndHonoursShare(): void {
		$items = [['json' => ['@self' => ['id' => 'self-1'], 'content' => 'x']]];
		$plan  = $this->planner()->planAll($items, ['fileName' => 'a.txt', 'share' => true]);
		$this->assertSame('self-1', $plan[0]['uuid']);
		$this->assertTrue($plan[0]['share']);
	}

	public function testConfiguredUuidAndContentTemplatesWin(): void {
		$items = [['json' => ['uuid' => 'own', 'target' => 'cfg', 'body' => 'b']]];
		$plan  = $this->planner()->planAll($items, ['fileName' => 'a.txt', 'uuid' => '{{target}}', 'content' => '{{body}}!']);
		$this->assertSame('cfg', $plan[0]['uuid']);
		$this->assertSame('b!', $plan[0]['content']);
	}

	public function testDecodesBase64(): void {
		$items = [['json' => ['uuid' => 'u', 'content' => base64_encode('bytes')]]];
		$plan  = $this->planner()->planAll($items, ['fileName' => 'a.bin', 'encoding' => 'base64']);
		$this->assertSame('bytes', $plan[0]['content']);
	}

	public function testRefusesInvalidBase64(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not valid base64');
		$this->planner()->planAll([['json' => ['uuid' => 'u', 'content' => '***']]], ['fileName' => 'a.bin', 'encoding' => 'base64']);
	}

	public function testRefusesAnItemWithoutAnObject(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Item 0 names no object');
		$this->planner()->planAll([['json' => ['content' => 'x']]], ['fileName' => 'a.txt']);
	}

	public function testRefusesAnEmptyFileNameAndStripsPaths(): void {
		$plan = $this->planner()->planAll([['json' => ['uuid' => 'u', 'content' => 'x']]], ['fileName' => '../dir\\evil.txt']);
		$this->assertSame('evil.txt', $plan[0]['name']);
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('file name is empty');
		$this->planner()->planAll([['json' => ['uuid' => 'u', 'content' => 'x']]], ['fileName' => '..']);
	}

	public function testRefusesMissingContentAndPlansNothingWhenOneItemIsBad(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no content to write');
		$this->planner()->planAll(
			[['json' => ['uuid' => 'a', 'content' => 'ok']], ['json' => ['uuid' => 'b']]],
			['fileName' => 'a.txt']
		);
	}
}
