<?php

/**
 * What VersionsController uses to show a version to someone: the preview link and the comparison.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Object\VersionComparison;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;

/**
 * The preview link and the version comparison, wired by DI autowiring.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
final class VersionsReadServices {
	/**
	 * Bundle the services.
	 *
	 * @param AccessLinkServiceInterface $links      Mints the preview link.
	 * @param VersionComparison          $comparison Compares two versions of an object.
	 */
	public function __construct(
		public readonly AccessLinkServiceInterface $links,
		public readonly VersionComparison $comparison,
	) {
	}//end __construct()
}//end class
