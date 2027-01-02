<?php

/**
 * LocalisedTemplating: the placeholder evaluator with the register's languages.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The dialect's placeholder evaluator together with the register's languages.
 *
 * A placeholder that reads a translatable value asks for the message's own
 * language first and then the register's languages, default first.
 */
final class LocalisedTemplating {
	/**
	 * Constructor.
	 *
	 * @param NotificationTemplating $templating The dialect's placeholder evaluator.
	 * @param array<int, string>     $languages  The register's languages, default first.
	 */
	public function __construct(
		private readonly NotificationTemplating $templating,
		private readonly array $languages,
	) {
	}//end __construct()

	/**
	 * Render a template for one message language.
	 *
	 * @param string               $text    The template text.
	 * @param array<string, mixed> $data    The object data the placeholders read.
	 * @param array<string, mixed> $context The firing context.
	 * @param string|null          $locale  The message's language, asked before the register's languages.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function render(string $text, array $data, array $context, ?string $locale): string {
		return $this->templating->render(
			template: $text,
			values: new PlaceholderValues(data: $data, context: $context, languages: array_merge([$locale], $this->languages))
		);
	}//end render()
}//end class
