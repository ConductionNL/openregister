<?php

/**
 * EmailLinkDetailKeys: the detail keys an e-mail link carries.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The keys of the details an e-mail link keeps in its metadata.
 *
 * A plain value list: Integrations' e-mail link entity and Configuration's
 * example sets both read it, so it lives with the Kernel contracts.
 *
 * @spec exclude Constant list shared by the e-mail link entity and the example sets, no behaviour of its own.
 */
final class EmailLinkDetailKeys {

	/**
	 * The detail keys, in display order.
	 *
	 * @var list<string>
	 */
	public const KEYS = ['direction', 'recipientName', 'attachmentCount', 'linkedVia', 'archivedAs', 'mailboxName'];
}//end class
