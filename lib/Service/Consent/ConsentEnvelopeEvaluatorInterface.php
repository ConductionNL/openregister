<?php

/**
 * ConsentEnvelopeEvaluatorInterface: the consent envelope evaluator as the consent on-save listener reaches it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consent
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

namespace OCA\OpenRegister\Service\Consent;

use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEnvelopeEvaluatorInterface as ConsentEnvelopePort;

/**
 * The consent envelope evaluator, typed for callers inside Core.
 *
 * The whole contract is {@see ConsentEnvelopePort::evaluate()}; callers of other areas,
 * the consent on-save listener among them, type against that Kernel port.
 *
 * @spec openspec/specs/consent-evidence-envelope/spec.md
 */
interface ConsentEnvelopeEvaluatorInterface extends ConsentEnvelopePort {
}//end interface
