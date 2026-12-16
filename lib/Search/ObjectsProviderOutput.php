<?php

/**
 * OpenRegister objects provider output
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultOrderDateInterface;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * How the objects search provider names itself, formats its entries and reports problems.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ObjectsProviderOutput {
	/**
	 * Bundle the services.
	 *
	 * @param IL10N                               $l10n            The localization service.
	 * @param SearchResultEntryFormatterInterface $resultFormatter Shared result-formatting service.
	 * @param LoggerInterface                     $logger          Logger for debugging search operations.
	 * @param SearchResultOrderDateInterface|null $declarations    The ordering date each schema declares (Core port);
	 *                                                             it breaks relevance ties.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly IL10N $l10n,
		public readonly SearchResultEntryFormatterInterface $resultFormatter,
		public readonly LoggerInterface $logger,
		public readonly ?SearchResultOrderDateInterface $declarations = null,
	) {
	}//end __construct()
}//end class
