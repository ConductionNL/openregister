<?php

/**
 * ViewService Unit Test
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Search\Service\ViewEdit;

/**
 * Unit tests for ViewService.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 */
class ViewServiceTest extends TestCase {

	/**
	 * The view service under test.
	 *
	 * @var ViewService
	 */
	private ViewService $service;

	/**
	 * Mock view mapper.
	 *
	 * @var ViewMapper&MockObject
	 */
	private ViewMapper&MockObject $viewMapper;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock schema mapper (used for presentation field validation).
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->viewMapper = $this->createMock(ViewMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);

		$this->service = new ViewService(viewMapper: $this->viewMapper, logger: $this->logger, edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $this->viewMapper, viewAlerts: new \OCA\OpenRegister\Service\View\ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $this->schemaMapper, objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess())));
	}//end setUp()

	/**
	 * Build a Schema entity with the given properties (for presentation validation tests).
	 *
	 * @param array<string, mixed> $properties The schema's JSON-schema properties
	 *
	 * @return Schema The configured schema entity
	 */
	private function createSchema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}//end createSchema()

	/**
	 * Create a test View entity with the given properties.
	 *
	 * Entity setters use magic __call() and do NOT support named parameters —
	 * always use positional arguments when calling setters on Entity instances.
	 *
	 * @param int $id The view ID to inject via reflection
	 * @param string $owner The owner user ID
	 * @param bool $isPublic Whether the view is public
	 * @param bool $isDefault Whether the view is the user's default
	 *
	 * @return View The configured view entity
	 */
	private function createView(int $id, string $owner, bool $isPublic = false, bool $isDefault = false): View {
		$view = new View();
		// Use reflection to set the id since Entity IDs can't be set via setter.
		$ref = new ReflectionClass($view);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($view, $id);

		// Entity setters go through __call() magic — positional args ONLY.
		$view->setName('Test View');
		$view->setDescription('A test view');
		$view->setOwner($owner);
		$view->setIsPublic($isPublic);
		$view->setIsDefault($isDefault);
		$view->setQuery([]);
		$view->setFavoredBy([]);

		return $view;
	}//end createView()

	// ── find ──

	/**
	 * Test that find() returns the view when the requester is the owner.
	 *
	 * @return void
	 */
	public function testFindReturnsOwnedView(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$this->viewMapper->method('find')->willReturn($view);

		$result = $this->service->find(id: 1, owner: 'user1');
		$this->assertSame($view, $result);
	}//end testFindReturnsOwnedView()

	/**
	 * Test that find() returns a public view even when the requester is not the owner.
	 *
	 * @return void
	 */
	public function testFindReturnsPublicViewForOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: true);
		$this->viewMapper->method('find')->willReturn($view);

		$result = $this->service->find(id: 1, owner: 'user2');
		$this->assertSame($view, $result);
	}//end testFindReturnsPublicViewForOtherUser()

	/**
	 * Test that find() throws when a non-owner requests a private view.
	 *
	 * @return void
	 */
	public function testFindThrowsForPrivateViewOfOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false);
		$this->viewMapper->method('find')->willReturn($view);

		$this->expectException(DoesNotExistException::class);

		$this->service->find(id: 1, owner: 'user2');
	}//end testFindThrowsForPrivateViewOfOtherUser()

	// ── findAll ──

	/**
	 * Test that findAll() delegates to the mapper.
	 *
	 * @return void
	 */
	public function testFindAllDelegatesToMapper(): void {
		$views = [$this->createView(id: 1, owner: 'user1'), $this->createView(id: 2, owner: 'user1')];
		$this->viewMapper->method('findAll')->willReturn($views);

		$result = $this->service->findAll(owner: 'user1');
		$this->assertCount(2, $result);
	}//end testFindAllDelegatesToMapper()

	// ── create ──

	/**
	 * Test that create() returns the inserted view entity.
	 *
	 * @return void
	 */
	public function testCreateReturnsInsertedView(): void {
		$this->viewMapper->method('insert')->willReturnCallback(
			function (View $view) {
				$ref = new ReflectionClass($view);
				$prop = $ref->getProperty('id');
				$prop->setAccessible(true);
				$prop->setValue($view, 1);
				return $view;
			}
		);

		$result = $this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'My View',
					description: 'Description',
					query: []
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);

		$this->assertInstanceOf(View::class, $result);
		$this->assertSame('My View', $result->getName());
		$this->assertSame('user1', $result->getOwner());
	}//end testCreateReturnsInsertedView()

	/**
	 * Regression test for #1947: ViewMapper::insert() MUST stamp the active
	 * organisation UUID onto created views so that subsequent findAll() /
	 * find() calls (which apply applyOrganisationScope) can locate them.
	 *
	 * At the service layer the mapper is mocked, so we simulate what
	 * ViewMapper::insert → setOrganisationOnCreate() does: it sets the
	 * organisation on the entity before persisting. The service MUST return
	 * whatever the mapper returns — i.e. the organisation value set by the
	 * mapper must survive back to the caller.
	 *
	 * Root cause: ViewMapper was missing OrganisationMapper + IAppConfig
	 * injections, so MultiTenancyTrait::setOrganisationOnCreate() silently
	 * skipped the org-stamp on every insert. Views were stored with NULL
	 * organisation and then invisible to applyOrganisationScope queries.
	 *
	 * @return void
	 */
	public function testCreatePreservesOrganisationSetByMapper(): void {
		$expectedOrg = 'org-uuid-from-session';

		$this->viewMapper->method('insert')->willReturnCallback(
			// Entity setters go through __call() magic — positional args ONLY.
			function (View $view) use ($expectedOrg) {
				// Simulate ViewMapper::insert → setOrganisationOnCreate() stamping the org.
				$view->setOrganisation($expectedOrg);
				$ref = new ReflectionClass($view);
				$prop = $ref->getProperty('id');
				$prop->setAccessible(true);
				$prop->setValue($view, 42);
				return $view;
			}
		);

		$result = $this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Org View',
					description: 'Desc',
					query: []
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);

		$this->assertInstanceOf(View::class, $result);
		$this->assertSame(
			$expectedOrg,
			$result->getOrganisation(),
			'ViewService::create() must return the view with the organisation set by ViewMapper::insert() — '
				. 'failing this means views will be invisible on reload (organisation-filter returns them as null/missing). '
				. 'Root cause fix: ViewMapper must inject OrganisationMapper + IAppConfig so setOrganisationOnCreate() works.'
		);
	}//end testCreatePreservesOrganisationSetByMapper()

	/**
	 * Test that create() clears the existing default view when isDefault=true.
	 *
	 * @return void
	 */
	public function testCreateClearsDefaultWhenSettingDefault(): void {
		// Existing default view.
		$existingDefault = $this->createView(id: 1, owner: 'user1', isPublic: false, isDefault: true);
		$this->viewMapper->method('findAll')->willReturn([$existingDefault]);
		$this->viewMapper->expects($this->atLeastOnce())->method('update');
		$this->viewMapper->method('insert')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'New Default',
					description: 'Desc',
					query: []
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: true
				)
			)
		);
	}//end testCreateClearsDefaultWhenSettingDefault()

	/**
	 * Test that create() throws and logs when the mapper throws an exception.
	 *
	 * @return void
	 */
	public function testCreateThrowsAndLogsOnFailure(): void {
		$this->viewMapper->method('insert')
			->willThrowException(new Exception('DB error'));
		$this->logger->expects($this->once())->method('error');

		$this->expectException(Exception::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'View',
					description: 'Desc',
					query: []
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateThrowsAndLogsOnFailure()

	// ── update ──

	/**
	 * Test that update() returns the updated view entity.
	 *
	 * @return void
	 */
	public function testUpdateReturnsUpdatedView(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->method('update')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$result = $this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(name: 'Updated', description: 'Desc', query: ['key' => 'val']),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: false)
			)
		);

		$this->assertSame('Updated', $result->getName());
	}//end testUpdateReturnsUpdatedView()

	/**
	 * Test that update() correctly sets the favoredBy array.
	 *
	 * @return void
	 */
	public function testUpdateWithFavoredBy(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->method('update')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$result = $this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(name: 'View', description: 'Desc', query: []),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: false),
				favoredBy: ['user1', 'user2']
			)
		);

		$this->assertSame(['user1', 'user2'], $result->getFavoredBy());
	}//end testUpdateWithFavoredBy()

	/**
	 * Test that update() clears the existing default when switching to default.
	 *
	 * @return void
	 */
	public function testUpdateClearsDefaultWhenSwitchingToDefault(): void {
		$existingDefault = $this->createView(id: 2, owner: 'user1', isPublic: false, isDefault: true);
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false, isDefault: false);

		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->method('findAll')->willReturn([$existingDefault, $view]);

		$updatedViews = [];
		$this->viewMapper->method('update')->willReturnCallback(
			function (View $v) use (&$updatedViews) {
				$updatedViews[] = $v;
				return $v;
			}
		);

		$result = $this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(name: 'View', description: 'Desc', query: []),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: true)
			)
		);

		// The existing default should have been cleared (updated to isDefault=false).
		$this->assertTrue($result->getIsDefault());
		$this->assertGreaterThanOrEqual(2, count($updatedViews));
	}//end testUpdateClearsDefaultWhenSwitchingToDefault()

	/**
	 * Test that update() throws when the requester is not the owner of a private view.
	 *
	 * @return void
	 */
	public function testUpdateThrowsForPrivateViewOfOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false);
		$this->viewMapper->method('find')->willReturn($view);

		$this->expectException(DoesNotExistException::class);

		$this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(name: 'View', description: 'Desc', query: []),
				audience: new ViewAudience(owner: 'user2', isPublic: false, isDefault: false)
			)
		);
	}//end testUpdateThrowsForPrivateViewOfOtherUser()

	// ── delete ──

	/**
	 * Test that delete() removes the view via the mapper.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-delete-is-access-controlled
	 */
	public function testDeleteRemovesView(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->expects($this->once())->method('delete');

		$this->service->delete(id: 1, reach: new ViewerReach(userId: 'user1', groups: [], isAdmin: false));
	}//end testDeleteRemovesView()

	/**
	 * Test that delete() throws when the requester is not the owner of a private view.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-delete-is-access-controlled
	 */
	public function testDeleteThrowsForPrivateViewOfOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false);
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->expects($this->never())->method('delete');

		$this->expectException(DoesNotExistException::class);

		$this->service->delete(id: 1, reach: new ViewerReach(userId: 'user2', groups: [], isAdmin: false));
	}//end testDeleteThrowsForPrivateViewOfOtherUser()

	/**
	 * Test that delete() refuses a public view of another owner before deleting it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-saved-view-delete-owner-only/tasks.md#task-1
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-delete-is-access-controlled
	 */
	public function testDeleteThrowsForPublicViewOfOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: true);
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->expects($this->never())->method('delete');

		$this->expectException(DoesNotExistException::class);

		$this->service->delete(id: 1, reach: new ViewerReach(userId: 'user2', groups: [], isAdmin: false));
	}//end testDeleteThrowsForPublicViewOfOtherUser()

	/**
	 * Test that a member of a group the view is shared with in write mode cannot delete it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function testDeleteThrowsForWriteMemberOfSharedView(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false);
		$view->setSharedWith([['group' => 'desk', 'mode' => 'write']]);
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->expects($this->never())->method('delete');

		$this->expectException(DoesNotExistException::class);

		$this->service->delete(id: 1, reach: new ViewerReach(userId: 'user2', groups: ['desk'], isAdmin: false));
	}//end testDeleteThrowsForWriteMemberOfSharedView()

	/**
	 * Test that an administrator deletes a view of another owner.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-saved-view-delete-owner-only/tasks.md#task-1
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-delete-is-access-controlled
	 */
	public function testDeleteByAdministratorRemovesViewOfOtherUser(): void {
		$view = $this->createView(id: 1, owner: 'user1', isPublic: false);
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->expects($this->once())->method('delete');

		$this->service->delete(id: 1, reach: new ViewerReach(userId: 'admin', groups: [], isAdmin: true));
	}//end testDeleteByAdministratorRemovesViewOfOtherUser()

	/**
	 * Test that delete() throws and logs when the mapper throws an exception.
	 *
	 * @return void
	 */
	public function testDeleteThrowsAndLogsOnFailure(): void {
		$this->viewMapper->method('find')
			->willThrowException(new Exception('Not found'));
		$this->logger->expects($this->once())->method('error');

		$this->expectException(Exception::class);

		$this->service->delete(id: 999, reach: new ViewerReach(userId: 'user1', groups: [], isAdmin: false));
	}//end testDeleteThrowsAndLogsOnFailure()

	// ── presentation config (REQ-VIEW-PRES-01) ──

	/**
	 * Test that create() persists a valid kanban presentation and returns it.
	 *
	 * @return void
	 */
	public function testCreatePersistsValidKanbanPresentation(): void {
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['status' => ['type' => 'string', 'enum' => ['todo', 'doing', 'done']]])
		);
		$this->viewMapper->method('insert')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$presentation = ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']];

		$result = $this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Kanban View',
					description: 'Desc',
					query: ['schemas' => ['status-schema']],
					presentation: $presentation
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);

		$this->assertSame($presentation, $result->getPresentation());
	}//end testCreatePersistsValidKanbanPresentation()

	/**
	 * Test that create() rejects a kanban presentation whose groupByField is
	 * not a property of the view's schema.
	 *
	 * @return void
	 */
	public function testCreateRejectsKanbanGroupByFieldNotOnSchema(): void {
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['title' => ['type' => 'string']])
		);
		$this->viewMapper->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Kanban View',
					description: 'Desc',
					query: ['schemas' => ['some-schema']],
					presentation: ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']]
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateRejectsKanbanGroupByFieldNotOnSchema()

	/**
	 * Test that create() rejects a calendar presentation whose dateField is
	 * not a property of the view's schema.
	 *
	 * @return void
	 */
	public function testCreateRejectsCalendarDateFieldNotOnSchema(): void {
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['title' => ['type' => 'string']])
		);
		$this->viewMapper->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Calendar View',
					description: 'Desc',
					query: ['schemas' => ['some-schema']],
					presentation: ['viewType' => 'calendar', 'calendar' => ['dateField' => 'dueDate']]
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateRejectsCalendarDateFieldNotOnSchema()

	/**
	 * Test that create() accepts a valid calendar presentation with an endDateField.
	 *
	 * @return void
	 */
	public function testCreatePersistsValidCalendarPresentationWithEndDateField(): void {
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(
				[
					'startDate' => ['type' => 'string', 'format' => 'date'],
					'endDate' => ['type' => 'string', 'format' => 'date'],
				]
			)
		);
		$this->viewMapper->method('insert')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$presentation = [
			'viewType' => 'calendar',
			'calendar' => ['dateField' => 'startDate', 'endDateField' => 'endDate'],
		];

		$result = $this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Calendar View',
					description: 'Desc',
					query: ['schemas' => ['event-schema']],
					presentation: $presentation
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);

		$this->assertSame($presentation, $result->getPresentation());
	}//end testCreatePersistsValidCalendarPresentationWithEndDateField()

	/**
	 * Test that create() rejects a calendar presentation whose configured
	 * endDateField is not a property of the view's schema.
	 *
	 * @return void
	 */
	public function testCreateRejectsCalendarEndDateFieldNotOnSchema(): void {
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['startDate' => ['type' => 'string', 'format' => 'date']])
		);
		$this->viewMapper->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Calendar View',
					description: 'Desc',
					query: ['schemas' => ['event-schema']],
					presentation: ['viewType' => 'calendar', 'calendar' => ['dateField' => 'startDate', 'endDateField' => 'missingField']]
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateRejectsCalendarEndDateFieldNotOnSchema()

	/**
	 * Test that create() rejects a kanban presentation when the view has no schema configured.
	 *
	 * @return void
	 */
	public function testCreateRejectsPresentationWithNoSchemaConfigured(): void {
		$this->viewMapper->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Kanban View',
					description: 'Desc',
					query: [],
					presentation: ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']]
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateRejectsPresentationWithNoSchemaConfigured()

	/**
	 * Test that a null presentation is always accepted (default table view, REQ-VIEW-PRES-01).
	 *
	 * @return void
	 */
	public function testCreateAcceptsNullPresentation(): void {
		$this->schemaMapper->expects($this->never())->method('find');
		$this->viewMapper->method('insert')->willReturnCallback(
			function (View $view) {
				return $view;
			}
		);

		$result = $this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'Plain View',
					description: 'Desc',
					query: [],
					presentation: null
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);

		$this->assertNull($result->getPresentation());
	}//end testCreateAcceptsNullPresentation()

	/**
	 * Test that update() persists a valid presentation change.
	 *
	 * @return void
	 */
	public function testUpdatePersistsValidPresentation(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$view->setQuery(['schemas' => ['status-schema']]);
		$this->viewMapper->method('find')->willReturn($view);
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['status' => ['type' => 'string', 'enum' => ['todo', 'done']]])
		);
		$this->viewMapper->method('update')->willReturnCallback(
			function (View $v) {
				return $v;
			}
		);

		$presentation = ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']];

		$result = $this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(
					name: 'View',
					description: 'Desc',
					query: ['schemas' => ['status-schema']],
					presentation: $presentation
				),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: false)
			)
		);

		$this->assertSame($presentation, $result->getPresentation());
	}//end testUpdatePersistsValidPresentation()

	/**
	 * Test that update() rejects an invalid presentation before touching the mapper.
	 *
	 * @return void
	 */
	public function testUpdateRejectsInvalidPresentation(): void {
		$view = $this->createView(id: 1, owner: 'user1');
		$this->viewMapper->method('find')->willReturn($view);
		$this->schemaMapper->method('find')->willReturn(
			value: $this->createSchema(['title' => ['type' => 'string']])
		);
		$this->viewMapper->expects($this->never())->method('update');

		$this->expectException(InvalidArgumentException::class);

		$this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(
					name: 'View',
					description: 'Desc',
					query: ['schemas' => ['some-schema']],
					presentation: ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']]
				),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: false)
			)
		);
	}//end testUpdateRejectsInvalidPresentation()

	/**
	 * Test that update() with a null presentation leaves the existing stored
	 * presentation untouched (mirrors favoredBy's preserve-if-null semantics).
	 *
	 * @return void
	 */
	public function testUpdateWithNullPresentationPreservesExisting(): void {
		$existingPresentation = ['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']];
		$view = $this->createView(id: 1, owner: 'user1');
		$view->setPresentation($existingPresentation);
		$this->viewMapper->method('find')->willReturn($view);
		$this->viewMapper->method('update')->willReturnCallback(
			function (View $v) {
				return $v;
			}
		);

		$result = $this->service->revise(
			id: 1,
			edit: new ViewEdit(
				definition: new ViewDefinition(name: 'View', description: 'Desc', query: []),
				audience: new ViewAudience(owner: 'user1', isPublic: false, isDefault: false)
			)
		);

		$this->assertSame($existingPresentation, $result->getPresentation());
	}//end testUpdateWithNullPresentationPreservesExisting()

	/**
	 * Test that an unknown viewType is rejected.
	 *
	 * @return void
	 */
	public function testCreateRejectsUnknownViewType(): void {
		$this->viewMapper->expects($this->never())->method('insert');

		$this->expectException(InvalidArgumentException::class);

		$this->service->create(
			new ViewEdit(
				definition: new ViewDefinition(
					name: 'View',
					description: 'Desc',
					query: [],
					presentation: ['viewType' => 'gallery']
				),
				audience: new ViewAudience(
					owner: 'user1',
					isPublic: false,
					isDefault: false
				)
			)
		);
	}//end testCreateRejectsUnknownViewType()
}//end class
