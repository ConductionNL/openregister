<?php

/**
 * RedactionReviewMarkTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use DateTime;
use OCA\OpenRegister\Db\RedactionReviewMark;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A redaction review mark records who checked which redaction run of a file, and when.
 */
#[CoversClass(\OCA\OpenRegister\Db\RedactionReviewMark::class)]
class RedactionReviewMarkTest extends TestCase {

	public function testItSerialisesWhoCheckedWhichRunAndWhen(): void {
		$mark = new RedactionReviewMark();
		$mark->setId(5);
		$mark->setFileId(812);
		$mark->setRunFingerprint('sha256:abc');
		$mark->setCheckedBy('reviewer');
		$mark->setCheckedAt(new DateTime('2026-12-28T10:15:00+00:00'));

		$this->assertSame(
			[
				'id'             => 5,
				'fileId'         => 812,
				'runFingerprint' => 'sha256:abc',
				'checkedBy'      => 'reviewer',
				'checkedAt'      => '2026-12-28T10:15:00+00:00',
			],
			$mark->jsonSerialize()
		);
	}//end testItSerialisesWhoCheckedWhichRunAndWhen()

	public function testANewMarkIsUncheckedAndTyped(): void {
		$mark = new RedactionReviewMark();

		$this->assertNull($mark->jsonSerialize()['checkedAt']);
		$this->assertSame(0, $mark->jsonSerialize()['fileId']);
		$this->assertSame(
			['id' => 'integer', 'fileId' => 'integer', 'runFingerprint' => 'string', 'checkedBy' => 'string', 'checkedAt' => 'datetime'],
			$mark->getFieldTypes()
		);
	}//end testANewMarkIsUncheckedAndTyped()
}//end class
