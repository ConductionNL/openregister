<?php

/**
 * x-property-rbac is found at the schema and on properties, and only there (#4064).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-import-warns-about-x-property-rbac-which-is-not-enforced
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\UnenforcedRbacDeclarations;
use PHPUnit\Framework\TestCase;

/**
 * The warning names each place and says reads are open when no authorization exists.
 */
final class UnenforcedRbacDeclarationsTest extends TestCase {

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-schema-without-the-keyword
	 */
	public function testASchemaWithoutTheKeywordGetsNoWarning(): void {
		self::assertNull((new UnenforcedRbacDeclarations())->warning(data: ['slug' => 'grade', 'properties' => ['score' => ['type' => 'number']]]));
	}//end testASchemaWithoutTheKeywordGetsNoWarning()

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-schema-with-only-x-property-rbac
	 */
	public function testEachPlaceIsNamedAndOpenReadsAreSaid(): void {
		$warning = (new UnenforcedRbacDeclarations())->warning(
			data: [
				'slug' => 'grade',
				'x-property-rbac' => ['read' => []],
				'properties' => ['score' => ['type' => 'number', 'x-property-rbac' => ['read' => []]], 'note' => 'not-an-array'],
			]
		);

		self::assertSame('property-rbac', $warning['family']);
		self::assertSame('grade', $warning['schema']);
		self::assertCount(2, $warning['messages']);
		self::assertStringContainsString('on the schema', $warning['messages'][0]);
		self::assertStringContainsString("on property 'score'", $warning['messages'][1]);
		self::assertStringContainsString('every signed-in user', $warning['messages'][0]);
	}//end testEachPlaceIsNamedAndOpenReadsAreSaid()

	public function testWithAnAuthorizationBlockReadsAreNotCalledOpen(): void {
		$warning = (new UnenforcedRbacDeclarations())->warning(data: ['slug' => 'grade', 'authorization' => ['read' => ['staff']], 'x-property-rbac' => []]);

		self::assertStringNotContainsString('every signed-in user', $warning['messages'][0]);
	}//end testWithAnAuthorizationBlockReadsAreNotCalledOpen()
}//end class
