<?php

/**
 * OpenRegister published digest targets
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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCP\Files\IRootFolder;

/**
 * Where the published files and their objects are read from during a digest verification.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class PublishedDigestTargets {
	/**
	 * Bundle the services.
	 *
	 * @param IRootFolder                $root    The root folder the published files are read from.
	 * @param MagicObjectFinderInterface $objects Finds the object a digest belongs to.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		public readonly IRootFolder $root,
		public readonly MagicObjectFinderInterface $objects,
	) {
	}//end __construct()
}//end class
