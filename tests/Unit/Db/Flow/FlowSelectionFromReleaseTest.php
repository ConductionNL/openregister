<?php

/**
 * FlowSelectionFromReleaseTest: the selection and page of a flow listing called the way main or the release called it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Flow;

use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\Flow\FlowViewer;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\TestCase;

/**
 * Covers FlowSelection::fromRelease() and FlowViewer::groupsWithEveryone().
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowSelectionFromReleaseTest extends TestCase {

	/**
	 * Main's objects come back as they are when no released argument is given.
	 *
	 * @return void
	 */
	public function testMainsObjectsAreKept(): void {
		$selection = new FlowSelection(app: 'hermiq', sharedOnly: true);
		$query     = new ListQuery(limit: 20, offset: 40);

		$page = FlowSelection::fromRelease(mainSlots: [$selection, $query], released: []);

		$this->assertSame($selection, $page['selection']);
		$this->assertSame($query, $page['query']);
	}//end testMainsObjectsAreKept()

	/**
	 * The release's positional strings and separate filters become a selection and a page.
	 *
	 * @return void
	 */
	public function testTheReleasesPositionalArgumentsBecomeASelectionAndAPage(): void {
		$page = FlowSelection::fromRelease(mainSlots: ['hermiq', 'my-app'], released: ['org-1', true, 10, 30]);

		$this->assertSame('hermiq', $page['selection']->app);
		$this->assertSame('my-app', $page['selection']->applicationSlug);
		$this->assertSame('org-1', $page['selection']->organisation);
		$this->assertTrue($page['selection']->enabled);
		$this->assertSame(10, $page['query']->limit);
		$this->assertSame(30, $page['query']->offset);
	}//end testTheReleasesPositionalArgumentsBecomeASelectionAndAPage()

	/**
	 * A released filter given by name replaces main's selection, and main's page stays.
	 *
	 * @return void
	 */
	public function testANamedReleasedFilterReplacesMainsSelection(): void {
		$query = new ListQuery(limit: 5, offset: 0);

		$page = FlowSelection::fromRelease(mainSlots: [new FlowSelection(app: 'ignored'), $query], released: ['organisation' => 'org-2']);

		$this->assertNull($page['selection']->app);
		$this->assertSame('org-2', $page['selection']->organisation);
		$this->assertSame($query, $page['query']);
	}//end testANamedReleasedFilterReplacesMainsSelection()

	/**
	 * Nothing given at all lists everything, a hundred at a time from the start.
	 *
	 * @return void
	 */
	public function testNothingGivenListsEverythingFromTheStart(): void {
		$page = FlowSelection::fromRelease(mainSlots: [null, null], released: []);

		$this->assertSame([], $page['selection']->columnValues());
		$this->assertNull($page['selection']->enabled);
		$this->assertSame(100, $page['query']->limit);
		$this->assertSame(0, $page['query']->offset);
	}//end testNothingGivenListsEverythingFromTheStart()

	/**
	 * A released argument the release did not take is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownReleasedArgumentIsRefused(): void {
		$this->expectException(\Error::class);

		FlowSelection::fromRelease(mainSlots: [null, null], released: ['colour' => 'blue']);
	}//end testAnUnknownReleasedArgumentIsRefused()

	/**
	 * A viewer's groups come with everyone added, each once and without blanks.
	 *
	 * @return void
	 */
	public function testAViewersGroupsComeWithEveryone(): void {
		$viewer = new FlowViewer(uid: 'alice', groupIds: ['finance', '', 'finance'], seesUnowned: false);

		$this->assertSame(['finance', 'authenticated'], $viewer->groupsWithEveryone());
		$this->assertSame(['authenticated'], (new FlowViewer(uid: 'bob', groupIds: [], seesUnowned: false))->groupsWithEveryone());
	}//end testAViewersGroupsComeWithEveryone()

	/**
	 * FlowMapper's released-argument list is the selection's own.
	 *
	 * @return void
	 */
	public function testTheMappersReleasedListIsTheSelections(): void {
		$this->assertSame(FlowSelection::RELEASED_DEFAULTS, \OCA\OpenRegister\Db\FlowMapper::FIND_ALL_FLOWS_RELEASED);
		$this->assertSame(['organisation', 'enabled', 'limit', 'offset', 'app', 'applicationSlug'], array_keys(FlowSelection::RELEASED_DEFAULTS));
	}//end testTheMappersReleasedListIsTheSelections()
}//end class
