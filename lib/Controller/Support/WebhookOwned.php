<?php

/**
 * OpenRegister webhook owned writes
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
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Lists, creates and changes the webhooks a non-admin owner holds the right to.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookOwned {
	use WebhookRepliesTrait;

	/**
	 * Webhook mapper.
	 *
	 * @var WebhookMapperInterface
	 */
	private readonly WebhookMapperInterface $webhookMapper;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Owned-webhook rights; null when not wired.
	 *
	 * @var WebhookOwnership
	 */
	private readonly ?WebhookOwnership $ownership;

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
		$this->logger = $services->mappers->logger;
		$this->ownership = $services->ownership;
	}//end __construct()

	/**
	 * The page of the caller's own webhooks the request asks for.
	 *
	 * @param array<string, mixed> $params The request's query parameters.
	 *
	 * @return array{results: list<mixed>, total: int} The page and the number owned.
	 */
	public function ownedPage(array $params): array {
		$listPage = new RequestListPage(params: $params);
		$owned    = $this->webhookMapper->findOwnedBy(uid: $this->callerUid());
		$page     = array_slice($owned, ($listPage->offset() ?? 0), $listPage->limit());

		return [
			'results' => array_map(fn ($webhook) => $webhook->jsonSerialize(), $page),
			'total' => count($owned),
		];
	}//end ownedPage()

	/**
	 * Create a webhook owned by the caller, after its subscription is checked.
	 *
	 * The owner is the caller, whatever the body says; the organisation is the
	 * active one, set by the mapper.
	 *
	 * @param array<string, mixed> $data The webhook, without internal keys, id or organisation.
	 *
	 * @return JSONResponse 201, or 422 naming the refused field.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function createOwned(array $data): JSONResponse {
		$uid = $this->callerUid();
		unset($data['owner']);
		if ($this->ownership === null || $uid === '') {
			return self::forbiddenResponse();
		}

		$checked = $this->ownership->validator->checkCreate(data: $data, owner: $uid);
		if ($checked['refusal'] !== null) {
			return self::ownedWebhookRefused(refusal: $checked['refusal']);
		}

		$webhook = $this->webhookMapper->createOwnedFromArray(data: $checked['data'], owner: $uid);
		$this->logOwnedCreated(webhook: $webhook, owner: $uid);

		return new JSONResponse(data: $webhook, statusCode: 201);
	}//end createOwned()

	/**
	 * Log that an owned webhook was created, naming it and its owner.
	 *
	 * @param Webhook $webhook The webhook.
	 * @param string  $owner   Its owner.
	 *
	 * @return void
	 */
	private function logOwnedCreated(Webhook $webhook, string $owner): void {
		$this->logger->info(
			message: '[WebhooksController] Owned webhook created',
			context: ['file' => __FILE__, 'line' => __LINE__, 'id' => $webhook->getId(), 'owner' => $owner]
		);
	}//end logOwnedCreated()

	/**
	 * The update data for an owned webhook, checked; for any other webhook as given.
	 *
	 * The owner and organisation never change through an update. The
	 * subscription the webhook will have after the update is checked as the
	 * owner's, whoever edits it.
	 *
	 * @param int                  $id   The webhook id.
	 * @param array<string, mixed> $data The update.
	 *
	 * @return array<string, mixed>|JSONResponse The data to store, or the 422 refusing it.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-is-limited-to-object-events-in-one-scope
	 */
	public function ownedUpdate(int $id, array $data): array|JSONResponse {
		if ($this->access->isCurrentUserAdmin() === false) {
			unset($data['organisation']);
		}

		unset($data['owner']);
		if ($this->ownership === null) {
			return $data;
		}

		$webhook = $this->webhookMapper->find($id);
		if (trim((string)$webhook->getOwner()) === '') {
			return $data;
		}

		return $this->checkedOwnedUpdate(webhook: $webhook, data: $data);
	}//end ownedUpdate()

	/**
	 * Check an owned webhook's subscription as it would be after the update, and keep the
	 * filters the check settled on.
	 *
	 * @param Webhook              $webhook The owned webhook.
	 * @param array<string, mixed> $data    The update.
	 *
	 * @return array<string, mixed>|JSONResponse The update, or the 422 refusal.
	 */
	private function checkedOwnedUpdate(Webhook $webhook, array $data): array|JSONResponse {
		$after   = [
			'events' => ($data['events'] ?? $webhook->getEventsArray()),
			'filters' => ($data['filters'] ?? $webhook->getFiltersArray()),
			'configuration' => ($data['configuration'] ?? $webhook->getConfigurationArray()),
		];
		$owner   = trim((string)$webhook->getOwner());
		$checked = $this->ownership->validator->checkUpdate(data: $after, owner: $owner);
		if ($checked['refusal'] !== null) {
			return self::ownedWebhookRefused(refusal: $checked['refusal']);
		}

		$data['filters'] = $checked['data']['filters'];

		return $data;
	}//end checkedOwnedUpdate()

	/**
	 * The signed-in user's id, or an empty string without one.
	 *
	 * @return string
	 */
	private function callerUid(): string {
		return (string)$this->access->caller()?->getUID();
	}//end callerUid()
}//end class
