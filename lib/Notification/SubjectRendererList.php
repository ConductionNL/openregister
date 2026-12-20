<?php

/**
 * Builds the renderer of each family of this app's notification subjects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Notification;

use OCP\IURLGenerator;
use OCP\IUserManager;

/**
 * The renderers SubjectRenderers asks in turn, in the order it asks them.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class SubjectRendererList {

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator URL generator for notification icons and actions
	 * @param IUserManager|null $userManager Resolves a uid to a display name
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly ?IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The renderer of each family of subjects.
	 *
	 * @return array<int, SubjectRenderer> The renderers
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function all(): array {
		$names = new DisplayNames(userManager: $this->userManager);

		return [
			new ArchivalSubjectRenderer(urlGenerator: $this->urlGenerator),
			new ReportSubjectRenderer(urlGenerator: $this->urlGenerator),
			new WorkSubjectRenderer(urlGenerator: $this->urlGenerator),
			new AccessSubjectRenderer(urlGenerator: $this->urlGenerator, names: $names),
			new DelegationConsentRenderer(urlGenerator: $this->urlGenerator, names: $names),
			new SchemaChangeSubjectRenderer(urlGenerator: $this->urlGenerator),
			new ObservabilitySubjectRenderer(urlGenerator: $this->urlGenerator),
			new FlowSubjectRenderer(urlGenerator: $this->urlGenerator),
		];
	}//end all()
}//end class
