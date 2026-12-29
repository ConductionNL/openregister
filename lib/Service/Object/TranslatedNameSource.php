<?php

/**
 * What a reader's translated object name is picked from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

/**
 * The stored and the resolved value of each translatable property a name may come from, keyed by property name.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TranslatedNameSource {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $maps  Each property's stored value (its language map), in the order a name is looked for.
	 * @param array<string, mixed> $texts Each property's value after resolving translations.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly array $maps,
		public readonly array $texts,
	) {
	}//end __construct()
}//end class
