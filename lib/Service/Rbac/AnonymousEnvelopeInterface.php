<?php

/**
 * AnonymousEnvelopeInterface: AnonymousEnvelope as the anonymous envelope middleware reaches it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\AnonymousRedactionInterface;

/**
 * AnonymousEnvelope, typed for callers outside the Service component.
 *
 * Its outside caller, the anonymous envelope middleware, calls redact() and
 * redactConfiguration() through the Core port AnonymousRedactionInterface, so that is
 * the whole contract. Binding it in ContractBindings lets that caller resolve
 * AnonymousEnvelope without naming the class.
 */
interface AnonymousEnvelopeInterface extends AnonymousRedactionInterface {
}//end interface
