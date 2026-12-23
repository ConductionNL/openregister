<?php

/**
 * OpenRegister ViewService
 *
 * Service class for managing views in the OpenRegister application.
 *
 * This service acts as a facade for view operations,
 * coordinating between ViewMapper and business logic.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * ViewService manages views in the OpenRegister application
 *
 * Service class for managing views in the OpenRegister application.
 * This service acts as a facade for view operations, coordinating between
 * ViewMapper and business logic. Handles view CRUD operations, access control,
 * and default view management.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */
class ViewService {

	/**
	 * Validates a presentation config against the view's schema.
	 *
	 * @var ViewPresentationValidator
	 */
	private readonly ViewPresentationValidator $presentations;

	/**
	 * Builds and revises view entities from an edit, and logs a failed write.
	 *
	 * @var ViewEditWriter
	 */
	private readonly ViewEditWriter $writer;

	/**
	 * Constructor
	 *
	 * Initializes service with view mapper and logger for view operations.
	 *
	 * @param ViewMapperInterface $viewMapper View mapper for database operations
	 * @param LoggerInterface $logger Logger for error tracking
	 * @param SchemaMapperInterface $schemaMapper Schema mapper for presentation field validation
	 * @param ObjectAccessInterface $objectAccess Reads the hierarchy a tree view's schema declares (Core port)
	 * @param ViewAlertsInterface $viewAlerts Reads a declared count alert into its stored form (Core port)
	 * @param RegisterMapperInterface|null $registerMapper Reads the view's register, so its schema slug resolves
	 *                                     inside it; last and nullable so no construction site shifts
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ViewMapperInterface $viewMapper,
		private readonly LoggerInterface $logger,
		SchemaMapperInterface $schemaMapper,
		ObjectAccessInterface $objectAccess,
		private readonly ViewAlertsInterface $viewAlerts,
		?RegisterMapperInterface $registerMapper = null,
	) {
		$this->writer = new ViewEditWriter(logger: $logger);
		$this->presentations = new ViewPresentationValidator(
			schemaMapper: $schemaMapper,
			objectAccess: $objectAccess,
			registerMapper: $registerMapper
		);
	}//end __construct()

	/**
	 * A view by id, without judging who asks.
	 *
	 * For a caller that resolves access itself, such as the views controller
	 * through ViewerReachResolver::reaches().
	 *
	 * @param int|string $id The view id.
	 *
	 * @return View
	 *
	 * @throws DoesNotExistException When no view has this id.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function findById(int|string $id): View {
		return $this->viewMapper->find($id);
	}//end findById()

	/**
	 * Find a view by ID
	 *
	 * Retrieves view by ID and validates user access permissions.
	 * Users can access their own views or public views.
	 *
	 * @param int|string $id The ID of the view to find
	 * @param string $owner The owner user ID for access control
	 *
	 * @return View The found view entity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If view not found or access denied
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-urn-sec-edepot-view/tasks.md#task-8
	 */
	public function find(int|string $id, string $owner): View {
		// Step 1: Find view by ID in database.
		$view = $this->viewMapper->find($id);

		// Step 2: Check if user has access to this view.
		// Users can access their own views or public views.
		if ($view->getOwner() !== $owner && $view->getIsPublic() === false) {
			// Throw exception to prevent unauthorized access.
			throw new DoesNotExistException('View not found or access denied');
		}

		// Step 3: Return view if access is granted.
		return $view;
	}//end find()

	/**
	 * Find all views accessible to a user
	 *
	 * Retrieves all views that the user owns or has access to (public views).
	 * Returns array of view entities sorted by default status and name.
	 *
	 * @param string $owner The owner user ID to find views for
	 *
	 * @return View[] Array of found views accessible to the user
	 *
	 * @psalm-return array<View>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-urn-sec-edepot-view/tasks.md#task-8
	 */
	public function findAll(string $owner): array {
		// Retrieve all views accessible to the user (owned or public).
		return $this->viewMapper->findAll(owner: $owner);
	}//end findAll()

	/**
	 * Every view this caller may see, each carrying the access they hold.
	 *
	 * The union `view-group-share` adds to `findAll()`: the caller's own views,
	 * the views shared with a group they are in, and the public ones, each with
	 * `@self.access`. `findAll()` is left alone rather than widened, because it
	 * is called from paths that mean "the views this OWNER has" and silently
	 * turning that into "and everything shared with them" would change what
	 * those paths count.
	 *
	 * @param ViewerReach $reach The caller, their groups and whether they administer the instance.
	 *
	 * @return array The views.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function findAllFor(ViewerReach $reach): array {
		return $this->viewMapper->findAllFor(reach: $reach);
	}//end findAllFor()

	/**
	 * Create a new view from one edit.
	 *
	 * Validates and stores the view. If the view is set as default, clears any existing default view for the owner first.
	 * Nobody favours a new view, whatever the edit says.
	 *
	 * @param ViewEdit $edit The definition, audience and count alert of the new view
	 *
	 * @return View The created view entity
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function create(ViewEdit $edit): View {
		return $this->writer->logged(
			what: 'creating view',
			work: fn () => $this->viewMapper->insert($this->newViewFor(edit: $edit))
		);
	}//end create()

	/**
	 * Validate an edit and build the unsaved view it creates, clearing the owner's old default when it is one.
	 *
	 * @param ViewEdit $edit The definition, audience and count alert of the new view
	 *
	 * @return View
	 *
	 */
	private function newViewFor(ViewEdit $edit): View {
		// Reject a presentation config that cannot render before touching the DB.
		$this->presentations->validate(presentation: $edit->definition->presentation, query: $edit->definition->query);

		// Only one default view per user is allowed.
		if ($edit->audience->isDefault === true) {
			$this->clearDefaultForUser(owner: $edit->audience->owner);
		}

		$view = $this->writer->newView(edit: $edit);
		$this->applyAlert(view: $view, alert: $edit->alert);
		return $view;
	}//end newViewFor()

