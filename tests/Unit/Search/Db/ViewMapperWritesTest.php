<?php

/**
 * ViewMapperWritesTest
 *
 * ViewMapper::insert, ::update and ::delete called directly over a recording
 * query builder. pcov over every test naming lib/Search showed no test
 * executed them: the view services' tests mock the mapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use Exception;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Event\ViewCreatedEvent;
use OCA\OpenRegister\Event\ViewDeletedEvent;
use OCA\OpenRegister\Event\ViewUpdatedEvent;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Search\Db\ViewMapperAccess;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A view write stamps, scopes and announces itself, and refuses another organisation's view.
 */
class ViewMapperWritesTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * Events dispatched.
	 *
	 * @var array<int, object>
	 */
	private array $events = [];

	/**
	 * The mapper for a system caller (no session user) whose default organisation is org-a.
	 *
	 * @return ViewMapper
	 */
	private function mapper(): ViewMapper {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('getDefaultOrganisationFromConfig')->willReturn('org-a');
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->events[] = $event;
			}
		);

		return new ViewMapper(
			$db,
			new ViewMapperAccess(
				new MapperTenancy($db, $organisations, $this->createMock(IUserSession::class), $this->createMock(IGroupManager::class)),
				$this->createMock(IAppConfig::class)
			),
			$dispatcher
		);
	}//end mapper()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * A new view gets a uuid, both timestamps and the caller's organisation, is inserted and announced.
	 *
	 * @return void
	 */
	public function testInsertStampsScopesAndAnnounces(): void {
		$mapper = $this->mapper();
		$view = new View();
		$view->setName('Open zaken');

		$saved = $mapper->insert($view);

		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $saved->getUuid());
		$this->assertNotNull($saved->getCreated());
		$this->assertNotNull($saved->getUpdated());
		$this->assertSame('org-a', $saved->getOrganisation());
		$this->assertStringContainsString('insert(openregister_view', $this->log());
		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(ViewCreatedEvent::class, $this->events[0]);
		$this->assertSame($saved, $this->events[0]->getView());
	}//end testInsertStampsScopesAndAnnounces()

	/**
	 * A view that already has a uuid keeps it.
	 *
	 * @return void
	 */
	public function testInsertKeepsAGivenUuid(): void {
		$view = new View();
		$view->setUuid('11111111-2222-3333-4444-555555555555');

		$this->assertSame('11111111-2222-3333-4444-555555555555', $this->mapper()->insert($view)->getUuid());
	}//end testInsertKeepsAGivenUuid()

	/**
	 * An update reads the stored view first, stamps updated, writes, and announces old and new.
	 *
	 * @return void
	 */
	public function testUpdateAnnouncesOldAndNew(): void {
		$mapper = $this->mapper();
		$this->queuedRows = [[['id' => 5, 'uuid' => 'v-5', 'name' => 'Oud', 'organisation' => 'org-a']]];
		$view = new View();
		$view->setId(5);
		$view->setOrganisation('org-a');
		$view->setName('Nieuw');

		$saved = $mapper->update($view);

		$this->assertNotNull($saved->getUpdated());
		$log = $this->log();
		$this->assertStringContainsString('executeQuery()', $log);
		$this->assertStringContainsString('update(openregister_view', $log);
		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(ViewUpdatedEvent::class, $this->events[0]);
		$this->assertSame('Nieuw', $this->events[0]->getNewView()->getName());
		$this->assertSame('Oud', $this->events[0]->getOldView()->getName());
	}//end testUpdateAnnouncesOldAndNew()

	/**
	 * Updating another organisation's view is refused before anything is read or written.
	 *
	 * @return void
	 */
	public function testUpdateOfAnotherOrganisationsViewIsRefused(): void {
		$mapper = $this->mapper();
		$view = new View();
		$view->setId(5);
		$view->setOrganisation('org-b');

		try {
			$mapper->update($view);
			$this->fail('another organisation\'s view was updated');
		} catch (Exception $e) {
			$this->assertSame(403, $e->getCode());
		}

		$this->assertSame('', $this->log());
		$this->assertSame([], $this->events);
	}//end testUpdateOfAnotherOrganisationsViewIsRefused()

	/**
	 * A delete removes the view and announces it.
	 *
	 * @return void
	 */
	public function testDeleteRemovesAndAnnounces(): void {
		$mapper = $this->mapper();
		$view = new View();
		$view->setId(7);
		$view->setOrganisation('org-a');

		$mapper->delete($view);

		$log = $this->log();
		$this->assertStringContainsString('delete(openregister_view', $log);
		$this->assertStringContainsString('executeStatement()', $log);
		$this->assertCount(1, $this->events);
		$this->assertInstanceOf(ViewDeletedEvent::class, $this->events[0]);
		$this->assertSame($view, $this->events[0]->getView());
	}//end testDeleteRemovesAndAnnounces()

	/**
	 * Deleting another organisation's view is refused and nothing is deleted.
	 *
	 * @return void
	 */
	public function testDeleteOfAnotherOrganisationsViewIsRefused(): void {
		$mapper = $this->mapper();
		$view = new View();
		$view->setId(7);
		$view->setOrganisation('org-b');

		try {
			$mapper->delete($view);
			$this->fail('another organisation\'s view was deleted');
		} catch (Exception $e) {
			$this->assertSame(403, $e->getCode());
		}

		$this->assertStringNotContainsString('delete(', $this->log());
		$this->assertSame([], $this->events);
	}//end testDeleteOfAnotherOrganisationsViewIsRefused()
}//end class
