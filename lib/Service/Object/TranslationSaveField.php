<?php

/**
 * One translatable property on save: where its value goes and what is stored for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The languages and property a save writes, the property's stored language map, and the
 * language chain the reader was shown the stored value in.
 *
 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
 */
final class TranslationSaveField {
	/**
	 * Constructor.
	 *
	 * @param TranslationSaveTarget $target    The languages and the property.
	 * @param array|null            $storedMap The stored language map, when the save updates an object that has one.
	 * @param list<string>          $readChain The reader's language chain, for a save without a target language.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function __construct(
		public readonly TranslationSaveTarget $target,
		public readonly ?array $storedMap=null,
		public readonly array $readChain=[],
	) {
	}//end __construct()
}//end class
