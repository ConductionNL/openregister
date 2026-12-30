<?php

/**
 * SnippetCopyStateTest — the copy state keeps what it was given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\ContentSnippetSource;
use OCA\OpenRegister\Service\Search\SnippetCopyState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SnippetCopyState keeps its three facts, and ContentSnippetSource reads them from it unswapped.
 */
#[CoversClass(SnippetCopyState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\ContentSnippetSource::class)]
final class SnippetCopyStateTest extends TestCase {
	public function testKeepsEachFact(): void {
		$copy = new SnippetCopyState(anonymisedCopy: false, verdict: null, published: true);

		self::assertFalse($copy->anonymisedCopy);
		self::assertNull($copy->verdict);
		self::assertTrue($copy->published);
	}

	public function testTheSourceReadsTheCopyStateUnswapped(): void {
		$source = new ContentSnippetSource(
			fileId: 1,
			text: 'tekst',
			copy: new SnippetCopyState(anonymisedCopy: false, verdict: 'pending', published: true),
			readableByCaller: false,
		);

		self::assertFalse($source->anonymisedCopy);
		self::assertSame('pending', $source->verdict);
		self::assertTrue($source->published);
		self::assertFalse($source->readableByCaller);
	}
}
