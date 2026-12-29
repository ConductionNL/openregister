<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\PrivateViewCreator;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use PHPUnit\Framework\TestCase;

/**
 * PrivateViewCreator::createPrivateView called directly: one private view for its owner,
 * the stored view's id handed back.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class PrivateViewCreatorDirectTest extends TestCase {

	public function testItSavesAPrivateViewForTheOwnerAndReturnsItsId(): void {
		$edits = [];
		$views = $this->createMock(ViewService::class);
		$views->expects($this->once())->method('create')->willReturnCallback(
			static function (ViewEdit $edit) use (&$edits): View {
				$edits[] = $edit;
				$view    = new View();
				$view->setId(77);
				return $view;
			}
		);

		$id = (new PrivateViewCreator(views: $views))->createPrivateView(
			view: ['name' => 'Open taken', 'description' => 'Wat nog moet', 'query' => ['registers' => [3], 'schemas' => [11]]],
			owner: 'sanne'
		);

		$this->assertSame(77, $id);
		$edit = $edits[0];
		$this->assertSame('Open taken', $edit->definition->name);
		$this->assertSame('Wat nog moet', $edit->definition->description);
		$this->assertSame(['registers' => [3], 'schemas' => [11]], $edit->definition->query);
		$this->assertNull($edit->definition->presentation);
		$this->assertSame('sanne', $edit->audience->owner);
		$this->assertFalse($edit->audience->isPublic);
		$this->assertFalse($edit->audience->isDefault);
		$this->assertNull($edit->audience->sharedWith);
		$this->assertNull($edit->favoredBy);
		$this->assertNull($edit->alert);
	}//end testItSavesAPrivateViewForTheOwnerAndReturnsItsId()

	public function testAStoredViewWithoutAnIdComesBackAsZero(): void {
		$views = $this->createMock(ViewService::class);
		$views->method('create')->willReturn(new View());

		$this->assertSame(0, (new PrivateViewCreator(views: $views))->createPrivateView(view: ['name' => 'x', 'description' => '', 'query' => []], owner: 'bob'));
	}//end testAStoredViewWithoutAnIdComesBackAsZero()
}//end class
