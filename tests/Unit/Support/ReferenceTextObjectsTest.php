<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for value-object methods no test named: ReferrerPage (the
 * page fills to its limit; the offset still to skip shrinks with every row
 * read), SearchReferenceText (blank and positive-id readings),
 * SaveObject\ReferenceText (query and path stripped, numeric or canonical
 * uuid identifiers) and PropertyDefinitionPair (keyword presence on either
 * side, present-null counts).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\ReferrerPage;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceText;
use OCA\OpenRegister\Service\Object\SearchReferenceText;
use OCA\OpenRegister\Service\Schema\PropertyDefinitionPair;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ReferrerPage::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SearchReferenceText::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schema\PropertyDefinitionPair::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
final class ReferenceTextObjectsTest extends TestCase {

	public function testReferrerPageDefaults(): void {
		$page = new ReferrerPage('target', []);

		$this->assertSame(30, $page->limit);
		$this->assertSame(0, $page->offset);
		$this->assertSame('target', $page->targetUuid);
		$this->assertFalse($page->isFull());
		$this->assertSame(30, $page->remaining());
		$this->assertSame([], $page->rows());
	}

	public function testReferrerPageFillsToItsLimit(): void {
		$page = new ReferrerPage(null, ['_limit' => 2, '_offset' => 5]);

		$page->add(['id' => 1]);
		$this->assertFalse($page->isFull());
		$this->assertSame(1, $page->remaining());
		$page->add(['id' => 2]);
		$this->assertTrue($page->isFull());
		$this->assertSame(0, $page->remaining());
		$this->assertSame([['id' => 1], ['id' => 2]], $page->rows());
	}

	public function testTheOffsetStillToSkipShrinksWithRowsRead(): void {
		$page = new ReferrerPage(null, ['_limit' => 10, '_offset' => 5]);

		$this->assertSame(5, $page->nextOffset());
		$page->countRead(3);
		$this->assertSame(2, $page->nextOffset());
		$page->countRead(4);
		$this->assertSame(0, $page->nextOffset());
	}

	public function testSearchReferenceText(): void {
		$this->assertTrue((new SearchReferenceText('  '))->isBlank());
		$this->assertFalse((new SearchReferenceText(' x '))->isBlank());
		$this->assertSame('x', (new SearchReferenceText(' x '))->text);
		$this->assertSame(42, (new SearchReferenceText(' 42 '))->positiveId());
		$this->assertSame(7, (new SearchReferenceText(7))->positiveId());
		foreach (['0', '-3', '4.5', '1e3', 'abc', '', 0] as $reference) {
			$this->assertNull((new SearchReferenceText($reference))->positiveId(), var_export($reference, true));
		}
	}

	public function testReferenceTextStripsQueryAndPath(): void {
		$text = new ReferenceText();

		$this->assertSame('/api/objects/r/s/abc', $text->withoutQuery('/api/objects/r/s/abc?_extend=x&y=1'));
		$this->assertSame('', $text->withoutQuery('?only'));
		$this->assertSame('plain', $text->withoutQuery('plain'));
		$this->assertSame('abc', $text->lastSegment('/api/objects/r/s/abc'));
		$this->assertSame('', $text->lastSegment('/api/objects/'));
		$this->assertSame('plain', $text->lastSegment('plain'));
	}

	public function testReferenceTextIdentifiers(): void {
		$text = new ReferenceText();

		$this->assertTrue($text->isIdentifier('42'));
		$this->assertTrue($text->isIdentifier('5f2c3b1e-1a2b-4c3d-8e9f-0a1b2c3d4e5f'));
		$this->assertFalse($text->isIdentifier('person'));
		$this->assertFalse($text->isIdentifier(''));
		$this->assertFalse($text->isIdentifier('5f2c3b1e1a2b4c3d8e9f0a1b2c3d4e5f-'));
	}

	public function testPropertyDefinitionPair(): void {
		$pair = new PropertyDefinitionPair('age', ['minimum' => 0, 'maximum' => null], ['minimum' => 18, 'pattern' => 'x']);

		$this->assertTrue($pair->hasOld('maximum'));
		$this->assertFalse($pair->hasNew('maximum'));
		$this->assertTrue($pair->hasNew('pattern'));
		$this->assertFalse($pair->hasOld('pattern'));
		$this->assertTrue($pair->hasBoth('minimum'));
		$this->assertFalse($pair->hasBoth('maximum'));
		$this->assertFalse($pair->hasBoth('pattern'));
		$this->assertFalse($pair->hasBoth('type'));
		$this->assertSame(
			['property' => 'age', 'kind' => 'constraint_tightened', 'old' => ['minimum' => 0], 'new' => ['minimum' => 18]],
			$pair->tightened(['minimum' => 0], ['minimum' => 18])
		);
		$this->assertSame(
			['property' => 'age', 'kind' => 'constraint_relaxed', 'old' => null, 'new' => ['maximum' => 1]],
			$pair->relaxed(null, ['maximum' => 1])
		);
	}
}
