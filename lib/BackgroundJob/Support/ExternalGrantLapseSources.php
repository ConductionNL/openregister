<?php

/**
 * OpenRegister external grant lapse sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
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

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ExternalGrantLapseNotifierInterface;

/**
 * The schemas whose external grants are read and the notifier that warns their holders.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final class ExternalGrantLapseSources {
	/**
	 * Bundle the services.
	 *
	 * @param SchemaMapperInterface               $schemas  Lists the schemas whose grants are read.
	 * @param ExternalGrantLapseNotifierInterface $notifier Warns the holders.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function __construct(
		public readonly SchemaMapperInterface $schemas,
		public readonly ExternalGrantLapseNotifierInterface $notifier,
	) {
	}//end __construct()
}//end class
