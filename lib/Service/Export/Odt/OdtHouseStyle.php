<?php

/**
 * OdtHouseStyle — the parts of a document house style the ODT writer applies.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Built from thematiq's document style profile (see DocumentStyleReader).
 * Every value is checked before it reaches the ODT: a colour must be a hex
 * colour, a footer line a non-empty string, and anything else is dropped, so
 * a malformed profile can never fail an export or inject markup.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export\Odt
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

/**
 * The table header colours, footer lines, header logo and fonts of a house style.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class OdtHouseStyle {

	/**
	 * At most this many footer lines are printed.
	 *
	 * @var int
	 */
	public const MAX_FOOTER_LINES = 6;

	/**
	 * A footer line is cut to this many characters.
	 *
	 * @var int
	 */
	public const MAX_LINE_LENGTH = 200;

	/**
	 * The table header background as `#rrggbb`, or null for the default.
	 *
	 * @var string|null
	 */
	public readonly string|null $headBackground;

	/**
	 * The table header text colour as `#rrggbb`, or null for the default.
	 *
	 * @var string|null
	 */
	public readonly string|null $headText;

	/**
	 * The logo in the page header, or null for none; set through withLogo().
	 *
	 * @var OdtLogo|null
	 */
	private OdtLogo|null $logo = null;

	/**
	 * The embedded heading font, or null for the default font; set through withFonts().
	 *
	 * @var OdtFont|null
	 */
	private OdtFont|null $headingFont = null;

	/**
	 * The embedded body font, or null for the default font; set through withFonts().
	 *
	 * @var OdtFont|null
	 */
	private OdtFont|null $bodyFont = null;

	/**
	 * Constructor.
	 *
	 * @param OdtTableColours|null $colours     The table header colours, or null for the defaults.
	 * @param list<string>         $footerLines The footer lines printed above the page number.
	 */
	public function __construct(
		OdtTableColours|null $colours = null,
		public readonly array $footerLines = [],
	) {
		$this->headBackground = $colours?->headBackground;
		$this->headText       = $colours?->headText;
	}//end __construct()

	/**
	 * The embedded fonts of this style, heading first.
	 *
	 * @return list<OdtFont>
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function fonts(): array {
		return array_values(array_filter([$this->headingFont, $this->bodyFont]));
	}//end fonts()

	/**
	 * The logo and font files this style embeds, as ODT package parts.
	 *
	 * @return array<string, string> Part path => bytes; empty when the style embeds nothing.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function packageParts(): array {
		$parts = [];
		if ($this->logo !== null) {
			$parts[$this->logo->packagePath()] = $this->logo->bytes;
		}

		foreach ($this->fonts() as $font) {
			$parts[$font->packagePath()] = $font->bytes;
		}

		return $parts;
	}//end packageParts()

	/**
	 * A style with the fonts added per role, or the style unchanged when there are none.
	 *
	 * A font goes to the role it was read for; a role without a font keeps the
	 * default font. Fonts alone are a house style: the result is null only when
	 * the style is null and no font was given.
	 *
	 * @param self|null     $style The style so far, or null.
	 * @param list<OdtFont> $fonts The fonts that could be embedded.
	 *
	 * @return self|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public static function withFonts(?self $style, array $fonts): ?self {
		$heading = self::fontOfRole(fonts: $fonts, role: OdtFont::ROLE_HEADING);
		$body = self::fontOfRole(fonts: $fonts, role: OdtFont::ROLE_BODY);
		if ($heading === null && $body === null) {
			return $style;
		}

		$copy = clone ($style ?? new self());
		$copy->headingFont = $heading;
		$copy->bodyFont    = $body;

		return $copy;
	}//end withFonts()

	/**
	 * The last of the fonts read for a role, or null when none was.
	 *
	 * @param list<OdtFont> $fonts The fonts that could be embedded.
	 * @param string        $role  OdtFont::ROLE_HEADING or OdtFont::ROLE_BODY.
	 *
	 * @return OdtFont|null
	 */
	private static function fontOfRole(array $fonts, string $role): ?OdtFont {
		$found = null;
		foreach ($fonts as $font) {
			if ($font->role === $role) {
				$found = $font;
			}
		}

		return $found;
	}//end fontOfRole()

	/**
	 * A style with the logo added, or the style unchanged when there is no logo.
	 *
	 * A logo alone is a house style: the result is null only when both are null.
	 *
	 * @param self|null    $style The style read from the profile, or null.
	 * @param OdtLogo|null $logo  The logo, or null.
	 *
	 * @return self|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public static function withLogo(?self $style, ?OdtLogo $logo): ?self {
		if ($logo === null) {
			return $style;
		}

		$copy = clone ($style ?? new self());
		$copy->logo = $logo;

		return $copy;
	}//end withLogo()

	/**
	 * The house style of a profile, or null when it carries nothing to apply.
	 *
	 * Reads `colours.primary`, `colours.primaryText`, `footer.lines`,
	 * `footer.accessibilityUrl` and `footer.privacyUrl`. Never throws.
	 *
	 * @param array<string, mixed>|null $profile Thematiq's document style profile, or null.
	 *
	 * @return self|null The style, or null.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public static function fromProfile(?array $profile): ?self {
		if ($profile === null) {
			return null;
		}

		$style = new self(
			colours: self::tableColours(colours: self::section(profile: $profile, key: 'colours')),
			footerLines: self::footerLines(footer: self::section(profile: $profile, key: 'footer'))
		);

		if ($style->carriesNothing() === true) {
			return null;
		}

		return $style;
	}//end fromProfile()

	/**
	 * The footer lines of the profile's footer section: its `lines`, then the
	 * accessibility and privacy links, each checked, at most MAX_FOOTER_LINES.
	 *
	 * @param array<string, mixed> $footer The footer section.
	 *
	 * @return list<string>
	 */
	private static function footerLines(array $footer): array {
		$candidates = ($footer['lines'] ?? []);
		if (is_array($candidates) === false) {
			$candidates = [];
		}

		$candidates[] = ($footer['accessibilityUrl'] ?? null);
		$candidates[] = ($footer['privacyUrl'] ?? null);

		$lines = array_map(static fn (mixed $candidate): ?string => self::line(value: $candidate), $candidates);
		$lines = array_values(array_filter($lines, static fn (?string $line): bool => $line !== null));

		return array_slice($lines, 0, self::MAX_FOOTER_LINES);
	}//end footerLines()

	/**
	 * Whether this style has no colour and no footer line to apply.
	 *
	 * @return bool
	 */
	public function carriesNothing(): bool {
		return $this->headBackground === null && $this->headText === null && $this->footerLines === [];
	}//end carriesNothing()

	/**
	 * The table header colours of the profile's colours section; a value that is not a hex colour is dropped.
	 *
	 * @param array<string, mixed> $colours The colours section.
	 *
	 * @return OdtTableColours
	 */
	private static function tableColours(array $colours): OdtTableColours {
		return new OdtTableColours(
			headBackground: self::colour(value: ($colours['primary'] ?? null)),
			headText: self::colour(value: ($colours['primaryText'] ?? null))
		);
	}//end tableColours()

	/**
	 * One array section of the profile, or an empty array.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $key     The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(array $profile, string $key): array {
		$section = ($profile[$key] ?? []);
		if (is_array($section) === false) {
			return [];
		}

		return $section;
	}//end section()

	/**
	 * A hex colour as lowercase `#rrggbb`, or null when the value is not one.
	 *
	 * @param mixed $value The profile value.
	 *
	 * @return string|null
	 */
	private static function colour(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$value = strtolower(trim($value));
		if (preg_match('/^#[0-9a-f]{6}$/', $value) === 1) {
			return $value;
		}

		if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $matches) === 1) {
			return '#' . $matches[1] . $matches[1] . $matches[2] . $matches[2] . $matches[3] . $matches[3];
		}

		return null;
	}//end colour()

	/**
	 * A footer line, trimmed and cut to length, or null when it is empty or not a string.
	 *
	 * @param mixed $value The profile value.
	 *
	 * @return string|null
	 */
	private static function line(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$line = trim((string) preg_replace('/\s+/u', ' ', $value));
		if ($line === '') {
			return null;
		}

		return mb_substr($line, 0, self::MAX_LINE_LENGTH);
	}//end line()

	/**
	 * The logo in the page header, or null for none.
	 *
	 * @return OdtLogo|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function logo(): ?OdtLogo {
		return $this->logo;
	}//end logo()

	/**
	 * The embedded heading font, or null for the default font.
	 *
	 * @return OdtFont|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function headingFont(): ?OdtFont {
		return $this->headingFont;
	}//end headingFont()

	/**
	 * The embedded body font, or null for the default font.
	 *
	 * @return OdtFont|null
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function bodyFont(): ?OdtFont {
		return $this->bodyFont;
	}//end bodyFont()
}//end class
