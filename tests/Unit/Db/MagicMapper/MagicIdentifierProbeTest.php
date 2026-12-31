<?php

/**
 * MagicIdentifierProbeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An identifier probe looks an object up by numeric id and by uuid or slug, or by uuid only when asked.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe::class)]
class MagicIdentifierProbeTest extends TestCase {

	public function testANumericIdentifierIsAlsoAnId(): void {
		$probe = new MagicIdentifierProbe(identifier: '42', includeDeleted: false);

		$this->assertSame(42, $probe->idParam);
		$this->assertSame('42', $probe->otherParam());
	}//end testANumericIdentifierIsAlsoAnId()

	public function testAUuidIsNoId(): void {
		$probe = new MagicIdentifierProbe(identifier: '7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d', includeDeleted: true);

		$this->assertSame(-1, $probe->idParam);
		$this->assertSame('7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d', $probe->otherParam());
		$this->assertTrue($probe->includeDeleted);
	}//end testAUuidIsNoId()

	public function testUuidOnlyNeverReadsAnIdOrOtherIdentifier(): void {
		$probe = new MagicIdentifierProbe(identifier: '42', includeDeleted: false, uuidOnly: true);

		$this->assertSame(-1, $probe->idParam);
		$this->assertNull($probe->otherParam());
	}//end testUuidOnlyNeverReadsAnIdOrOtherIdentifier()
}//end class
