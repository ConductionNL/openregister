<?php

/**
 * OpenRegister LifecycleActionWords
 *
 * The schema's own words for a declared action, its label and description, in
 * the reader's language. Moved out of TransitionEngine.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCP\L10N\IFactory;

/**
 * Resolves a declared action's label and description in the reader's language.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleActionWords {
	/**
	 * Resolves a plain or per-language value.
	 *
	 * @var LifecycleLabelText
	 */
	private readonly LifecycleLabelText $labelText;

	/**
	 * Constructor.
	 *
	 * @param IFactory|null $l10nFactory Finds the reader's language; without it the default text is used.
	 */
	public function __construct(
		private readonly ?IFactory $l10nFactory,
	) {
		$this->labelText = new LifecycleLabelText();
	}//end __construct()

	/**
	 * The reader's language for this app, or an empty string when unknown.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function language(): string {
		return (string)($this->l10nFactory?->findLanguage(appId: 'openregister') ?? '');
	}//end language()

	/**
	 * The action's label ("Take up", "Close"), or an empty string when none is declared.
	 *
	 * @param array<string, mixed> $spec     The declared transition.
	 * @param string               $language The reader's language.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function label(array $spec, string $language): string {
		return $this->labelText->resolve(value: ($spec['label'] ?? null), language: $language);
	}//end label()

	/**
	 * The action's description, or null when none is declared.
	 *
	 * @param array<string, mixed> $spec     The declared transition.
	 * @param string               $language The reader's language.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function description(array $spec, string $language): ?string {
		if (isset($spec['description']) === false) {
			return null;
		}

		return $this->labelText->resolve(value: $spec['description'], language: $language);
	}//end description()
}//end class
