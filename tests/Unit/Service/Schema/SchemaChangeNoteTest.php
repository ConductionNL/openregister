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
use PHPUnit\Framework\TestCase;

/**
 * Pins SchemaChangeNote::of and that SchemaChangeNoticeService answers the same.
 *
 * @covers \OCA\OpenRegister\Service\Schema\SchemaChangeNote
 * @covers \OCA\OpenRegister\Service\Schema\SchemaChangeNoticeService
 */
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
	 * The service's static still answers through the split-out class.
	 *
	 * @return void
	 */
	public function testTheServiceDelegates(): void {
		$this->assertSame(SchemaChangeNote::of(' a <b>b</b> '), SchemaChangeNoticeService::note(' a <b>b</b> '));
	}//end testTheServiceDelegates()
}//end class
