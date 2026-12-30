<?php

/**
 * ViewEditApplierTest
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewEditApplier;
use OCA\OpenRegister\Search\Service\ViewPresentationRules;
use OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Checks an edit and writes it onto a view entity.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewEditApplier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
final class ViewEditApplierTest extends TestCase {

	/**
	 * The owner's views.
	 *
	 * @var ViewMapperInterface&MockObject
	 */
	private ViewMapperInterface $views;

	/**
	 * Reads a declared alert into its stored form.
	 *
	 * @var ViewAlertsInterface&MockObject
	 */
	private ViewAlertsInterface $alerts;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->views  = $this->createMock(ViewMapperInterface::class);
		$this->alerts = $this->createMock(ViewAlertsInterface::class);
	}//end setUp()

	/**
	 * The applier over the mocks.
	 *
	 * @return ViewEditApplier
	 */
	private function applier(): ViewEditApplier {
		return new ViewEditApplier(
			viewMapper: $this->views,
			viewAlerts: $this->alerts,
			presentationRules: new ViewPresentationRules(
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				objectAccess: new HierarchyOnlyAccess()
			)
		);
	}//end applier()

	/**
	 * A stored view of an owner.
	 *
	 * @param string $owner     The owner.
	 * @param bool   $isDefault Whether it is the owner's default.
	 *
	 * @return View
	 */
	private static function stored(string $owner, bool $isDefault): View {
		$view = new View();
		$view->setName('Old');
		$view->setDescription('old');
		$view->setOwner($owner);
		$view->setIsPublic(false);
		$view->setIsDefault($isDefault);
		$view->setQuery(['schemas' => ['old']]);
		$view->setPresentation(['viewType' => 'table']);
		$view->setSharedWith(['team']);
		$view->setFavoredBy(['bob']);
		return $view;
	}//end stored()

	/**
	 * A new view carries the definition and audience, nobody favours it, and no default is cleared.
	 *
	 * @return void
	 */
	public function testAFreshViewCarriesTheEdit(): void {
		$this->views->expects($this->never())->method('findAll');

		$view = $this->applier()->fresh(
			edit: new ViewEdit(
				definition: new ViewDefinition('Open', 'open cases', ['schemas' => ['cases']], ['viewType' => 'table']),
				audience: new ViewAudience('alice', true, false, ['team' => 'team'])
			)
		);

		$this->assertSame('Open', $view->getName());
		$this->assertSame('open cases', $view->getDescription());
		$this->assertSame('alice', $view->getOwner());
		$this->assertTrue($view->getIsPublic());
		$this->assertFalse($view->getIsDefault());
		$this->assertSame(['schemas' => ['cases']], $view->getQuery());
		$this->assertSame(['viewType' => 'table'], $view->getPresentation());
		$this->assertSame([], $view->getFavoredBy());
		$this->assertSame(['team'], $view->getSharedWith());
	}//end testAFreshViewCarriesTheEdit()

	/**
	 * A new default view takes the flag from the owner's earlier default, and only from the owner's own views.
	 *
	 * @return void
	 */
	public function testANewDefaultClearsTheOwnersOldDefault(): void {
		$old   = self::stored('alice', true);
		$other = self::stored('bob', true);
		$this->views->method('findAll')->with('alice')->willReturn([$old, $other]);
		$this->views->expects($this->once())->method('update')->with($old);

		$view = $this->applier()->fresh(
			edit: new ViewEdit(definition: new ViewDefinition('New', '', []), audience: new ViewAudience('alice', false, true))
		);

		$this->assertTrue($view->getIsDefault());
		$this->assertFalse($old->getIsDefault());
		$this->assertTrue($other->getIsDefault());
	}//end testANewDefaultClearsTheOwnersOldDefault()

	/**
	 * A revision without presentation, shares or favourites keeps the stored ones; the rest is written.
	 *
	 * @return void
	 */
	public function testARevisionKeepsWhatItDoesNotMention(): void {
		$view = self::stored('alice', false);

		$revised = $this->applier()->revise(
			view: $view,
			edit: new ViewEdit(definition: new ViewDefinition('New', 'new', ['schemas' => ['new']]), audience: new ViewAudience('alice', true, false))
		);

		$this->assertSame($view, $revised);
		$this->assertSame('New', $view->getName());
		$this->assertSame('new', $view->getDescription());
		$this->assertSame(['schemas' => ['new']], $view->getQuery());
		$this->assertTrue($view->getIsPublic());
		$this->assertSame(['viewType' => 'table'], $view->getPresentation());
		$this->assertSame(['team'], $view->getSharedWith());
		$this->assertSame(['bob'], $view->getFavoredBy());
	}//end testARevisionKeepsWhatItDoesNotMention()

	/**
	 * A revision writes the presentation, shares and favourites it carries.
	 *
	 * @return void
	 */
	public function testARevisionWritesWhatItCarries(): void {
		$view = self::stored('alice', false);

		$this->applier()->revise(
			view: $view,
			edit: new ViewEdit(
				definition: new ViewDefinition('New', '', [], ['viewType' => 'kanban']),
				audience: new ViewAudience('alice', false, false, ['x' => 'ops']),
				favoredBy: ['carol']
			)
		);

		$this->assertSame(['viewType' => 'kanban'], $view->getPresentation());
		$this->assertSame(['ops'], $view->getSharedWith());
		$this->assertSame(['carol'], $view->getFavoredBy());
	}//end testARevisionWritesWhatItCarries()

	/**
	 * Only a view that becomes the default clears the owner's other defaults; one that already is does not.
	 *
	 * @return void
	 */
	public function testOnlyAViewThatBecomesTheDefaultClearsTheOthers(): void {
		$this->views->expects($this->once())->method('findAll')->with('alice')->willReturn([]);
		$edit = new ViewEdit(definition: new ViewDefinition('V', '', []), audience: new ViewAudience('alice', false, true));

		$this->applier()->revise(view: self::stored('alice', true), edit: $edit);
		$this->applier()->revise(view: self::stored('alice', false), edit: $edit);
	}//end testOnlyAViewThatBecomesTheDefaultClearsTheOthers()

	/**
	 * A changed alert is stored canonically and its state restarts; an unchanged one keeps its state.
	 *
	 * @return void
	 */
	public function testAnAlertRestartsOnlyWhenItChanges(): void {
		$this->alerts->method('canonical')->willReturn(['threshold' => 5]);
		$edit = new ViewEdit(definition: new ViewDefinition('V', '', []), audience: new ViewAudience('alice'), alert: ['threshold' => '5']);

		$changed = self::stored('alice', false);
		$changed->setAlert(['threshold' => 3]);
		$changed->setAlertState(['above' => true]);
		$this->applier()->revise(view: $changed, edit: $edit);
		$this->assertSame(['threshold' => 5], $changed->getAlert());
		$this->assertNull($changed->getAlertState());

		$same = self::stored('alice', false);
		$same->setAlert(['threshold' => 5]);
		$same->setAlertState(['above' => true]);
		$this->applier()->revise(view: $same, edit: $edit);
		$this->assertSame(['above' => true], $same->getAlertState());
	}//end testAnAlertRestartsOnlyWhenItChanges()

	/**
	 * An edit without an alert leaves the stored alert alone.
	 *
	 * @return void
	 */
	public function testNoAlertLeavesTheStoredOne(): void {
		$this->alerts->expects($this->never())->method('canonical');
		$view = self::stored('alice', false);
		$view->setAlert(['threshold' => 3]);

		$this->applier()->revise(view: $view, edit: new ViewEdit(definition: new ViewDefinition('V', '', []), audience: new ViewAudience('alice')));

		$this->assertSame(['threshold' => 3], $view->getAlert());
	}//end testNoAlertLeavesTheStoredOne()

	/**
	 * A presentation that cannot render is refused by the check.
	 *
	 * @return void
	 */
	public function testTheCheckRefusesAnUnknownPresentation(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown presentation viewType: mosaic');

		$this->applier()->check(
			edit: new ViewEdit(definition: new ViewDefinition('V', '', [], ['viewType' => 'mosaic']), audience: new ViewAudience('alice'))
		);
	}//end testTheCheckRefusesAnUnknownPresentation()

	/**
	 * A session copy carries the presentation and leaves the stored view as it was.
	 *
	 * @return void
	 */
	public function testASessionCopyLeavesTheStoredViewAlone(): void {
		$view = self::stored('alice', false);

		$copy = $this->applier()->sessionCopy(view: $view, presentation: ['viewType' => 'table', 'columns' => ['a']]);

		$this->assertNotSame($view, $copy);
		$this->assertSame(['viewType' => 'table', 'columns' => ['a']], $copy->getPresentation());
		$this->assertSame(['viewType' => 'table'], $view->getPresentation());
	}//end testASessionCopyLeavesTheStoredViewAlone()
}//end class
