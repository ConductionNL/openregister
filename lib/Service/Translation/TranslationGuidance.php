<?php

/**
 * OpenRegister TranslationGuidance
 *
 * The glossary terms and the style guide one machine translation follows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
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

namespace OCA\OpenRegister\Service\Translation;

/**
 * The matched glossary entries and the target language's style guide, if any.
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */
final class TranslationGuidance {

	/**
	 * Constructor.
	 *
	 * @param list<array<string, mixed>>                           $entries The matched entries (GlossaryService::entriesFor()).
	 * @param array{formality: string, instructions: string}|null $style   The style guide, null when there is none.
	 */
	public function __construct(
		public readonly array $entries,
		public readonly ?array $style,
	) {
	}//end __construct()

	/**
	 * Whether there is anything to follow: no matched term and no style guide.
	 *
	 * @return boolean True when the dedicated translate task can run without a prompt.
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 */
	public function isEmpty(): bool {
		return $this->entries === [] && $this->style === null;
	}//end isEmpty()
}//end class
