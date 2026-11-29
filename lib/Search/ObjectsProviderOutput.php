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

use OCA\OpenRegister\Service\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCA\OpenRegister\Service\Search\SearchResultDeclarations;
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
	 * @param IL10N                                $l10n            The localization service.
	 * @param ObjectSearchResultFormatterInterface $resultFormatter Shared result-formatting service.
	 * @param LoggerInterface                      $logger          Logger for debugging search operations.
	 * @param SearchResultDeclarations|null        $declarations    What each schema declares a result shows;
	 *                                                              its ordering date breaks relevance ties.
	 * @param DeepLinkRegistryServiceInterface|null $deepLinks     The owning app's own file route for a file hit;
	 *                                                              null links a file hit to its object.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/file-hits-open-in-their-app/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function __construct(
		public readonly IL10N $l10n,
		public readonly ObjectSearchResultFormatterInterface $resultFormatter,
		public readonly LoggerInterface $logger,
		public readonly ?SearchResultDeclarations $declarations = null,
		public readonly ?DeepLinkRegistryServiceInterface $deepLinks = null,
	) {
	}//end __construct()
}//end class
