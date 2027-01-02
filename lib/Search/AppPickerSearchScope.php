<?php

/**
 * What one app's picker search covers: the app, its name and its declared schemas.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

/**
 * The app a picker search belongs to, the name its results are listed under, and the schema slugs it searches.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerSearchScope {

	/**
	 * Constructor.
	 *
	 * @param string       $appId       The app.
	 * @param string       $appName     The app's name, the section title of its results.
	 * @param list<string> $schemaSlugs The schema slugs the app declared.
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $appName,
		public readonly array $schemaSlugs,
	) {
	}//end __construct()
}//end class
