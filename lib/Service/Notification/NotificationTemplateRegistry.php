<?php

/**
 * OpenRegister NotificationTemplateRegistry.
 *
 * The catalogue of events the platform itself raises, each with a named,
 * editable message template and its variables written down.
 *
 * Two inputs, deliberately separate. The EVENT INVENTORY says what the platform
 * raises and what each event can put in a message; the TEMPLATES say what those
 * messages read like. Keeping them apart is what makes the gap list mean
 * something: an event added to the inventory with no template written for it is
 * named by {@see gaps()}, rather than quietly rendering a generic line that
 * nobody ever notices is generic (design D-5). Derive one list from the other
 * and the gap list can only ever be empty, which is the same as not having one.
 *
 * An administrator's edit lives in app config keyed by event and locale, and
 * wins over the shipped text. Clearing it restores what shipped.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Notification;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\NotificationTemplatesInterface;
use OCA\OpenRegister\Kernel\Contracts\TemplateRendering;
use OCP\IConfig;

/**
 * Lists, renders and edits the templates for platform-raised events.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TemplateCatalogue::platform() is the shipped catalogue, read once per process.
 */
class NotificationTemplateRegistry implements NotificationTemplatesInterface {
	/**
	 * App id used for the config namespace.
	 */
	private const APP_NAME = 'openregister';

	/**
	 * Prefix for an administrator's edit of one event's template.
	 */
	private const KEY_PREFIX = 'notif_tpl/';

	/**
	 * Maximum length of a Nextcloud `appconfig.configkey` value.
	 */
	private const MAX_KEY_LENGTH = 64;

	/**
	 * The locale used when the reader's own is not among a template's.
	 */
	public const DEFAULT_LOCALE = 'en';

	/**
	 * The event inventory this instance answers about.
	 *
	 * @var array<string, array{group: string, variables: array<string, string>}>
	 */
	private array $events;

	/**
	 * The shipped texts this instance answers with.
	 *
	 * @var array<string, array<string, array{subject: string, body: string}>>
	 */
	private array $shipped;

	/**
	 * Constructor.
	 *
	 * The inventory and the texts are injectable so a test can declare an event
	 * nobody wrote a template for and watch the gap list name it — a gap list
	 * that can only ever be empty proves nothing.
	 *
	 * @param IConfig                $config    Nextcloud config, holding administrators' edits.
	 * @param TemplateCatalogue|null $catalogue The inventory and texts, or null for the platform's own.
	 */
	public function __construct(
		private readonly IConfig $config,
		?TemplateCatalogue $catalogue = null,
	) {
		$platform      = TemplateCatalogue::platform();
		$this->events  = ($catalogue->events ?? $platform->events ?? []);
		$this->shipped = ($catalogue->shipped ?? $platform->shipped ?? []);
	}//end __construct()

	/**
	 * Every event, with its template, its variables and where the text came from.
	 *
	 * @return array<int, array<string, mixed>> One entry per event, event name first.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function listAll(): array {
		$rows = [];
		foreach ($this->events as $event => $meta) {
			$rows[] = $this->templateRow(event: (string)$event, meta: $meta);
		}

		return $rows;
	}//end listAll()

	/**
	 * One event with its template, its variables and where the text came from.
	 *
	 * @param string                                                 $event The event name.
	 * @param array{group: string, variables: array<string, string>} $meta  The event's inventory entry.
	 *
	 * @return array<string, mixed> The entry, event name first.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	private function templateRow(string $event, array $meta): array {
		$edited = $this->editedTemplate(event: $event);
		$shipped = ($this->shipped[$event] ?? null);

		return [
			'event' => $event,
			'group' => $meta['group'],
			'variables' => $meta['variables'],
			'shipped' => $shipped,
			'edited' => $edited,
			'template' => ($edited ?? $shipped),
			'source' => $this->sourceOf(edited: $edited, shipped: $shipped),
			// The honest answer to "does this event have anything to say":
			// false is what `gaps()` lists, and what nothing papers over.
			'hasTemplate' => (($edited ?? $shipped) !== null),
		];
	}//end templateRow()

	/**
	 * The events that have no template at all.
	 *
	 * @return array<int, string> The event names, in inventory order.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function gaps(): array {
		$missing = [];
		foreach (array_keys($this->events) as $event) {
			if ($this->templateFor(event: (string)$event) === null) {
				$missing[] = (string)$event;
			}
		}

		return $missing;
	}//end gaps()

	/**
	 * Whether the platform declares this event at all.
	 *
	 * @param string $event The event name.
	 *
	 * @return boolean True when the event is in the inventory.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function knows(string $event): bool {
		return array_key_exists($event, $this->events);
	}//end knows()

	/**
	 * Whether an administrator has changed this event's words.
	 *
	 * Distinct from "has a template": every platform event ships one, and the
	 * question a renderer needs answered is whether somebody replaced it.
	 *
	 * @param string $event The event name.
	 *
	 * @return boolean True when an edit is stored for this event.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function hasEdit(string $event): bool {
		return ($this->editedTemplate(event: $event) !== null);
	}//end hasEdit()

	/**
	 * The template that applies for one event, the edit winning over the shipped text.
	 *
	 * @param string $event The event name.
	 *
	 * @return array<string, array{subject: string, body: string}>|null The per-locale template, or null when there is none.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function templateFor(string $event): ?array {
		return ($this->editedTemplate(event: $event) ?? $this->shipped[$event] ?? null);
	}//end templateFor()

	/**
	 * Render one event's subject and body for a rendering request, or nothing.
	 *
	 * Null, never a generic line, when the event has no template.
	 *
	 * @param TemplateRendering $rendering The event, the reader's locale and the variable values.
	 *
	 * @return array{subject: string, body: string}|null The rendered text, or null when the event has no template.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function renderFor(TemplateRendering $rendering): ?array {
		$template = $this->templateFor(event: $rendering->event);
		if ($template === null) {
			return null;
		}

		$chosen = $this->localised(template: $template, locale: $rendering->locale);
		if ($chosen === null) {
			return null;
		}

		return [
			'subject' => $this->interpolate(template: (string)($chosen['subject'] ?? ''), variables: $rendering->variables),
			'body' => $this->interpolate(template: (string)($chosen['body'] ?? ''), variables: $rendering->variables),
		];
	}//end renderFor()

	/**
	 * The text of a template for a locale: that locale, else the default, else whichever one it has.
	 *
	 * @param array<string, mixed> $template The per-locale template.
	 * @param string|null          $locale   The reader's locale, or null for the default.
	 *
	 * @return array<string, mixed>|null The chosen text, or null when the template holds none.
	 */
	private function localised(array $template, ?string $locale): ?array {
		$chosen = ($template[(string)$locale] ?? $template[self::DEFAULT_LOCALE] ?? null);
		if (is_array($chosen) === false) {
			// A template with locales but not this one and not the default is
			// still a template: take whichever one it does have rather than
			// answering "no template" for text that plainly exists.
			$chosen = reset($template);
		}

		if (is_array($chosen) === false) {
			return null;
		}

		return $chosen;
	}//end localised()

