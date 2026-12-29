<?php

/**
 * What a promotion carries and where it lands.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Kernel\Contracts\PromotionLandingInterface;

/**
 * The two ports a promotion moves a package through: the reader of what the
 * source organisation holds, and the draft set the package lands in.
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */
final class PromotionTransport
{
    /**
     * Bundle the two ports.
     *
     * @param PromotionPackageReaderInterface $package What the source organisation holds.
     * @param PromotionLandingInterface       $landing The draft set the package lands in.
     *
     * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
     */
    public function __construct(
        public readonly PromotionPackageReaderInterface $package,
        public readonly PromotionLandingInterface $landing,
    ) {
    }//end __construct()
}//end class
