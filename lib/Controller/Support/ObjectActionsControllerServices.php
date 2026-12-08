<?php

/**
 * OpenRegister object actions controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * The service bundles of the object actions API.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
 */
final class ObjectActionsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectActionsCatalogue $catalogue The catalogue bundle.
	 * @param ObjectActionsExecution $execution The execution bundle.
	 * @param ConversationPlatform   $platform  The platform bundle.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-the-actions-a-user-may-run-on-an-object-are-listed-in-one-place
	 */
	public function __construct(
		public readonly ObjectActionsCatalogue $catalogue,
		public readonly ObjectActionsExecution $execution,
		public readonly ConversationPlatform $platform,
	) {
	}//end __construct()
}//end class
