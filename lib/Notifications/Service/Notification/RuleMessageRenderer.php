<?php

/**
 * RuleMessageRenderer: the subject and body text of a notification rule.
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
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCP\App\IAppManager;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;

/**
 * Picks a rule's template for a language and interpolates it.
 *
 * A template is a plain string or a map keyed by ISO 639-1 code with an
 * optional `defaultLocale`. New locales beyond NL/EN just need to be added to
 * the schema annotation; no code change is required. A map that does not carry
 * the recipient's language but carries `en` first asks OpenRegister's l10n
 * catalogue for that language, so a language with a catalogue (or a theme
 * override) works without editing every schema.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class RuleMessageRenderer {

	/**
	 * Constructor.
	 *
	 * @param NotificationTemplating $templating The dialect's placeholder evaluator.
	 * @param array<int, string>     $languages  The register's languages, default first.
	 * @param IAppManager|null       $appManager App manager for the auto-derived body.
	 * @param LoggerInterface        $logger     The logger.
	 * @param IFactory|null          $l10n       The l10n factory for the catalogue fallback; null skips it.
	 */
	public function __construct(
		private readonly NotificationTemplating $templating,
		private readonly array $languages,
		private readonly ?IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly ?IFactory $l10n = null,
	) {
	}//end __construct()

	/**
	 * The subject; the rule name when no template is usable.
	 *
	 * @param MessageTarget $target The firing and language.
	 *
	 * @return string
	 */
	public function subject(MessageTarget $target): string {
		$text = $this->rendered(template: $target->firing->subjectTemplate(), target: $target);

		return ($text ?? $target->firing->ruleId);
	}//end subject()

	/**
	 * The body of a rule, distinct from the title.
	 *
	 * The rule's `message` template when it declares one. Without one the body
	 * is "Open in {AppName}." for a rule with actions, in the recipient's
	 * language when the catalogue has it, and empty otherwise.
	 *
	 * @param MessageTarget $target The firing and language.
	 *
	 * @return string The body, or '' for the empty back-compat body.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function body(MessageTarget $target): string {
		$firing = $target->firing;
		if (self::declaresTemplate(template: $firing->messageTemplate()) === true) {
			return $this->declaredBody(target: $target);
		}

		if (count($firing->actions) === 0) {
			return '';
		}

		return $this->openInApp(app: $this->appDisplayName(app: $firing->originApp), locale: $target->locale);
	}//end body()

	/**
	 * "Open in {AppName}." in the recipient's language; English without a
	 * language, without a factory, or when the catalogue lookup fails.
	 *
	 * @param string      $app    The app's display name.
	 * @param string|null $locale The recipient's language.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function openInApp(string $app, string|null $locale): string {
		if ($this->l10n !== null && $locale !== null && $locale !== '') {
			try {
				return $this->l10n->get('openregister', $locale)->t('Open in %s.', [$app]);
			} catch (\Throwable $e) {
				$this->logger->debug(
					sprintf('[AnnotationNotificationDispatcher] l10n lookup for the body failed: %s', $e->getMessage())
				);
			}
		}

		return sprintf('Open in %s.', $app);
	}//end openInApp()

	/**
	 * The body the rule's own `message` template gives, '' when it gives none.
	 *
	 * @param MessageTarget $target The firing and language.
	 *
	 * @return string
	 */
	public function declaredBody(MessageTarget $target): string {
		return ($this->rendered(template: $target->firing->messageTemplate(), target: $target) ?? '');
	}//end declaredBody()

	/**
	 * Whether a `message` value is a template at all.
	 *
	 * @param mixed $template The value.
	 *
	 * @return bool
	 */
	private static function declaresTemplate(mixed $template): bool {
		return (is_string($template) === true && $template !== '')
			|| (is_array($template) === true && $template !== []);
	}//end declaresTemplate()

	/**
	 * The template for the target's language, interpolated, null when there is none.
	 *
	 * @param mixed         $template The raw value.
	 * @param MessageTarget $target   The firing and language.
	 *
	 * @return string|null
	 */
	private function rendered(mixed $template, MessageTarget $target): ?string {
		$text = $this->pick(template: $template, target: $target);
		if ($text === null) {
			return null;
		}

		return $this->templating->render(
			template: $text,
			values: new PlaceholderValues(
				data: $target->firing->data,
				context: $target->firing->context,
				languages: array_merge([$target->locale], $this->languages)
			)
		);
	}//end rendered()

	/**
	 * The text of a template for the target's language.
	 *
	 * @param mixed         $template The raw value.
	 * @param MessageTarget $target   The firing and language.
	 *
	 * @return string|null
	 */
	private function pick(mixed $template, MessageTarget $target): string|null {
		if (is_array($template) === true) {
			return ($this->catalogueText(map: $template, locale: $target->locale)
				?? self::pickFromMap(map: $template, locale: $target->locale));
		}

		if (is_string($template) === true && $template !== '') {
			return $template;
		}

		return null;
	}//end pick()

	/**
	 * The map's English text in the recipient's language from OpenRegister's
	 * catalogue, null when the map carries that language itself, carries no
	 * `en`, or the catalogue has no translation for it.
	 *
	 * Only a real translation counts: a catalogue that answers the English
	 * text unchanged leaves the map's own fallback chain (the declared
	 * default first) in charge. A text with a `%` is not looked up, since the
	 * catalogue would read it as a format string.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The recipient's language.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function catalogueText(array $map, ?string $locale): ?string {
		$english = self::englishToLookUp(map: $map, locale: $locale);
		if ($locale === null || $english === null) {
			return null;
		}

		return $this->translated(english: $english, locale: $locale);
	}//end catalogueText()

	/**
	 * The catalogue's translation of an English text, null when the lookup
	 * fails or answers nothing but the English text again.
	 *
	 * @param string $english The English text.
	 * @param string $locale  The recipient's language.
	 *
	 * @return string|null
	 */
	private function translated(string $english, string $locale): ?string {
		if ($this->l10n === null) {
			return null;
		}

		try {
			$translated = $this->l10n->get('openregister', $locale)->t($english);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[AnnotationNotificationDispatcher] l10n lookup for a template failed: %s', $e->getMessage())
			);
			return null;
		}

		return self::onlyIfChanged(translated: $translated, english: $english);
	}//end translated()

	/**
	 * The translation when it says something other than the English text, else null.
	 *
	 * @param string $translated What the catalogue answered.
	 * @param string $english    The English text asked for.
	 *
	 * @return string|null
	 */
	private static function onlyIfChanged(string $translated, string $english): ?string {
		if ($translated === '' || $translated === $english) {
			return null;
		}

		return $translated;
	}//end onlyIfChanged()

	/**
	 * The map's English text when the catalogue should be asked for it: the
	 * recipient has a language other than English that the map does not
	 * carry, and the English text is not empty and holds no `%`.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The recipient's language.
	 *
	 * @return string|null
	 */
	private static function englishToLookUp(array $map, ?string $locale): ?string {
		if (self::mapMissesLocale(map: $map, locale: $locale) === false) {
			return null;
		}

		return self::lookupableEnglish(english: ($map['en'] ?? null));
	}//end englishToLookUp()

	/**
	 * Whether the recipient has a language other than English that the map does not carry.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The recipient's language.
	 *
	 * @return bool
	 */
	private static function mapMissesLocale(array $map, ?string $locale): bool {
		if ($locale === null || $locale === '' || $locale === 'en') {
			return false;
		}

		return is_string($map[$locale] ?? null) === false;
	}//end mapMissesLocale()

	/**
	 * The English text when the catalogue can be asked for it: a non-empty string without `%`.
	 *
	 * @param mixed $english The map's `en` value.
	 *
	 * @return string|null
	 */
	private static function lookupableEnglish(mixed $english): ?string {
		if (is_string($english) === false || $english === '' || str_contains($english, '%') === true) {
			return null;
		}

		return $english;
	}//end lookupableEnglish()

	/**
	 * The text of a locale map: the recipient's locale, the declared default
	 * (`nl` when none is declared), the NL/EN baseline, then the first locale
	 * in declaration order.
	 *
	 * @param array<mixed> $map    The map.
	 * @param string|null  $locale The locale.
	 *
	 * @return string|null
	 */
	private static function pickFromMap(array $map, ?string $locale): ?string {
		$default = ($map['defaultLocale'] ?? null);
		unset($map['defaultLocale']);

		$candidates = array_merge(array_filter([$locale, $default, 'nl', 'en'], 'is_string'), array_keys($map));
		foreach ($candidates as $key) {
			if (is_string($map[$key] ?? null) === true) {
				return $map[$key];
			}
		}

		return null;
	}//end pickFromMap()

	/**
	 * An app's human display name for the auto-derived body.
	 *
	 * Reads the app's `name` from IAppManager::getAppInfo() when the manager is
	 * available; falls back to ucfirst(app) when the manager is absent or the
	 * lookup yields no usable name.
	 *
	 * @param string $app The app id.
	 *
	 * @return string
	 */
	private function appDisplayName(string $app): string {
		$name = $this->declaredAppName(app: $app);
		if ($name !== '') {
			return $name;
		}

		return ucfirst($app);
	}//end appDisplayName()

	/**
	 * The `name` in an app's info, '' when there is none to read.
	 *
	 * @param string $app The app id.
	 *
	 * @return string
	 */
	private function declaredAppName(string $app): string {
		$name = ($this->appInfo(app: $app)['name'] ?? '');
		if (is_string($name) === false) {
			return '';
		}

		return $name;
	}//end declaredAppName()

	/**
	 * An app's info, empty when the manager is absent or the lookup fails.
	 *
	 * @param string $app The app id.
	 *
	 * @return array<string, mixed>
	 */
	private function appInfo(string $app): array {
		if ($this->appManager === null || $app === '') {
			return [];
		}

		try {
			return ($this->appManager->getAppInfo($app) ?? []);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[AnnotationNotificationDispatcher] app display-name lookup failed: %s', $e->getMessage())
			);
			return [];
		}
	}//end appInfo()
}//end class
