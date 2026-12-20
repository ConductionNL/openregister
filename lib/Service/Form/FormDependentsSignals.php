<?php

/**
 * OpenRegister FormDependentsSignals
 *
 * The event and notification channels the form dependents check reports through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use DateTime;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Notification\IManager;

/**
 * The event and notification channels the form dependents check reports through.
 *
 * Groups collaborators of {@see FormDependentsCheck} so its constructor stays small;
 * the container autowires it.
 */
final class FormDependentsSignals {

	/**
	 * Bundle the collaborators.
	 *
	 * @param IEventDispatcher $dispatcher    Asks the owning apps for their forms.
	 * @param IManager         $notifications Tells an author their form was unpublished.
	 */
	public function __construct(
		public readonly IEventDispatcher $dispatcher,
		public readonly IManager $notifications,
	) {
	}//end __construct()

	/**
	 * Tell the form's author, when known, that a schema change unpublished it.
	 *
	 * @param FormUnpublishRun $run The form, the schema slug and why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-saving-a-schema-must-re-check-the-forms-that-submit-into-it
	 */
	public function notifyAuthor(FormUnpublishRun $run): void {
		$form = $run->form;
		if ($form->author === null || $form->author === '') {
			return;
		}

		$notification = $this->notifications->createNotification();
		$notification->setApp('openregister')
			->setUser($form->author)
			->setDateTime(new DateTime())
			->setObject('form', $form->id)
			->setSubject(FormDependentsCheck::SUBJECT, ['formTitle' => $form->title, 'schema' => $run->schema, 'count' => count($run->findings)]);
		$this->notifications->notify($notification);
	}//end notifyAuthor()
}//end class
