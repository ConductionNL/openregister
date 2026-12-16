<?php
/**
 * CredentialBrokerInterface: the credential broker other areas mint, use and forget credentials through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Mints a credential, brokers a call on it, resolves an inject-only secret and removes it again.
 *
 * Integrations owns the credential broker; Configuration (export keys, one-use job keys,
 * the federated configuration store) asks through this port. Every guard of the broker
 * applies unchanged: the port only names what the callers use.
 *
 * It is the union of its roles: a caller that needs one of them types against that role.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
interface CredentialBrokerInterface extends
	CredentialBrokerInjectionInterface,
	CredentialBrokerRequestInterface,
	CredentialBrokerStoreInterface {
}//end interface
