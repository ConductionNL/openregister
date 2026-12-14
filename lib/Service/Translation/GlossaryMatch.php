<?php

/**
 * OpenRegister GlossaryMatch
 *
 * Whether a glossary text occurs in a translation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Translation;

/**
 * Whether a glossary text occurs in a translation.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * translation provider that checks a model honoured the glossary (listed in
 * phpmd.xml StaticAccess). Split out of GlossaryService, whose contains()
 * delegates here.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
 *
 * @spec openspec/changes/ai-translation-with-a-glossary/specs
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class GlossaryMatch {

	/**
	 * Whether a glossary text occurs in a translation, compared with Unicode
	 * case folding.
	 *
	 * @param string $needle   The expected text.
	 * @param string $haystack The translation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ai-translation-with-a-glossary/specs
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function contains(string $needle, string $haystack): bool {
		return str_contains(mb_convert_case($haystack, MB_CASE_FOLD), mb_convert_case($needle, MB_CASE_FOLD));
	}//end contains()
}//end class
