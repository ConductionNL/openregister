<?php

/**
 * OpenRegister webhook refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\Outbound\OutboundAllowlist;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Refuses a webhook route: a destination off the allowlist, a webhook that is not the caller's, one that does not exist.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookRefusals {
	use WebhookRepliesTrait;

	/**
	 * Webhook mapper.
	 *
	 * @var WebhookMapperInterface
	 */
	private readonly WebhookMapperInterface $webhookMapper;

	/**
	 * Logs a failure and answers it.
	 *
	 * @var WebhookFailures
	 */
	private readonly WebhookFailures $failures;

	/**
	 * Where a webhook may deliver to; null when not wired.
	 *
	 * @var OutboundAllowlist
	 */
	private readonly ?OutboundAllowlist $allowlist;

	/**
	 * Constructor.
	 *
	 * @param WebhookAccess              $access   Who is calling.
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(
		private readonly WebhookAccess $access,
		WebhooksControllerServices $services,
	) {
		$this->webhookMapper = $services->mappers->webhookMapper;
		$this->failures = new WebhookFailures(services: $services);
		$this->allowlist = $services->allowlist;
	}//end __construct()

	/**
	 * The 422 a destination outside the administered outbound allowlist is refused with, or null.
	 *
	 * Checked at save, so the person who typed the destination hears it while
	 * they are still there, not a delivery job at night (D-C40-3).
	 *
	 * @param mixed $url The destination as sent.
	 *
	 * @return JSONResponse|null The refusal naming the allowlist, or null when admitted.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-its-own-rate-limit-and-outbound-destinations-are-allowlisted-req-sat-005
	 */
	public function destinationRefused(mixed $url): ?JSONResponse {
		if ($this->allowlist === null) {
			return null;
		}

		$destination = '';
		if (is_string($url) === true) {
			$destination = $url;
		}

		$refusal = $this->allowlist->refusal(url: $destination);
		if ($refusal === null) {
			return null;
		}

		return new JSONResponse(data: ['error' => 'url: ' . $refusal, 'field' => 'url'], statusCode: 422);
	}//end destinationRefused()

	/**
	 * Why the caller may not reach this webhook, or null when they may.
	 *
	 * An administrator always may. Anyone without `webhook.own` gets 403, as
	 * before owned webhooks; a holder of the right gets 404 for a webhook
	 * they do not own, so ids cannot be probed.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function ownedRefusal(int $id): ?JSONResponse {
		if ($this->access->isCurrentUserAdmin() === true) {
			return null;
		}

		if ($this->access->callerMayOwn() === false) {
			return self::forbiddenResponse();
		}

		return $this->unownedRefusal(id: $id);
	}//end ownedRefusal()

	/**
	 * The 404 for a webhook the caller holding `webhook.own` does not own, or
	 * that does not exist; null when it is theirs.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	private function unownedRefusal(int $id): ?JSONResponse {
		$webhook = $this->webhookOrRefusal(id: $id);
		if ($webhook instanceof JSONResponse) {
			return $webhook;
		}

		if ($this->access->mayManage(webhook: $webhook) === false) {
			return self::webhookNotFound();
		}

		return null;
	}//end unownedRefusal()

	/**
	 * The webhook with this id, or the 404 / logged 500 that answers for it.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return Webhook|JSONResponse The webhook, or the refusal.
	 */
	public function webhookOrRefusal(int $id): Webhook|JSONResponse {
		try {
			return $this->webhookMapper->find($id);
		} catch (DoesNotExistException $e) {
			return self::webhookNotFound();
		} catch (\Exception $e) {
			$this->failures->logged(message: '[WebhooksController] Error retrieving webhook: ' . $e->getMessage(), context: ['id' => $id]);

			return $this->failures->answered(data: ['error' => 'Failed to retrieve webhook']);
		}
	}//end webhookOrRefusal()
}//end class