	/**
	 * Record or clear an administrator's edit of one event's template.
	 *
	 * @param string $event The event name.
	 * @param array<string, array{subject: string, body: string}>|null $template The per-locale text, or null to restore what shipped.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the event is not one the platform raises.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-every-platform-event-ships-an-editable-template-req-nrg-006
	 */
	#[\Override]
	public function edit(string $event, ?array $template): void {
		if ($this->knows(event: $event) === false) {
			throw new InvalidArgumentException(sprintf('"%s" is not an event the platform raises.', $event));
		}

		$key = $this->configKey(event: $event);
		if ($template === null) {
			$this->config->deleteAppValue(self::APP_NAME, $key);
			return;
		}

		$clean = $this->cleanTemplate(template: $template);
		if ($clean === []) {
			throw new InvalidArgumentException('A template needs at least one locale with a subject and a body.');
		}

		$this->config->setAppValue(self::APP_NAME, $key, json_encode($clean));
	}//end edit()

	/**
	 * The locales of a template that carry a text, each reduced to a subject and a body.
	 *
	 * @param array $template The template by locale.
	 *
	 * @return array<string, array{subject: string, body: string}> The clean template.
	 */
	private function cleanTemplate(array $template): array {
		$clean = [];
		foreach ($template as $locale => $text) {
			if (is_string($locale) === false || $locale === '' || is_array($text) === false) {
				continue;
			}

			$clean[$locale] = [
				'subject' => (string)($text['subject'] ?? ''),
				'body'    => (string)($text['body'] ?? ''),
			];
		}

		return $clean;
	}//end cleanTemplate()

	/**
	 * Read an administrator's edit, or null when there is none.
	 *
	 * @param string $event The event name.
	 *
	 * @return array<string, array{subject: string, body: string}>|null The edited template.
	 */
	private function editedTemplate(string $event): ?array {
		$raw = $this->config->getAppValue(self::APP_NAME, $this->configKey(event: $event), '');
		if ($raw === '') {
			return null;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false || $decoded === []) {
			return null;
		}

		return $decoded;
	}//end editedTemplate()

	/**
	 * Name where an event's text came from.
	 *
	 * @param array<string, mixed>|null $edited The administrator's edit.
	 * @param array<string, mixed>|null $shipped The shipped text.
	 *
	 * @return string `edited`, `shipped`, or `none`.
	 */
	private function sourceOf(?array $edited, ?array $shipped): string {
		if ($edited !== null) {
			return 'edited';
		}

		if ($shipped !== null) {
			return 'shipped';
		}

		return 'none';
	}//end sourceOf()

	/**
	 * The config key one event's edit is stored under.
	 *
	 * @param string $event The event name.
	 *
	 * @return string The key (<= 64 chars).
	 */
	private function configKey(string $event): string {
		$key = self::KEY_PREFIX . $event;
		if (strlen($key) <= self::MAX_KEY_LENGTH) {
			return $key;
		}

		$hash = substr(hash('sha256', $event), 0, 16);
		$budget = (self::MAX_KEY_LENGTH - strlen(self::KEY_PREFIX) - 1 - strlen($hash));
		return self::KEY_PREFIX . substr($event, 0, max($budget, 0)) . '~' . $hash;
	}//end configKey()

	/**
	 * Substitute `{{name}}` placeholders with the values given.
	 *
	 * A placeholder with no value is left standing rather than blanked, so a
	 * message that is missing something says which thing.
	 *
	 * @param string $template The text.
	 * @param array<string, mixed> $variables The values.
	 *
	 * @return string The rendered text.
	 */
	private function interpolate(string $template, array $variables): string {
		if ($template === '' || $variables === []) {
			return $template;
		}

		return (string)preg_replace_callback(
			'/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/',
			static fn (array $matches): string => self::placeholderValue(matches: $matches, variables: $variables),
			$template
		);
	}//end interpolate()

	/**
	 * The text for one matched placeholder: its value, or the placeholder itself when it has none.
	 *
	 * @param array<int, string>   $matches   The whole placeholder, then the variable name.
	 * @param array<string, mixed> $variables The values.
	 *
	 * @return string The replacement.
	 */
	private static function placeholderValue(array $matches, array $variables): string {
		$value = ($variables[$matches[1]] ?? null);
		if (is_scalar($value) === false) {
			return $matches[0];
		}

		return (string)$value;
	}//end placeholderValue()
}//end class
