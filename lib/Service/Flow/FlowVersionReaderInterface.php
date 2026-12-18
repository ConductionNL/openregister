<?php

/**
 * FlowVersionReaderInterface: Lists and reads the published versions of a flow and their graphs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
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

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowVersion;

/**
 * Lists and reads the published versions of a flow and their graphs.
 *
 * One role of FlowVersionServiceInterface: a caller that needs only this role types against it.
 */
interface FlowVersionReaderInterface {
	/**
	 * Every version of a flow, newest first.
	 *
	 * @param string $flowUuid The flow.
	 *
	 * @return FlowVersion[] The versions.
	 */
	public function versionsOf(string $flowUuid): array;

	/**
	 * One version of a flow by its number.
	 *
	 * @param string  $flowUuid The flow.
	 * @param integer $number   The version number.
	 *
	 * @return FlowVersion|null The version, or null.
	 */
	public function versionOf(string $flowUuid, int $number): ?FlowVersion;

	/**
	 * The graph a version holds.
	 *
	 * @param FlowVersion $version The version.
	 *
	 * @return array<string, mixed>|null The graph, or null when unresolvable.
	 */
	public function graphOfVersion(FlowVersion $version): ?array;
}//end interface
