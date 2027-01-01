<?php

/**
 * Where the flow webhook endpoint remembers which run a delivery id started.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCP\ICacheFactory;

/**
 * Bundles the distributed cache and the durable store a delivery id is remembered in.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowWebhookDeliveryStores {

	/**
	 * Bundle the stores.
	 *
	 * @param ICacheFactory                       $caches  Remembers delivery ids when a distributed cache is configured.
	 * @param IdempotentAnswerStoreInterface|null $durable Remembers delivery ids durably when no distributed cache is configured.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function __construct(
		public readonly ICacheFactory $caches,
		public readonly ?IdempotentAnswerStoreInterface $durable=null,
	) {
	}//end __construct()
}//end class