	/**
	 * Apply one edit to an existing view the edit's owner may read.
	 *
	 * The name, description, query and the public and default flags are always written; a null
	 * presentation, sharedWith, favoredBy or alert leaves the stored value untouched, so a PATCH
	 * that does not mention it cannot silently wipe it.
	 *
	 * @param int|string $id   The ID of the view to update
	 * @param ViewEdit   $edit The new definition, audience, favourites and count alert
	 *
	 * @return View The updated view
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function revise(int|string $id, ViewEdit $edit): View {
		return $this->writer->logged(
			what: 'updating view',
			work: fn () => $this->viewMapper->update($this->revised(id: $id, edit: $edit))
		);
	}//end revise()

	/**
	 * Validate an edit, load the view and apply the edit to it, unsaved.
	 *
	 * @param int|string $id   The ID of the view to update
	 * @param ViewEdit   $edit The edit
	 *
	 * @return View
	 *
	 * @throws DoesNotExistException If the view is not there or the owner may not read it
	 */
	private function revised(int|string $id, ViewEdit $edit): View {
		// Reject a presentation config that cannot render before touching the DB.
		$this->presentations->validate(presentation: $edit->definition->presentation, query: $edit->definition->query);

		$view = $this->find(id: $id, owner: $edit->audience->owner);

		// If this is set as default, unset any existing default for this user.
		if ($edit->audience->isDefault === true && $view->getIsDefault() === false) {
			$this->clearDefaultForUser(owner: $edit->audience->owner);
		}

		$this->writer->revise(view: $view, edit: $edit);
		$this->applyAlert(view: $view, alert: $edit->alert);
		return $view;
	}//end revised()

	/**
	 * Delete a view by ID.
	 *
	 * Only the owner or an administrator deletes. `find()` is not the guard
	 * here: it also lets a reader of a public view through.
	 *
	 * @param int|string  $id    The ID of the view to delete
	 * @param ViewerReach $reach The caller and whether they administer the instance
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When the caller neither owns nor administers the view
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-urn-sec-edepot-view/tasks.md#task-8
	 * @spec openspec/changes/archive/2026-10-30-saved-view-delete-owner-only/tasks.md#task-1
	 */
	public function delete(int|string $id, ViewerReach $reach): void {
		$this->writer->logged(
			what: 'deleting view',
			work: function () use ($id, $reach): void {
				$view = $this->viewMapper->find($id);
				if ($view->getOwner() !== $reach->userId && $reach->isAdmin === false) {
					throw new DoesNotExistException('View not found or access denied');
				}

				$this->viewMapper->delete($view);
			}
		);
	}//end delete()

	/**
	 * Store a declared count alert on a view, in its canonical form.
	 *
	 * Null leaves the alert as it was, so a save that does not mention it
	 * cannot drop it. An empty array clears it. A declaration is read through
	 * ViewAlertsInterface::canonical(), which refuses a malformed one naming its field.
	 *
	 * The alert's state restarts only when the declaration CHANGES. The edit
	 * screen sends the whole view on every save; re-arming a fired alert each
	 * time would page its recipients again about a backlog they already heard
	 * of. A changed line is a different alert, and the old state belongs to
	 * the old one.
	 *
	 * @param View $view The view being saved.
	 * @param array|null $alert The declared alert, `[]` to clear, or null to leave it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-may-declare-a-count-alert
	 */
	private function applyAlert(View $view, ?array $alert): void {
		if ($alert === null) {
			return;
		}

		$canonical = $this->viewAlerts->canonical(raw: $alert);
		if ($canonical === $view->getAlert()) {
			return;
		}

		$view->setAlert($canonical);
		$view->setAlertState(null);
		$view->setAlertEvaluatedAt(null);
	}//end applyAlert()

	/**
	 * Clear default flag for all views of a user.
	 *
	 * @param string $owner The owner user ID
	 *
	 * @return void
	 */
	private function clearDefaultForUser(string $owner): void {
		$views = $this->viewMapper->findAll($owner);
		foreach ($views as $view) {
			if ($view->getOwner() === $owner && $view->getIsDefault() === true) {
				$view->setIsDefault(false);
				$this->viewMapper->update($view);
			}
		}
	}//end clearDefaultForUser()

	/**
	 * The view as a reader sees it with a presentation of this page only.
	 *
	 * A reader may switch the open view to another presentation without
	 * changing it (REQ-VIEW-PRES-07). The board and the calendar are built on
	 * the server, so they need that presentation for one request. It is
	 * validated exactly as a save would be, and set on a copy that is never
	 * stored.
	 *
	 * @param View  $view         The view the caller may read
	 * @param array $presentation The presentation of this page
	 *
	 * @return View A copy of the view carrying that presentation
	 *
	 * An unrenderable presentation is refused with an InvalidArgumentException.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
	 */
	public function withSessionPresentation(View $view, array $presentation): View {
		$this->presentations->validate(presentation: $presentation, query: ($view->getQuery() ?? []));

		$session = clone $view;
		$session->setPresentation($presentation);

		return $session;
	}//end withSessionPresentation()
}//end class
