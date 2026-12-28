<?php

/**
 * RecipientKindAnswer: what one recipient will get for one notification kind.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-administrator-can-read-what-one-recipient-will-get-for-one-kind-req-nkf-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The answer to "why did this person (not) get the message": for one user and
 * one declared notification, the channels that will be used, the layer that
 * decided them, whether an administrator forced them and why, and whether the
 * kind is internal only.
 *
 * It composes the two readings that already exist rather than adding a third:
 * the preference merge ({@see NotificationPreferenceServiceInterface::resolve()},
 * schema default, group default, user override) and the administrator's layer
 * above it ({@see ForcedChannelPolicy::decide()}). A user with an account is
 * inside the organisation, so the audience is internal (design D-3).
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-administrator-can-read-what-one-recipient-will-get-for-one-kind-req-nkf-003
 */
class RecipientKindAnswer {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface                  $schemaMapper The schemas that declare notifications.
	 * @param NotificationPreferenceServiceInterface $preferences  The preference merge.
	 * @param ForcedChannelPolicy                    $policy       The administrator's layer above it.
	 * @param LoggerInterface                        $logger       The logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly NotificationPreferenceServiceInterface $preferences,
		private readonly ForcedChannelPolicy $policy,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The answer for one user and one notification, or null when no schema
	 * with that slug declares that notification.
	 *
	 * @param string             $userId          The recipient's user id.
	 * @param string             $schemaSlug      The schema that declares the notification.
	 * @param string             $notificationKey The notification's key in `x-openregister-notifications`.
	 * @param array<int, string> $scopes          Scopes to read the preference in, narrowest first.
	 *
	 * @return array<string, mixed>|null The answer (user, schema, notification, enabled, channels, layer,
	 *                                   forced, reason, internalOnly, refusal, layers), or null.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-an-administrator-can-read-what-one-recipient-will-get-for-one-kind-req-nkf-003
	 */
	public function answer(string $userId, string $schemaSlug, string $notificationKey, array $scopes = []): ?array {
		$declaration = $this->declaration(schemaSlug: $schemaSlug, notificationKey: $notificationKey);
		if ($declaration === null) {
			return null;
		}

		$topic      = new PreferenceTopic(schemaSlug: $schemaSlug, notificationKey: $notificationKey, scopes: $scopes);
		$resolution = new PreferenceResolution(schemaDefault: $declaration, userId: $userId, topic: $topic);
		$preference = new KindPreference(resolved: $this->preferences->resolve(resolution: $resolution), declaration: $declaration);

		return $this->decided(resolution: $resolution, preference: $preference);
	}//end answer()

	/**
	 * The forced-channel policy's decision for an internal recipient, laid out as the answer array.
	 *
	 * @param PreferenceResolution $resolution Who and what was asked about.
	 * @param KindPreference       $preference The merged preference and the notification's declaration.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function decided(PreferenceResolution $resolution, KindPreference $preference): array {
		$decision = $this->policy->decide(preference: $preference, audience: RecipientAudience::Internal);

		return array_merge(
			[
				'user' => $resolution->userId,
				'schema' => $resolution->topic->schemaSlug,
				'notification' => $resolution->topic->notificationKey,
			],
			$this->decisionFields(decision: $decision, preference: $preference)
		);
	}//end decided()

	/**
	 * The answer's fields that come from the policy's decision and the merged preference.
	 *
	 * @param array<string, mixed> $decision   The forced-channel policy's decision.
	 * @param KindPreference       $preference The merged preference and the notification's declaration.
	 *
	 * @return array<string, mixed> The fields, in answer order.
	 */
	private function decisionFields(array $decision, KindPreference $preference): array {
		return [
			'enabled' => $decision['enabled'],
			'channels' => $decision['channels'],
			'layer' => $decision['layer'],
			'forced' => $decision['forced'],
			'reason' => $decision['reason'],
			'internalOnly' => (($preference->declaration[ForcedChannelPolicy::INTERNAL_ONLY] ?? false) === true),
			'refusal' => $decision['refusal'],
			'layers' => ($preference->resolved['layers'] ?? []),
		];
	}//end decisionFields()

	/**
	 * The declaration of one notification on the first schema with the slug.
	 *
	 * @param string $schemaSlug      The schema slug.
	 * @param string $notificationKey The notification key.
	 *
	 * @return array<string, mixed>|null The declaration, or null.
	 */
	private function declaration(string $schemaSlug, string $notificationKey): ?array {
		foreach ($this->schemasWithSlug(slug: $schemaSlug) as $schema) {
			$declared = ((($schema->getConfiguration() ?? [])['x-openregister-notifications'] ?? [])[$notificationKey] ?? null);
			if (is_array($declared) === true) {
				return $declared;
			}
		}

		return null;
	}//end declaration()

	/**
	 * The schemas whose slug (or, without one, id) is the given slug, in mapper order.
	 *
	 * A failing schema enumeration is logged and reads as no schemas.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int|string, Schema> The matching schemas.
	 */
	private function schemasWithSlug(string $slug): array {
		try {
			$schemas = $this->schemaMapper->findAll();
		} catch (Throwable $e) {
			$this->logger->warning('[RecipientKindAnswer] schema enumeration failed: ' . $e->getMessage());
			return [];
		}

		return array_filter(
			array: $schemas,
			callback: static fn (mixed $schema): bool => $schema instanceof Schema === true && (string)($schema->getSlug() ?? $schema->getId()) === $slug
		);
	}//end schemasWithSlug()
}//end class
