<?php

/**
 * OpenRegister NotificationChannelTargetValidator
 *
 * Schema-save validation for the settings a notification rule's webhook or Talk channel needs.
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

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * Validates the `webhook` and `talk` blocks a rule needs when it declares those channels.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class NotificationChannelTargetValidator {

	/**
	 * Every diagnostic this class reports: fault => [error code, sprintf format].
	 */
	private const FAULTS = [
		'webhook-no-url' => [
			'notification-webhook-no-url',
			'Notification "%s" declares the `webhook` channel but webhook.url is missing or malformed.',
		],
		'talk-no-token'  => [
			'notification-talk-no-token',
			'Notification "%s" declares the `talk` channel but talk.token is missing or not a string.',
		],
	];

	/**
	 * Errors for the settings a declared `webhook` or `talk` channel needs.
	 *
	 * @param string               $name The rule key.
	 * @param array<string, mixed> $spec The rule declaration.
	 *
	 * @return array<int, array{code: string, message: string}>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function validate(string $name, array $spec): array {
		$channels = $this->channelsOf(spec: $spec);
		$errors   = [];
		if (in_array('webhook', $channels, true) === true && $this->isWebhookUrlMissing(hook: ($spec['webhook'] ?? null)) === true) {
			$errors[] = $this->fault(fault: 'webhook-no-url', name: $name);
		}

		if (in_array('talk', $channels, true) === true && $this->isTalkTokenMissing(talk: ($spec['talk'] ?? null)) === true) {
			$errors[] = $this->fault(fault: 'talk-no-token', name: $name);
		}

		return $errors;
	}//end validate()

	/**
	 * The channels a rule declares, or none when `channels` is not a list.
	 *
	 * @param array<string, mixed> $spec The rule declaration.
	 *
	 * @return array<int|string, mixed>
	 */
	private function channelsOf(array $spec): array {
		$channels = ($spec['channels'] ?? []);
		if (is_array($channels) === false) {
			return [];
		}

		return $channels;
	}//end channelsOf()

	/**
	 * One error as the annotation reports it.
	 *
	 * @param string $fault A key of self::FAULTS.
	 * @param string $name  The rule key.
	 *
	 * @return array{code: string, message: string}
	 */
	private function fault(string $fault, string $name): array {
		[$code, $format] = self::FAULTS[$fault];

		return ['code' => $code, 'message' => sprintf($format, $name)];
	}//end fault()

	/**
	 * Whether a `webhook` block lacks a valid absolute http or https `url`.
	 *
	 * A non-persistent block may name a `urlField` instead: the property of the
	 * object that fired which holds the URL, checked when the rule fires. A
	 * persistent block always needs a fixed `url`, because its Webhook entity is
	 * provisioned once, before any object exists.
	 *
	 * @param mixed $hook The declared webhook block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-webhook-rule-may-take-its-url-from-the-object-req-nrg-020
	 */
	private function isWebhookUrlMissing(mixed $hook): bool {
		if (is_array($hook) === false) {
			return true;
		}

		if (array_key_exists('urlField', $hook) === true && empty($hook['url']) === true) {
			return $this->isUrlFieldInvalid(hook: $hook);
		}

		return $this->isHttpUrl(url: ($hook['url'] ?? null)) === false;
	}//end isWebhookUrlMissing()

	/**
	 * Whether a value is a valid absolute http or https URL.
	 *
	 * @param mixed $url The declared `url`.
	 *
	 * @return bool
	 */
	private function isHttpUrl(mixed $url): bool {
		if (is_string($url) === false || $url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}

		$scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
		return in_array($scheme, ['http', 'https'], true);
	}//end isHttpUrl()

	/**
	 * Whether a `webhook` block's `urlField` is not a plain property name, or the block is persistent.
	 *
	 * @param array<string, mixed> $hook The declared webhook block, which names a `urlField` and no `url`.
	 *
	 * @return bool
	 */
	private function isUrlFieldInvalid(array $hook): bool {
		return is_string($hook['urlField']) === false
			|| preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', trim($hook['urlField'])) !== 1
			|| ($hook['persistent'] ?? false) === true;
	}//end isUrlFieldInvalid()

	/**
	 * Whether a `talk` block lacks a string `token`.
	 *
	 * @param mixed $talk The declared talk block.
	 *
	 * @return bool
	 */
	private function isTalkTokenMissing(mixed $talk): bool {
		if (is_array($talk) === false) {
			return true;
		}

		return empty($talk['token']) === true || is_string($talk['token']) === false;
	}//end isTalkTokenMissing()

}//end class
