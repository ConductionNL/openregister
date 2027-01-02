<?php

/**
 * OpenRegister search query term services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\LanguageServiceInterface;
use OCA\OpenRegister\Service\Vocabulary\CodedFilterExpander;
use OCP\L10N\IFactory;

/**
 * What reads a search's filters and field terms: the branch expander and the languages.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class SearchQueryTermServices {
	/**
	 * Bundle the services. Each is optional: absent, its part of the search is left as typed.
	 *
	 * @param CodedFilterExpander|null      $codedFilters     Expands a branch filter into the concepts under it.
	 * @param IFactory|null                 $l10nFactory      The active language a field term's name is read in.
	 * @param LanguageServiceInterface|null $requestLanguages The language this request asked for (`_lang` or
	 *                                                        Accept-Language).
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly ?CodedFilterExpander $codedFilters = null,
		public readonly ?IFactory $l10nFactory = null,
		public readonly ?LanguageServiceInterface $requestLanguages = null,
	) {
	}//end __construct()
}//end class
