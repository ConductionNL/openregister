<?php

/**
 * Direct tests for RedactionVerdictStore::assertMayBePublished(): an anonymised copy publishes only on a clean verdict.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Exception\RedactionNotPublishableException;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCP\Files\File;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RedactionNotPublishableException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RedactionAssertMayBePublishedTest extends TestCase {

	/**
	 * A file that is not an anonymised copy is not checked at all.
	 *
	 * @return void
	 */
	public function testOrdinaryFileIsNotChecked(): void {
		$manager = $this->createMock(IFilesMetadataManager::class);
		$manager->expects($this->never())->method('getMetadata');

		(new RedactionVerdictStore($manager, $this->createMock(LoggerInterface::class)))->assertMayBePublished($this->file('besluit.pdf'));

		$this->addToAssertionCount(1);
	}

	/**
	 * An anonymised copy without a recorded verdict, or with a clean publishable one, passes.
	 *
	 * @return void
	 */
	public function testNoVerdictOrCleanVerdictPasses(): void {
		$this->store(null)->assertMayBePublished($this->file('besluit_anonymized.pdf'));
		$this->store(['verdict' => 'clean', 'mayBePublished' => true])->assertMayBePublished($this->file('besluit_anonymized.pdf'));

		$this->addToAssertionCount(2);
	}

	/**
	 * A leaking verdict is refused, naming each route once, in order.
	 *
	 * @return void
	 */
	public function testLeakingVerdictIsRefusedWithItsRoutes(): void {
		$verdict = [
			'verdict'  => 'leaking',
			'findings' => [['route' => 'text-layer', 'count' => 2], ['route' => 'metadata', 'count' => 1], ['route' => 'text-layer', 'count' => 1]],
		];

		try {
			$this->store($verdict)->assertMayBePublished($this->file('besluit_anonymized.pdf'));
			$this->fail('expected a refusal');
		} catch (RedactionNotPublishableException $refused) {
			$this->assertSame('leaking', $refused->verdict);
			$this->assertSame(['text-layer', 'metadata'], $refused->routes);
			$this->assertSame(
				'This anonymised copy cannot be published: its redaction verdict is leaking (routes: text-layer, metadata).'
				. ' Anonymise the file again and check the result.',
				$refused->getMessage()
			);
		}
	}

	/**
	 * A clean verdict that was not marked publishable is refused without routes.
	 *
	 * @return void
	 */
	public function testCleanButNotPublishableIsRefused(): void {
		try {
			$this->store(['verdict' => 'clean', 'mayBePublished' => false])->assertMayBePublished($this->file('x_anonymized.docx'));
			$this->fail('expected a refusal');
		} catch (RedactionNotPublishableException $refused) {
			$this->assertSame('clean', $refused->verdict);
			$this->assertSame([], $refused->routes);
			$this->assertSame(
				'This anonymised copy cannot be published: its redaction verdict is clean. Anonymise the file again and check the result.',
				$refused->getMessage()
			);
		}
	}

	/**
	 * A verdict that cannot be read refuses as unverifiable.
	 *
	 * @return void
	 */
	public function testUnreadableVerdictIsRefusedAsUnverifiable(): void {
		$manager = $this->createMock(IFilesMetadataManager::class);
		$manager->method('getMetadata')->willThrowException(new RuntimeException('metadata weg'));

		try {
			(new RedactionVerdictStore($manager, $this->createMock(LoggerInterface::class)))->assertMayBePublished($this->file('x_anonymized.pdf'));
			$this->fail('expected a refusal');
		} catch (RedactionNotPublishableException $refused) {
			$this->assertSame('unverifiable', $refused->verdict);
			$this->assertSame([], $refused->routes);
			$this->assertSame('This anonymised copy cannot be published: its redaction verdict could not be read.', $refused->getMessage());
		}
	}

	/**
	 * A store whose metadata for file 42 holds the given verdict, or none.
	 *
	 * @param array<string, mixed>|null $verdict The stored verdict, or null for none.
	 *
	 * @return RedactionVerdictStore
	 */
	private function store(?array $verdict): RedactionVerdictStore {
		$metadata = $this->createMock(IFilesMetadata::class);
		$metadata->method('hasKey')->willReturn($verdict !== null);
		$metadata->method('getString')->willReturn((string)json_encode($verdict));
		$manager = $this->createMock(IFilesMetadataManager::class);
		$manager->method('getMetadata')->with(42, true)->willReturn($metadata);

		return new RedactionVerdictStore($manager, $this->createMock(LoggerInterface::class));
	}

	/**
	 * A file with the given name and id 42.
	 *
	 * @param string $name The file name.
	 *
	 * @return File
	 */
	private function file(string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn(42);

		return $file;
	}
}
