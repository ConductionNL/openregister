<?php

/**
 * BrowseResult is one page of an upstream catalogue and renders as the browse answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\BrowseQuery;
use OCA\OpenRegister\Service\SchemaImport\BrowseResult;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BrowseResult::class)]
#[UsesClass(BrowseQuery::class)]
#[UsesClass(UpstreamVersion::class)]
final class BrowseResultTest extends TestCase {

	private function version(): UpstreamVersion {
		return new UpstreamVersion(record: ['version' => '2026.1', 'url' => 'https://example.org/catalogue', 'etag' => 'abc']);
	}

	public function testItRendersTheItemsTheQueryAndTheUpstreamVersion(): void {
		$result = new BrowseResult(
			record: [
				'items' => [['name' => 'Persoon'], ['name' => 'Adres']],
				'upstreamVersion' => $this->version(),
				'query' => BrowseQuery::fromArray(params: ['q' => ' persoon ', 'path' => '/a/b/', 'page' => '3']),
				'hasMore' => true,
			]
		);

		$this->assertSame(
			expected: [
				'items' => [['name' => 'Persoon'], ['name' => 'Adres']],
				'upstreamVersion' => ['version' => '2026.1', 'url' => 'https://example.org/catalogue', 'etag' => 'abc'],
				'q' => 'persoon',
				'path' => 'a/b',
				'page' => 3,
				'hasMore' => true,
			],
			actual: $result->toArray()
		);
	}

	public function testThereIsNoNextPageUnlessTheRecordSaysSo(): void {
		$result = new BrowseResult(
			record: ['items' => [], 'upstreamVersion' => $this->version(), 'query' => BrowseQuery::fromArray(params: [])]
		);

		$this->assertFalse(condition: $result->hasMore);
		$this->assertFalse(condition: $result->toArray()['hasMore']);
		$this->assertSame(expected: 1, actual: $result->toArray()['page']);
	}
}
