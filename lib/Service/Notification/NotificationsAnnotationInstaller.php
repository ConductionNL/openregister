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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookSubscriptionsInterface;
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
	 * @param WebhookSubscriptionsInterface $webhooks The webhook subscriptions the installer upserts.
	 * @param LoggerInterface $logger Logger for installer diagnostics.
	 * @param IUserSession $userSession The user the schema is saved for.
	 * @param IGroupManager $groupManager Says whether that user is an administrator.
	 */
	public function __construct(
		private readonly WebhookSubscriptionsInterface $webhooks,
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
	#[\Override]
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
			$this->installNotification(schemaSlug: $schemaSlug, name: (string)$name, spec: $spec);
		}
	}//end installSchema()

	/**
	 * Upsert the Webhook of one declared notification, when it declares a persistent one and this save may write it.
	 *
	 * @param string $schemaSlug The schema's slug, or its id.
	 * @param string $name       The notification's name.
	 * @param mixed  $spec       The declared notification.
	 *
	 * @return void
	 */
	private function installNotification(string $schemaSlug, string $name, mixed $spec): void {
		$hook = self::persistentHook(spec: $spec);
		if ($hook === null) {
			return;
		}

		if ($this->mayWriteWebhooks() === false) {
			$this->logger->warning(
				sprintf('[NotificationsAnnotationInstaller] skipped Webhook for "%s": only an administrator installs webhooks', $name)
			);
			return;
		}

		$this->upsertWebhook(webhookName: sprintf('or-notif-%s-%s', $schemaSlug, $name), hookSpec: $hook);
	}//end installNotification()

	/**
	 * The persistent webhook a notification declares: on the webhook channel, marked persistent, with a valid URL.
	 *
	 * @param mixed $spec The declared notification.
	 *
	 * @return array<mixed>|null The webhook block, or null when the notification declares none to install.
	 */
	private static function persistentHook(mixed $spec): ?array {
		if (self::declaresWebhookChannel(spec: $spec) === false) {
			return null;
		}

		$hook = ($spec['webhook'] ?? null);
		if (self::isPersistentWithUrl(hook: $hook) === false) {
			return null;
		}

		return $hook;
	}//end persistentHook()

	/**
	 * Whether a declared notification names the webhook channel.
	 *
	 * @param mixed $spec The declared notification.
	 *
	 * @return bool
	 */
	private static function declaresWebhookChannel(mixed $spec): bool {
		return is_array($spec) === true && in_array('webhook', (array)($spec['channels'] ?? []), true) === true;
	}//end declaresWebhookChannel()

	/**
	 * Whether a webhook block is marked persistent and carries a valid URL.
	 *
	 * @param mixed $hook The webhook block.
	 *
	 * @return bool
	 */
	private static function isPersistentWithUrl(mixed $hook): bool {
		return is_array($hook) === true && ($hook['persistent'] ?? false) === true && self::hasValidUrl(hook: $hook) === true;
	}//end isPersistentWithUrl()

	/**
	 * Whether a webhook block carries a valid URL.
	 *
	 * @param array<mixed> $hook The webhook block.
	 *
	 * @return bool
	 */
	private static function hasValidUrl(array $hook): bool {
		$url = (string)($hook['url'] ?? '');
		return $url !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false;
	}//end hasValidUrl()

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
			$this->writeWebhook(webhookName: $webhookName, hookSpec: $hookSpec);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationsAnnotationInstaller] upsert "%s" failed: %s', $webhookName, $e->getMessage())
			);
		}
	}//end upsertWebhook()

	/**
	 * Create the Webhook row, or update the one that already carries this name.
	 *
	 * @param string               $webhookName The row's unique name.
	 * @param array<string, mixed> $hookSpec    The `webhook` sub-document of the annotation.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the row cannot be read or written.
	 */
	private function writeWebhook(string $webhookName, array $hookSpec): void {
		$existing = $this->findByName(name: $webhookName);
		$payload  = $this->webhookPayload(webhookName: $webhookName, hookSpec: $hookSpec);
		if ($existing === null) {
			$this->createWebhook(webhookName: $webhookName, payload: $payload);
			return;
		}

		$this->webhooks->resubscribe(webhookId: (int) $existing['id'], definition: $payload);
		$this->logger->info(
			sprintf('[NotificationsAnnotationInstaller] updated Webhook "%s"', $webhookName)
		);
	}//end writeWebhook()

	/**
	 * Create a new Webhook row under a fresh uuid.
	 *
	 * @param string               $webhookName The row's unique name.
	 * @param array<string, mixed> $payload     The row's fields.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 */
	private function createWebhook(string $webhookName, array $payload): void {
		$payload['uuid'] = (string)\Symfony\Component\Uid\Uuid::v4();
		$this->webhooks->subscribe(definition: $payload);
		$this->logger->info(
			sprintf('[NotificationsAnnotationInstaller] created Webhook "%s"', $webhookName)
		);
	}//end createWebhook()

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

		return [
			'name' => $webhookName,
			'url' => (string)$hookSpec['url'],
			'method' => strtoupper((string)($hookSpec['method'] ?? 'POST')),
			'events' => json_encode($events),
			'headers' => self::encodedHeaders(hookSpec: $hookSpec),
			'secret' => self::secretOf(hookSpec: $hookSpec),
			'enabled' => true,
			'retryPolicy' => 'exponential',
			'maxRetries' => 5,
			'timeout' => 5,
		];
	}//end webhookPayload()

	/**
	 * The spec's headers as JSON, or null when it declares none.
	 *
	 * @param array<string, mixed> $hookSpec The `webhook` sub-document of the annotation.
	 *
	 * @return string|false|null The encoded headers.
	 */
	private static function encodedHeaders(array $hookSpec): string|false|null {
		$headers = (array)($hookSpec['headers'] ?? []);
		if (count($headers) > 0) {
			return json_encode($headers);
		}

		return null;
	}//end encodedHeaders()

	/**
	 * The spec's secret, or null when it is not a non-empty string.
	 *
	 * @param array<string, mixed> $hookSpec The `webhook` sub-document of the annotation.
	 *
	 * @return string|null The secret.
	 */
	private static function secretOf(array $hookSpec): ?string {
		$secret = ($hookSpec['secret'] ?? null);
		if (is_string($secret) === true && $secret !== '') {
			return $secret;
		}

		return null;
	}//end secretOf()

	/**
	 * Look up an existing Webhook row by its unique name.
	 *
	 * @param string $name The webhook's `name` field.
	 *
	 * @return array<string, mixed>|null The matching subscription, or null when none is found.
	 */
	private function findByName(string $name): ?array {
		try {
			foreach ($this->webhooks->subscriptions() as $subscription) {
				if (($subscription['name'] ?? null) === $name) {
					return $subscription;
				}
			}
		} catch (\Throwable $e) {
			// Fall through: treat as not-found.
		}

		return null;
	}//end findByName()
}//end class
