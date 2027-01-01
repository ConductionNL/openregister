<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\E2eWebhookEvents\Controller;

use OCA\E2eWebhookEvents\Event\ParcelDeliveredEvent;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IRequest;

/**
 * Dispatches the app's event, as the app would when a parcel is delivered.
 * Admin only (no NoAdminRequired attribute).
 */
class FireController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IEventDispatcher $dispatcher,
	) {
		parent::__construct($appName, $request);
	}

	#[NoCSRFRequired]
	public function deliver(string $parcel): JSONResponse {
		$this->dispatcher->dispatchTyped(new ParcelDeliveredEvent($parcel));

		return new JSONResponse(['dispatched' => $parcel]);
	}
}
