<?php

/**
 * SavedViews reads through the view service and hands out values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\SavedView;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\SavedViews;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The listing is ViewService::findAll(), the lookup ViewService::findById(), each view as a SavedView.
 */
final class SavedViewsTest extends TestCase {

	/**
	 * A view entity.
	 *
	 * @param int        $id           The id.
	 * @param string     $name         The name.
	 * @param array|null $presentation The presentation.
	 *
	 * @return View
	 */
	private function view(int $id, string $name, ?array $presentation): View {
		$view = new View();
		$view->setId($id);
		$view->setUuid('uuid-' . $id);
		$view->setName($name);
		$view->setPresentation($presentation);

		return $view;
	}//end view()

	/**
	 * The listing keeps the store's order and carries id, uuid, name and presentation.
	 *
	 * @return void
	 */
	public function testOwnedByListsTheViewsOfTheOwnerAsValues(): void {
		$service = $this->createMock(ViewService::class);
		$service->expects($this->once())->method('findAll')->with('alice')->willReturn(
			[
				$this->view(id: 7, name: 'Agenda', presentation: ['viewType' => 'calendar']),
				$this->view(id: 3, name: 'List', presentation: null),
			]
		);

		$saved = (new SavedViews(views: $service))->ownedBy(userId: 'alice');

		$this->assertEquals(
			[
				new SavedView(id: 7, uuid: 'uuid-7', name: 'Agenda', presentation: ['viewType' => 'calendar']),
				new SavedView(id: 3, uuid: 'uuid-3', name: 'List', presentation: null),
			],
			$saved
		);
	}//end testOwnedByListsTheViewsOfTheOwnerAsValues()

	/**
	 * The lookup reads by id through findById() and returns the value.
	 *
	 * @return void
	 */
	public function testFindReadsTheViewById(): void {
		$service = $this->createMock(ViewService::class);
		$service->expects($this->once())->method('findById')->with('12')->willReturn($this->view(id: 12, name: 'Mine', presentation: []));

		$saved = (new SavedViews(views: $service))->find(viewId: '12');

		$this->assertSame(12, $saved->id);
		$this->assertSame('uuid-12', $saved->uuid);
		$this->assertSame('Mine', $saved->name);
		$this->assertSame([], $saved->presentation);
	}//end testFindReadsTheViewById()

	/**
	 * A view that does not resolve fails as the store fails.
	 *
	 * @return void
	 */
	public function testFindPassesTheStoreFailureOn(): void {
		$service = $this->createMock(ViewService::class);
		$service->method('findById')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(DoesNotExistException::class);
		(new SavedViews(views: $service))->find(viewId: 'missing');
	}//end testFindPassesTheStoreFailureOn()
}//end class
