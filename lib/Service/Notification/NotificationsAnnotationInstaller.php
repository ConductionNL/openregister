<?php

/**
 * OpenRegister NotificationsAnnotationInstaller
 *
 * Runs at schema-save time. For every notification declared in
 * x-openregister-notifications with `webhook.persistent: true`,
 * upserts a Webhook entity so the existing WebhookService delivery
 * pipeline (retry, HMAC, dead-letter, multi-tenancy) handles
 * dispatch instead of the inline fire-and-forget POST.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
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

namespace OCA\OpenRegister\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Installer service. Subscribes to SchemaCreated/UpdatedEvent and
 * synchronises Webhook entities for declared persistent webhooks.
 *
 * @template-implements IEventListener<SchemaCreatedEvent|SchemaUpdatedEvent>
 */
class NotificationsAnnotationInstaller implements IEventListener, NotificationsAnnotationInstallerInterface {
	/**
	 * Constructor.
	 *
	 * @param WebhookMapperInterface $webhookMapper Mapper used to upsert Webhook rows.
	 * @param LoggerInterface $logger Logger for installer diagnostics.
	 * @param IUserSession $userSession The user the schema is saved for.
	 * @param IGroupManager $groupManager Says whether that user is an administrator.
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhookMapper,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * Listener entry point: dispatches schema-saved events to the installer.
	 *
	 * @param Event $event The event carrying the saved schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-5
	 */
	public function handle(Event $event): void {
		$schema = null;
		if (method_exists($event, 'getSchema') === true) {
			$schema = $event->getSchema();
		} elseif (method_exists($event, 'getNewSchema') === true) {
			$schema = $event->getNewSchema();
		}

		if (($schema instanceof Schema) === false) {
			return;
		}

		$this->installSchema(schema: $schema);
	}//end handle()

	/**
	 * Upsert a Webhook entity for every declared persistent webhook.
	 *
	 * @param Schema $schema The schema whose annotations should be installed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-5
	 */
	public function installSchema(Schema $schema): void {
		$config = ($schema->getConfiguration() ?? []);
		$notifications = ($config['x-openregister-notifications'] ?? null);
		if (is_array($notifications) === false) {
			return;
		}

		$schemaSlug = (string)($schema->getSlug() ?? $schema->getId());

		foreach ($notifications as $name => $spec) {
			$hook = self::persistentHook(spec: $spec);
			if ($hook === null) {
				continue;
			}

			if ($this->mayWriteWebhooks() === false) {
				$this->logger->warning(
					sprintf('[NotificationsAnnotationInstaller] skipped Webhook for "%s": only an administrator installs webhooks', (string)$name)
				);
				continue;
			}

			$this->upsertWebhook(
				webhookName: sprintf('or-notif-%s-%s', $schemaSlug, (string)$name),
				hookSpec: $hook
			);
		}//end foreach
	}//end installSchema()

	/**
	 * The persistent webhook a notification declares: on the webhook channel, marked persistent, with a valid URL.
	 *
	 * @param mixed $spec The declared notification.
	 *
	 * @return array<mixed>|null The webhook block, or null when the notification declares none to install.
	 */
	private static function persistentHook(mixed $spec): ?array {
		if (is_array($spec) === false || in_array('webhook', (array)($spec['channels'] ?? []), true) === false) {
			return null;
		}

		$hook = ($spec['webhook'] ?? null);
		if (is_array($hook) === false || ($hook['persistent'] ?? false) !== true) {
			return null;
		}

		$url = (string)($hook['url'] ?? '');
		if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return null;
		}

		return $hook;
	}//end persistentHook()

	/**
	 * Whether this save may write instance webhooks: as an administrator, or without a signed-in user.
	 *
	 * A run without a user is the app itself (install, repair, background
	 * import). Webhooks direct outbound requests from the server, so a
	 * signed-in user who is not an administrator writes none, the same rule
	 * the webhook routes apply.
	 *
	 * @return bool
	 */
	private function mayWriteWebhooks(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return true;
		}

		return $this->groupManager->isAdmin($user->getUID()) === true;
	}//end mayWriteWebhooks()

	/**
	 * Upsert a single Webhook row from one notification's `webhook` spec.
	 *
	 * @param string $webhookName The row's unique name, `or-notif-<schema slug>-<notification name>`.
	 * @param array<string, mixed> $hookSpec The `webhook` sub-document of the annotation.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function upsertWebhook(string $webhookName, array $hookSpec): void {
		try {
			$existing = $this->findByName(name: $webhookName);
			$payload = $this->webhookPayload(webhookName: $webhookName, hookSpec: $hookSpec);

			if ($existing === null) {
				$payload['uuid'] = (string)\Symfony\Component\Uid\Uuid::v4();
				$this->webhookMapper->createFromArray($payload);
				$this->logger->info(
					sprintf('[NotificationsAnnotationInstaller] created Webhook "%s"', $webhookName)
				);
				return;
			}

			$this->webhookMapper->updateFromArray($existing->getId(), $payload);
			$this->logger->info(
				sprintf('[NotificationsAnnotationInstaller] updated Webhook "%s"', $webhookName)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationsAnnotationInstaller] upsert "%s" failed: %s', $webhookName, $e->getMessage())
			);
		}//end try
	}//end upsertWebhook()

	/**
	 * The Webhook row's fields for one notification's `webhook` spec.
	 *
	 * @param string $webhookName The row's unique name.
	 * @param array<string, mixed> $hookSpec The `webhook` sub-document of the annotation.
	 *
	 * @return array<string, mixed> The fields to create or update the row with.
	 */
	private function webhookPayload(string $webhookName, array $hookSpec): array {
		$events = (array)($hookSpec['events'] ?? ['ObjectUpdatedEvent', 'ObjectTransitionedEvent']);
		$headers = (array)($hookSpec['headers'] ?? []);
		$secret = ($hookSpec['secret'] ?? null);

		$headersEncoded = null;
		if (count($headers) > 0) {
			$headersEncoded = json_encode($headers);
		}

		$secretValue = null;
		if (is_string($secret) === true && $secret !== '') {
			$secretValue = $secret;
		}

		return [
			'name' => $webhookName,
			'url' => (string)$hookSpec['url'],
			'method' => strtoupper((string)($hookSpec['method'] ?? 'POST')),
			'events' => json_encode($events),
			'headers' => $headersEncoded,
			'secret' => $secretValue,
			'enabled' => true,
			'retryPolicy' => 'exponential',
			'maxRetries' => 5,
			'timeout' => 5,
		];
	}//end webhookPayload()

	/**
	 * Look up an existing Webhook row by its unique name.
	 *
	 * @param string $name The webhook's `name` field.
	 *
	 * @return Webhook|null The matching webhook, or null when none is found.
	 */
	private function findByName(string $name): ?Webhook {
		try {
			$matches = $this->webhookMapper->findAll(ListQuery::unbounded(filters: ['name' => $name]));
			foreach ($matches as $w) {
				if ($w->getName() === $name) {
					return $w;
				}
			}
		} catch (\Throwable $e) {
			// Fall through: treat as not-found.
		}

		return null;
	}//end findByName()
}//end class
