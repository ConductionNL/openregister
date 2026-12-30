<?php

/**
 * RetrievedContextBuilder Test
 *
 * How search results become chat context: in order, within the file and
 * object source limits, skipping what is not a result.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Chat;

use OCA\OpenRegister\Mcp\Service\Chat\RetrievedContextBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for RetrievedContextBuilder.
 */
class RetrievedContextBuilderTest extends TestCase {
	/**
	 * Settings with both source types on and the given limits.
	 *
	 * @param int  $files   The file source limit.
	 * @param int  $objects The object source limit.
	 * @param bool $withFiles   Whether files are included.
	 * @param bool $withObjects Whether objects are included.
	 *
	 * @return array<string, mixed>
	 */
	private static function settings(int $files, int $objects, bool $withFiles=true, bool $withObjects=true): array {
		return [
			'includeFiles' => $withFiles,
			'includeObjects' => $withObjects,
			'numSourcesFiles' => $files,
			'numSourcesObjects' => $objects,
		];
	}//end settings()

	/**
	 * A search result.
	 *
	 * @param string $type The entity type.
	 * @param string $id   The entity id.
	 *
	 * @return array<string, string>
	 */
	private static function hit(string $type, string $id): array {
		return ['entity_type' => $type, 'entity_id' => $id, 'text' => $type . ' ' . $id];
	}//end hit()

	/**
	 * Build a context on a logger that must not be called.
	 *
	 * @param array<int, mixed>    $results  The search results.
	 * @param array<string, mixed> $settings The search settings.
	 *
	 * @return array<string, mixed>
	 */
	private function build(array $results, array $settings): array {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		return (new RetrievedContextBuilder(logger: $logger))->build(results: $results, settings: $settings);
	}//end build()

	/**
	 * Each type stops at its own limit; the text lists every kept source.
	 *
	 * @return void
	 */
	public function testEachTypeStopsAtItsLimit(): void {
		$context = $this->build(
			results: [
				self::hit(type: 'file', id: 'f1'),
				self::hit(type: 'file', id: 'f2'),
				self::hit(type: 'object', id: 'o1'),
				self::hit(type: 'file', id: 'f3'),
			],
			settings: self::settings(files: 1, objects: 2)
		);

		$this->assertSame(expected: 1, actual: $context['fileSources']);
		$this->assertSame(expected: 1, actual: $context['objectSources']);
		$this->assertCount(expectedCount: 2, haystack: $context['sources']);
		$this->assertStringContainsString(needle: "file f1\n\n", haystack: $context['text']);
		$this->assertStringContainsString(needle: "object o1\n\n", haystack: $context['text']);
		$this->assertStringNotContainsString(needle: 'file f2', haystack: $context['text']);
		$this->assertArrayNotHasKey(key: 'settings', array: $context);
	}//end testEachTypeStopsAtItsLimit()

	/**
	 * Once both limits are reached, later results are not read.
	 *
	 * @return void
	 */
	public function testStopsWhenBothLimitsAreReached(): void {
		$context = $this->build(
			results: [self::hit(type: 'file', id: 'f1'), self::hit(type: 'object', id: 'o1'), self::hit(type: 'other', id: 'x1')],
			settings: self::settings(files: 1, objects: 1)
		);

		$this->assertCount(expectedCount: 2, haystack: $context['sources']);
		$this->assertStringNotContainsString(needle: 'other x1', haystack: $context['text']);
	}//end testStopsWhenBothLimitsAreReached()

	/**
	 * An excluded type is skipped, and a type without limit is always kept.
	 *
	 * @return void
	 */
	public function testExcludedTypeIsSkippedAndOtherTypesAreKept(): void {
		$context = $this->build(
			results: [self::hit(type: 'object', id: 'o1'), self::hit(type: 'other', id: 'x1'), self::hit(type: 'file', id: 'f1')],
			settings: self::settings(files: 5, objects: 5, withObjects: false)
		);

		$this->assertSame(expected: 0, actual: $context['objectSources']);
		$this->assertSame(expected: 1, actual: $context['fileSources']);
		$this->assertCount(expectedCount: 2, haystack: $context['sources']);
		$this->assertStringContainsString(needle: 'other x1', haystack: $context['text']);
	}//end testExcludedTypeIsSkippedAndOtherTypesAreKept()

	/**
	 * A result that is not an array is skipped with a warning.
	 *
	 * @return void
	 */
	public function testNonArrayResultIsSkippedWithAWarning(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with(
				'[ContextRetrievalHandler] Skipping non-array result',
				$this->callback(callback: static fn (array $context): bool => $context['resultType'] === 'string')
			);

		$context = (new RetrievedContextBuilder(logger: $logger))->build(
			results: ['not a result', self::hit(type: 'file', id: 'f1')],
			settings: self::settings(files: 3, objects: 3)
		);

		$this->assertCount(expectedCount: 1, haystack: $context['sources']);
		$this->assertSame(expected: 1, actual: $context['fileSources']);
	}//end testNonArrayResultIsSkippedWithAWarning()

	/**
	 * No results give an empty context.
	 *
	 * @return void
	 */
	public function testNoResultsGiveAnEmptyContext(): void {
		$this->assertSame(
			expected: ['text' => '', 'sources' => [], 'fileSources' => 0, 'objectSources' => 0],
			actual: $this->build(results: [], settings: self::settings(files: 1, objects: 1))
		);
	}//end testNoResultsGiveAnEmptyContext()
}//end class
