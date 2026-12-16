<?php

/**
 * OpenRegister IdentityTranslationProvider
 *
 * Default no-op implementation: returns the source text unchanged.
 * Useful for testing the bulk-translate flow + status state machine
 * without an external API key. Operators register a real provider
 * (LibreTranslate / DeepL / Google) in `Application.php` to get
 * actual machine translations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Translation;

class IdentityTranslationProvider implements TranslationProviderInterface {

	/**
	 * The provider identifier.
	 *
	 * @var string
	 */
	public const IDENTIFIER = 'identity';

	/**
	 * Identity translation: returns the source text unchanged.
	 *
	 * @param string       $text The source text.
	 * @param LanguagePair $pair The BCP 47 source and target language codes; not read.
	 *
	 * @return string|null Always the source text (passthrough).
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TranslationProviderInterface::translate()
	 *     declares the pair; the identity provider returns the text unchanged.
	 */
	#[\Override]
	public function translate(string $text, LanguagePair $pair): ?string {
		// Same-language translation is a degenerate but valid request.
		// Different-language: passthrough (the operator should plug a
		// real provider in front of this for real translations).
		return $text;
	}//end translate()

	/**
	 * Provider identifier used for status attribution.
	 *
	 * @return string The literal `identity`.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	#[\Override]
	public function getIdentifier(): string {
		return self::IDENTIFIER;
	}//end getIdentifier()
}//end class
