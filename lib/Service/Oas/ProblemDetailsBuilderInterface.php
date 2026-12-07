<?php

/**
 * ProblemDetailsBuilderInterface: ProblemDetailsBuilder as the OAS validation middleware reaches it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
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

namespace OCA\OpenRegister\Service\Oas;

use OCA\OpenRegister\Kernel\Contracts\Core\ProblemDetailsInterface;

/**
 * ProblemDetailsBuilder, typed for callers outside the Service component.
 *
 * Its outside callers, the OAS validation and problem details middlewares, call
 * build() and validationFailed() and read CONTENT_TYPE. Those are declared on the
 * Core port ProblemDetailsInterface, which this interface extends, so a reader of
 * either name, and of CONTENT_TYPE through either, resolves the same.
 */
interface ProblemDetailsBuilderInterface extends ProblemDetailsInterface {
}//end interface
