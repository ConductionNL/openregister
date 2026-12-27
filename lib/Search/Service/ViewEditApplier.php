<?php

/**
 * OpenRegister ViewEditApplier
 *
 * Checks an edit of a saved view and writes it onto the view entity: the
 * presentation check, the one-default-per-user rule, the definition, the
 * audience and the count alert.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;

/**
 * Writes a checked edit onto a view entity; saving it is left to the caller.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewEditApplier {

	/**
	 * Checks that a presentation config can render on the view's schema.
	 *
	 * @var ViewPresentationRules
	 */
	private readonly ViewPresentationRules $presentationRules;

	/**
	 * Constructor.
	 *
	 * @param ViewMapperInterface          $viewMapper     Reads and updates the owner's other views, for the default flag.
	 * @param ViewAlertsInterface          $viewAlerts     Reads a declared count alert into its stored form (Core port).
	 * @param SchemaMapperInterface        $schemaMapper   Resolves the view's schema for the presentation check.
	 * @param ObjectAccessInterface        $objectAccess   Reads the hierarchy a tree view's schema declares (Core port).
	 * @param RegisterMapperInterface|null $registerMapper Reads the view's register, so its schema slug resolves inside it.
	 */
	public function __construct(
		private readonly ViewMapperInterface $viewMapper,
		private readonly ViewAlertsInterface $viewAlerts,
		SchemaMapperInterface $schemaMapper,
		ObjectAccessInterface $objectAccess,
		?RegisterMapperInterface $registerMapper=null,
	) {
		$this->presentationRules = new ViewPresentationRules(
			schemaMapper: $schemaMapper,
			objectAccess: $objectAccess,
			registerMapper: $registerMapper
		);
	}//end __construct()

	/**
	 * Refuse an edit whose presentation config cannot render, before anything is read or written.
	 *
	 * @param ViewEdit $edit The edit.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If the presentation config cannot render (REQ-VIEW-PRES-01).
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-views-persist-a-validated-presentation-config-req-view-pres-01
	 */
	public function check(ViewEdit $edit): void {
		$this->presentationRules->validatePresentationConfig(presentation: $edit->definition->presentation, query: $edit->definition->query);
	}//end check()

	/**
	 * A new, unsaved view for a checked edit; a new default view takes the flag from the owner's other views.
	 *
	 * @param ViewEdit $edit The definition, audience and count alert of the new view.
	 *
	 * @return View
	 *
	 * @throws InvalidArgumentException When the declared alert does not read.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function fresh(ViewEdit $edit): View {
		// Only one default view per user is allowed.
		if ($edit->audience->isDefault === true) {
			$this->clearDefaultForUser(owner: $edit->audience->owner);
		}

		$view = new View();
		$this->writeDefinitionAndOwner(view: $view, edit: $edit);
		$view->setIsPublic($edit->audience->isPublic);
		$view->setIsDefault($edit->audience->isDefault);
		$view->setFavoredBy([]);
		$view->setSharedWith(array_values($edit->audience->sharedWith ?? []));
		$this->applyAlert(view: $view, alert: $edit->alert);

		return $view;
	}//end fresh()

	/**
	 * Write the name, description, query, presentation and owner of an edit onto a new view.
	 *
	 * @param View     $view The new view.
	 * @param ViewEdit $edit The edit.
	 *
	 * @return void
	 */
	private function writeDefinitionAndOwner(View $view, ViewEdit $edit): void {
		$view->setName($edit->definition->name);
		$view->setDescription($edit->definition->description);
		$view->setQuery($edit->definition->query);
		$view->setPresentation($edit->definition->presentation);
		$view->setOwner($edit->audience->owner);
	}//end writeDefinitionAndOwner()

	/**
	 * Write a checked edit onto a stored view.
	 *
	 * A view that becomes the default takes the flag from the owner's other
	 * views. The owner is not written: it only selects the view. A null
	 * presentation, sharedWith or favoredBy leaves the stored value; the group
	 * shares are validated by the caller.
	 *
	 * @param View     $view The stored view.
	 * @param ViewEdit $edit The edit.
	 *
	 * @return View The same view, revised.
	 *
	 * @throws InvalidArgumentException When the declared alert does not read.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function revise(View $view, ViewEdit $edit): View {
		if ($edit->audience->isDefault === true && $view->getIsDefault() === false) {
			$this->clearDefaultForUser(owner: $edit->audience->owner);
		}

		$view->setName($edit->definition->name);
		$view->setDescription($edit->definition->description);
		$view->setQuery($edit->definition->query);
		if ($edit->definition->presentation !== null) {
			$view->setPresentation($edit->definition->presentation);
		}

		$this->reviseAudience(view: $view, edit: $edit);
		$this->applyAlert(view: $view, alert: $edit->alert);

		return $view;
	}//end revise()

	/**
	 * A copy of a view carrying a session presentation, checked but never stored.
	 *
	 * @param View  $view         The stored view.
	 * @param array $presentation The presentation for this session.
	 *
	 * @return View The copy.
	 *
	 * @throws InvalidArgumentException If the presentation config cannot render.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function sessionCopy(View $view, array $presentation): View {
		$this->presentationRules->validatePresentationConfig(presentation: $presentation, query: ($view->getQuery() ?? []));

		$session = clone $view;
		$session->setPresentation($presentation);

		return $session;
	}//end sessionCopy()

	/**
	 * Write the flags, group shares and favourites of an edit onto a stored view.
	 *
	 * @param View     $view The stored view.
	 * @param ViewEdit $edit The edit.
	 *
	 * @return void
	 */
	private function reviseAudience(View $view, ViewEdit $edit): void {
		$view->setIsPublic($edit->audience->isPublic);
		$view->setIsDefault($edit->audience->isDefault);
		if ($edit->audience->sharedWith !== null) {
			$view->setSharedWith(array_values($edit->audience->sharedWith));
		}

		if ($edit->favoredBy !== null) {
			$view->setFavoredBy($edit->favoredBy);
		}
	}//end reviseAudience()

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
	 * @param View       $view  The view being saved.
	 * @param array|null $alert The declared alert, `[]` to clear, or null to leave it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the declared alert does not read.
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
	 * Clear the default flag on every view of a user.
	 *
	 * @param string $owner The owner user ID.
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
}//end class
