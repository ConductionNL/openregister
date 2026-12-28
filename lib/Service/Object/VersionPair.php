<?php

/**
 * The two versions a version-diff request names.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The older and the newer version name.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
final class VersionPair {

	/**
	 * Constructor.
	 *
	 * @param string $from The older version: `main`, a semantic version, an audit trail id or a draft key.
	 * @param string $to   The newer version, named the same way.
	 */
	public function __construct(
		public readonly string $from,
		public readonly string $to,
	) {
	}//end __construct()
}//end class
