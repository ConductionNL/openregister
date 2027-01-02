<?php

/**
 * ContentSnippetSource carries the file, its text and the visibility flags unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * ContentSnippetSource carries the file, its text and the visibility flags unchanged.
 */
#[CoversClass(ContentSnippetSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SnippetCopyState::class)]
final class ContentSnippetSourceTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$source = new ContentSnippetSource(
			fileId: 42,
			text: 'hello world',
			copy: new SnippetCopyState(anonymisedCopy: true, verdict: 'clean', published: false),
			readableByCaller: true,
		);

		self::assertSame(42, $source->fileId);
		self::assertSame('hello world', $source->text);
		self::assertTrue($source->anonymisedCopy);
		self::assertSame('clean', $source->verdict);
		self::assertFalse($source->published);
		self::assertTrue($source->readableByCaller);
	}
}
