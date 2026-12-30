<?php

/**
 * Direct test of the checksum over a content report copy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ContentReport;
use OCA\OpenRegister\Db\ContentReportCopyHash;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins ContentReportCopyHash::of, that ContentReport::hashCopy delegates, and that a report checks its copy with it.
 */
#[CoversClass(\OCA\OpenRegister\Db\ContentReportCopyHash::class)]
#[CoversClass(\OCA\OpenRegister\Db\ContentReport::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ContentReportCopyHashTest extends TestCase {

	/**
	 * The hash is SHA-256 over the copy's JSON, slashes and unicode unescaped.
	 *
	 * @return void
	 */
	public function testHashesTheUnescapedJson(): void {
		$copy = ['object' => ['bericht' => 'bewijs é', 'url' => 'https://a/b']];

		$this->assertSame(hash('sha256', '{"object":{"bericht":"bewijs é","url":"https://a/b"}}'), ContentReportCopyHash::of(copy: $copy));
		$this->assertSame(hash('sha256', '[]'), ContentReportCopyHash::of(copy: []));
		$this->assertNotSame(ContentReportCopyHash::of(copy: ['a' => 1]), ContentReportCopyHash::of(copy: ['a' => 2]));
	}//end testHashesTheUnescapedJson()

	/**
	 * The entity's hashCopy delegates, and a stored hash from it checks the copy.
	 *
	 * @return void
	 */
	public function testTheEntityHashesAndChecksTheSame(): void {
		$copy = ['object' => ['bericht' => 'bewijs']];
		$this->assertSame(ContentReportCopyHash::of(copy: $copy), ContentReport::hashCopy(copy: $copy));

		$report = new ContentReport();
		$report->setCopy($copy);
		$report->setCopyHash(ContentReportCopyHash::of(copy: $copy));
		$this->assertTrue($report->copyIsIntact());

		$report->setCopy(['object' => ['bericht' => 'gewijzigd']]);
		$this->assertFalse($report->copyIsIntact());
	}//end testTheEntityHashesAndChecksTheSame()
}//end class
