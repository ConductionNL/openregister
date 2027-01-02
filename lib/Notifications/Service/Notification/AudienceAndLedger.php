<?php

/**
 * Whom a declarative rule reaches, and what the dispatcher records about it.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The audience side of a dispatch (schema and register lookup, recipient
 * resolver, user config) together with its ledger (logger, delivery
 * history, idempotency log and reach notes). Built by the container.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class AudienceAndLedger {
	/**
	 * Constructor.
	 *
	 * @param DeliveryLedger $ledger   Logger, delivery history, idempotency log and reach notes.
	 * @param RuleAudience   $audience Schema and register lookup, recipient resolver, user config.
	 */
	public function __construct(
		public DeliveryLedger $ledger,
		public RuleAudience $audience,
	) {
	}//end __construct()
}//end class
