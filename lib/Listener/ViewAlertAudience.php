<?php

/**
 * Who a view alert reaches: the resolved recipients, re-checked against who may still read the view.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;

/**
 * Who a view alert reaches: the resolved recipients, re-checked against who may still read the view.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */
final readonly class ViewAlertAudience {
	/**
	 * Bundle the services.
	 *
	 * @param MessageAudienceInterface $recipients The Notifications audience port (recipient resolution).
	 * @param ViewerReachInterface $viewers Re-checks at send time that a recipient may still read the view.
	 */
	public function __construct(
		public MessageAudienceInterface $recipients,
		public ViewerReachInterface $viewers,
	) {
	}//end __construct()
}//end class
