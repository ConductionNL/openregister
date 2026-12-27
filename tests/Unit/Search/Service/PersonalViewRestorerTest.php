<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\PersonalViewRestorer;
use PHPUnit\Framework\TestCase;

/**
 * PersonalViewRestorer::restoreView: a restored view is stored private, for its owner,
 * with the name, description, default flag, query and presentation of the export.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
class PersonalViewRestorerTest extends TestCase {

	public function testItStoresAPrivateViewForTheOwnerWithTheExportsFields(): void {
		$stored = [];
		$views  = $this->createMock(ViewMapperInterface::class);
		$views->expects($this->once())->method('insert')->willReturnCallback(
			static function (View $view) use (&$stored): View {
				$stored[] = $view;
				return $view;
			}
		);

		(new PersonalViewRestorer(views: $views))->restoreView(
			name: 'Mijn open zaken',
			description: 'Alles wat op mij wacht',
			isDefault: true,
			query: ['registers' => ['3'], 'schemas' => ['9']],
			presentation: ['type' => 'table'],
			owner: 'carol'
		);

		$this->assertCount(1, $stored);
		$this->assertSame('Mijn open zaken', $stored[0]->getName());
		$this->assertSame('Alles wat op mij wacht', $stored[0]->getDescription());
		$this->assertSame('carol', $stored[0]->getOwner());
		$this->assertFalse($stored[0]->getIsPublic());
		$this->assertTrue($stored[0]->getIsDefault());
		$this->assertSame(['registers' => ['3'], 'schemas' => ['9']], $stored[0]->getQuery());
		$this->assertSame(['type' => 'table'], $stored[0]->getPresentation());
	}//end testItStoresAPrivateViewForTheOwnerWithTheExportsFields()

	public function testAViewWithoutDescriptionOrPresentationIsStoredWithNone(): void {
		$stored = [];
		$views  = $this->createMock(ViewMapperInterface::class);
		$views->method('insert')->willReturnCallback(
			static function (View $view) use (&$stored): View {
				$stored[] = $view;
				return $view;
			}
		);

		(new PersonalViewRestorer(views: $views))->restoreView(
			name: 'Leeg',
			description: null,
			isDefault: false,
			query: [],
			presentation: null,
			owner: 'dave'
		);

		$this->assertNull($stored[0]->getDescription());
		$this->assertFalse($stored[0]->getIsDefault());
		$this->assertNull($stored[0]->getPresentation());
	}//end testAViewWithoutDescriptionOrPresentationIsStoredWithNone()

	public function testAFailingMapperSurfacesToTheCaller(): void {
		$views = $this->createMock(ViewMapperInterface::class);
		$views->method('insert')->willThrowException(new \RuntimeException('Access denied'));

		$this->expectException(\RuntimeException::class);
		(new PersonalViewRestorer(views: $views))->restoreView(
			name: 'x',
			description: null,
			isDefault: false,
			query: [],
			presentation: null,
			owner: 'dave'
		);
	}//end testAFailingMapperSurfacesToTheCaller()
}//end class
