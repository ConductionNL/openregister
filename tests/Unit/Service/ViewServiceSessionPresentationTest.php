<?php

/**
 * A reader's switch of the open view's presentation, for one request only.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ViewService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The session presentation is validated like a save and never touches the stored view.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\PresentationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlertDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewEditApplier::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
final class ViewServiceSessionPresentationTest extends TestCase {

	/**
	 * The service over a `poststukken` schema with a date field, and a mapper that must not write.
	 *
	 * @return ViewService
	 */
	private function service(): ViewService {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$mapper->expects($this->never())->method('insert');

		$poststukken = new Schema();
		$poststukken->setProperties(
			[
				'onderwerp' => ['type' => 'string'],
				'status' => ['type' => 'string', 'enum' => ['nieuw', 'klaar']],
				'ontvangstdatum' => ['type' => 'string', 'format' => 'date'],
			]
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($poststukken);

		return new ViewService(viewMapper: $mapper, logger: $this->createMock(LoggerInterface::class), edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $mapper, viewAlerts: new \OCA\OpenRegister\Service\View\ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $schemas, objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess())));
	}//end service()

	/**
	 * A public table view the reader opened.
	 *
	 * @return View
	 */
	private function view(): View {
		$view = new View();
		$view->setName('Post');
		$view->setOwner('bob');
		$view->setIsPublic(true);
		$view->setQuery(['schemas' => ['poststukken']]);
		$view->setPresentation(['viewType' => 'table']);

		return $view;
	}//end view()

	/**
	 * A switch to a calendar answers a copy with the calendar; the view keeps its table.
	 *
	 * @return void
	 */
	public function testACalendarSwitchIsACopyAndTheViewStaysATable(): void {
		$view     = $this->view();
		$calendar = ['viewType' => 'calendar', 'calendar' => ['dateField' => 'ontvangstdatum']];

		$session = $this->service()->withSessionPresentation(view: $view, presentation: $calendar);

		$this->assertSame($calendar, $session->getPresentation());
		$this->assertSame(['viewType' => 'table'], $view->getPresentation());
		$this->assertNotSame($view, $session);
	}//end testACalendarSwitchIsACopyAndTheViewStaysATable()

	/**
	 * A board on a property the schema does not have is refused as a save would be.
	 *
	 * @return void
	 */
	public function testABoardOnAnUnknownFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('kanban.groupByField');

		$this->service()->withSessionPresentation(
			view: $this->view(),
			presentation: ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'nope']]
		);
	}//end testABoardOnAnUnknownFieldIsRefused()

	/**
	 * A board without a grouping field is refused.
	 *
	 * @return void
	 */
	public function testABoardWithoutAGroupingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		$this->service()->withSessionPresentation(view: $this->view(), presentation: ['viewType' => 'kanban']);
	}//end testABoardWithoutAGroupingIsRefused()
}//end class
