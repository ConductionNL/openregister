<?php

/**
 * Direct test of the stateless schema change note validator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Schema\SchemaChangeNote;
use OCA\OpenRegister\Service\Schema\SchemaChangeNoticeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins SchemaChangeNote::of and that SchemaChangeNoticeService answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Schema\SchemaChangeNote::class)]
#[CoversClass(\OCA\OpenRegister\Service\Schema\SchemaChangeNoticeService::class)]
final class SchemaChangeNoteTest extends TestCase {

	/**
	 * No note, a blank note and markup-only text read as none; markup is stripped.
	 *
	 * @return void
	 */
	public function testANoteIsPlainTrimmedTextOrNone(): void {
		$this->assertNull(SchemaChangeNote::of(null));
		$this->assertNull(SchemaChangeNote::of(" \n "));
		$this->assertNull(SchemaChangeNote::of('<b></b>'));
		$this->assertSame('Use omschrijving', SchemaChangeNote::of(' <i>Use</i> omschrijving '));
	}//end testANoteIsPlainTrimmedTextOrNone()

	/**
	 * The limit counts characters, not bytes, and is the service's limit.
	 *
	 * @return void
	 */
	public function testTheLimitIsFiveHundredCharacters(): void {
		$this->assertSame(500, SchemaChangeNote::MAX);
		$this->assertSame(SchemaChangeNote::MAX, SchemaChangeNoticeService::NOTE_MAX);
		$this->assertSame(500, mb_strlen((string)SchemaChangeNote::of(str_repeat('ë', 500))));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('changeNotice may be at most 500 characters.');
		SchemaChangeNote::of(str_repeat('x', 501));
	}//end testTheLimitIsFiveHundredCharacters()

	/**
	 * A note that is not text is refused.
	 *
	 * @return void
	 */
	public function testANonTextNoteIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('changeNotice must be a text.');
		SchemaChangeNote::of(42);
	}//end testANonTextNoteIsRefused()

	/**
	 * A note is plain, trimmed text of at most 500 characters, or none.
	 *
	 * @return void
	 */
	public function testTheNoteIsPlainTrimmedAndBounded(): void {
		$this->assertNull(SchemaChangeNote::of(null));
		$this->assertNull(SchemaChangeNote::of('  '));
		$this->assertSame('Use omschrijving', SchemaChangeNote::of(' <b>Use</b> omschrijving '));
		$this->assertSame(500, mb_strlen((string)SchemaChangeNote::of(str_repeat('é', 500))));

		try {
			SchemaChangeNote::of(str_repeat('x', 501));
			$this->fail('A note over 500 characters must be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('changeNotice may be at most 500 characters.', $e->getMessage());
		}

		$this->expectExceptionMessage('changeNotice must be a text.');
		SchemaChangeNote::of(['x']);
	}//end testTheNoteIsPlainTrimmedAndBounded()
}//end class
