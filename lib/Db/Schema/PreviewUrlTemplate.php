<?php

/**
 * PreviewUrlTemplate: the `previewUrl` a schema may declare for previewing a draft on an outside site.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use InvalidArgumentException;

/**
 * Validates and fills a preview URL template.
 *
 * A template is an absolute http(s) URL that may use the placeholders
 * `{uuid}` (the object), `{version}` (the draft key) and `{token}` (the
 * preview link's anchor), for example
 * `https://www.voorbeeld.nl/preview/{uuid}?versie={version}&token={token}`.
 * Any other `{name}` and any unbalanced brace is refused, so a typo is
 * caught when the schema is saved rather than when a preview is opened.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
 */
final class PreviewUrlTemplate {

	/**
	 * The configuration key a schema declares the template under.
	 *
	 * @var string
	 */
	public const KEY = 'previewUrl';

	/**
	 * The placeholders a template may use.
	 *
	 * @var array<int, string>
	 */
	public const PLACEHOLDERS = ['uuid', 'version', 'token'];

	/**
	 * The longest template accepted.
	 *
	 * @var int
	 */
	private const MAX_LENGTH = 2048;

	/**
	 * The template to store: trimmed, or null when none is declared.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string|null The template, or null for an empty declaration.
	 *
	 * @throws InvalidArgumentException When the value is not a usable template.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public static function validated(mixed $value): ?string {
		$template = self::declaredTemplate(value: $value);
		if ($template === null) {
			return null;
		}

		self::assertWithinLength(template: $template);
		if (self::isAbsoluteWebUrl(url: self::checkedSample(template: $template)) === false) {
			throw new InvalidArgumentException('previewUrl must be an absolute http or https URL.');
		}

		return $template;
	}//end validated()

	/**
	 * Refuse a template longer than the limit.
	 *
	 * @param string $template The trimmed template.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the template is too long.
	 */
	private static function assertWithinLength(string $template): void {
		if (strlen($template) > self::MAX_LENGTH) {
			throw new InvalidArgumentException('previewUrl is longer than ' . self::MAX_LENGTH . ' characters.');
		}
	}//end assertWithinLength()

	/**
	 * The declared value trimmed, or null when nothing is declared.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return string|null The trimmed template, or null for null or an empty string.
	 *
	 * @throws InvalidArgumentException When the value is not a string.
	 */
	private static function declaredTemplate(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		if (is_string($value) === false) {
			throw new InvalidArgumentException('previewUrl must be a URL template string.');
		}

		$template = trim($value);
		if ($template === '') {
			return null;
		}
		return $template;
	}//end declaredTemplate()

	/**
	 * Whether a URL is absolute http or https, with a host and no whitespace.
	 *
	 * @param string $url The URL.
	 *
	 * @return bool
	 */
	private static function isAbsoluteWebUrl(string $url): bool {
		$scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
		$host   = (string)parse_url($url, PHP_URL_HOST);
		return in_array($scheme, ['http', 'https'], true) === true && $host !== '' && preg_match('/\s/', $url) !== 1;
	}//end isAbsoluteWebUrl()

	/**
	 * The template filled with sample values, after refusing an unknown placeholder or an unbalanced brace.
	 *
	 * @param string $template The trimmed template.
	 *
	 * @return string The sample URL.
	 *
	 * @throws InvalidArgumentException When a placeholder is unknown or a brace is unbalanced.
	 */
	private static function checkedSample(string $template): string {
		self::refuseUnknownPlaceholder(template: $template);
		$sample = self::fill(template: $template, values: ['uuid' => 'uuid', 'version' => 'version', 'token' => 'token']);
		if (str_contains($sample, '{') === true || str_contains($sample, '}') === true) {
			throw new InvalidArgumentException('previewUrl has an unbalanced brace; use ' . self::placeholderList() . '.');
		}

		return $sample;
	}//end checkedSample()

	/**
	 * Refuse a template that names a placeholder the preview link does not fill.
	 *
	 * @param string $template The trimmed template.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a placeholder is unknown.
	 */
	private static function refuseUnknownPlaceholder(string $template): void {
		preg_match_all('/\{([^{}]*)\}/', $template, $matches);
		$unknown = array_values(array_diff($matches[1], self::PLACEHOLDERS));
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				'previewUrl uses an unknown placeholder {' . $unknown[0] . '}; use ' . self::placeholderList() . '.'
			);
		}
	}//end refuseUnknownPlaceholder()

	/**
	 * The template with its placeholders filled, each value URL-encoded.
	 *
	 * @param string                                             $template The template.
	 * @param array{uuid: string, version: string, token: string} $values   The object uuid, the draft key and the preview link's anchor.
	 *
	 * @return string The URL.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public static function fill(string $template, array $values): string {
		return strtr(
			$template,
			[
				'{uuid}'    => rawurlencode($values['uuid']),
				'{version}' => rawurlencode($values['version']),
				'{token}'   => rawurlencode($values['token']),
			]
		);
	}//end fill()

	/**
	 * The placeholders, as a message lists them.
	 *
	 * @return string
	 */
	private static function placeholderList(): string {
		return implode(', ', array_map(static fn (string $name): string => '{' . $name . '}', self::PLACEHOLDERS));
	}//end placeholderList()
}//end class
