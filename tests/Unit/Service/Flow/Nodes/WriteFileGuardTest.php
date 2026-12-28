<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileGuard;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Bytes are scanned like every upload; without a scanner nothing passes.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
 */
class WriteFileGuardTest extends TestCase {

	private const WRITE = ['uuid' => 'o-1', 'name' => 'a.txt', 'content' => 'abc'];

	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => vsprintf($text, $params));
		return $l10n;
	}

	public function testReturnsTheVerdictOfTheScanner(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->expects($this->once())->method('scanBytes')->with('a.txt', 'abc')->willReturn(['verdict' => 'clean']);
		$this->assertSame(['verdict' => 'clean'], (new WriteFileGuard($this->l10n(), $scanner))->scanned(self::WRITE));
	}

	public function testRefusesWithoutAScanner(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The file "a.txt" was not written on object o-1');
		(new WriteFileGuard($this->l10n()))->scanned(self::WRITE);
	}

	public function testWrapsAScannerRefusalNamingTheFile(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->method('scanBytes')->willThrowException(new RuntimeException('virus found'));
		try {
			(new WriteFileGuard($this->l10n(), $scanner))->scanned(self::WRITE);
			$this->fail('Expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('virus found', $e->getMessage());
			$this->assertStringContainsString('o-1', $e->getMessage());
		}
	}

	public function testRecordsTheVerdictOnTheFile(): void {
		$scanner = $this->createMock(UploadMalwareCheckInterface::class);
		$scanner->expects($this->once())->method('record')->with(41, ['verdict' => 'clean'])->willReturn(true);
		(new WriteFileGuard($this->l10n(), $scanner))->recordVerdict(41, ['verdict' => 'clean']);
	}

	public function testRecordingWithoutAScannerIsANoop(): void {
		(new WriteFileGuard($this->l10n()))->recordVerdict(41, []);
		$this->addToAssertionCount(1);
	}
}
