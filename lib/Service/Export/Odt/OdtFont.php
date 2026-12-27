<?php

/**
 * OdtFont — a house-style font checked for embedding in the ODT package.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The office server that converts the ODT to PDF reads embedded fonts as
 * TrueType or OpenType files. A font is accepted here only as one of those, or
 * as WOFF 1.0, which is unwrapped to the font it carries (each table is either
 * stored or zlib-compressed). WOFF2 needs a Brotli decoder and a glyph-table
 * reconstruction this export does not carry, so a WOFF2 font is refused, as is
 * anything larger than {@see MAX_BYTES}, a font collection, or bytes that are not
 * a font at all. A refused font leaves that role on the export's default font.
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
 * An embeddable font: its role, family name, sfnt bytes and format.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
final class OdtFont {

	/**
	 * The largest font embedded, in bytes, before and after unwrapping.
	 *
	 * @var int
	 */
	public const MAX_BYTES = (5 * 1024 * 1024);

	/**
	 * The role a font is used for in the headings.
	 *
	 * @var string
	 */
	public const ROLE_HEADING = 'heading';

	/**
	 * The role a font is used for in the body text and tables.
	 *
	 * @var string
	 */
	public const ROLE_BODY = 'body';

	/**
	 * A family name is cut to this many characters.
	 *
	 * @var int
	 */
	public const MAX_FAMILY_LENGTH = 64;

	/**
	 * The format of each sfnt flavour tag an embeddable font starts with.
	 *
	 * @var array<string, string>
	 */
	private const SFNT_FORMATS = [
		"\x00\x01\x00\x00" => 'truetype',
		'true'             => 'truetype',
		'OTTO'             => 'opentype',
	];

	/**
	 * Constructor.
	 *
	 * @param string $role   `heading` or `body`.
	 * @param string $family The family name the styles refer to.
	 * @param string $bytes  The TrueType or OpenType bytes.
	 * @param string $format `truetype` or `opentype`.
	 */
	private function __construct(
		public readonly string $role,
		public readonly string $family,
		public readonly string $bytes,
		public readonly string $format,
	) {
	}//end __construct()

	/**
	 * A font from its bytes, or null when they cannot be embedded.
	 *
	 * The type is detected from the bytes; a declared type or file name is not
	 * trusted. Never throws.
	 *
	 * @param string $role   `heading` or `body`.
	 * @param mixed  $family The profile's family: a name or a CSS font stack, whose first family is used.
	 * @param string $bytes  The font file's bytes.
	 *
	 * @return self|null The font, or null.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public static function fromBytes(string $role, mixed $family, string $bytes): ?self {
		if (in_array($role, [self::ROLE_HEADING, self::ROLE_BODY], true) === false) {
			return null;
		}

		$name = self::familyName(value: $family);
		$font = self::embeddable(bytes: $bytes);
		if ($name === null || $font === null) {
			return null;
		}

		return new self(role: $role, family: $name, bytes: $font[0], format: $font[1]);
	}//end fromBytes()

	/**
	 * The sfnt bytes of a font file and their format, or null when the file is no embeddable font.
	 *
	 * @param string $bytes The font file's bytes.
	 *
	 * @return array{0: string, 1: string}|null The sfnt bytes and `truetype` or `opentype`.
	 */
	private static function embeddable(string $bytes): ?array {
		$sfnt = self::sfntBytes(bytes: $bytes);
		if ($sfnt === null) {
			return null;
		}

		$format = self::sfntFormat(bytes: $sfnt);
		if ($format === null) {
			return null;
		}

		return [$sfnt, $format];
	}//end embeddable()

	/**
	 * The sfnt bytes of a font file: the file itself, or the font a WOFF file carries.
	 *
	 * @param string $bytes The font file's bytes.
	 *
	 * @return string|null The sfnt bytes, or null when the file is empty, too large or a malformed WOFF.
	 */
	private static function sfntBytes(string $bytes): ?string {
		if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
			return null;
		}

		if (strncmp($bytes, 'wOFF', 4) === 0) {
			return (new WoffUnwrapper())->sfnt(bytes: $bytes);
		}

		return $bytes;
	}//end sfntBytes()

	/**
	 * The path of the font inside the ODT package.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function packagePath(): string {
		$extension = 'ttf';
		if ($this->format === 'opentype') {
			$extension = 'otf';
		}

		return 'Fonts/' . $this->role . '.' . $extension;
	}//end packagePath()

	/**
	 * The media type the package manifest records for the font.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function mediaType(): string {
		if ($this->format === 'opentype') {
			return 'application/vnd.ms-opentype';
		}

		return 'application/x-font-ttf';
	}//end mediaType()

	/**
	 * The first family of a name or CSS font stack, unquoted, or null when there is none.
	 *
	 * Only letters, digits, spaces, hyphens and underscores are kept, so the
	 * name can never break out of the attribute it is written into.
	 *
	 * @param mixed $value The profile value.
	 *
	 * @return string|null
	 */
	private static function familyName(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$first = explode(',', $value)[0];
		$name = trim((string) preg_replace('/[^\p{L}\p{N} _-]+/u', '', $first));
		$name = trim((string) preg_replace('/\s+/u', ' ', $name));
		if ($name === '') {
			return null;
		}

		return mb_substr($name, 0, self::MAX_FAMILY_LENGTH);
	}//end familyName()

	/**
	 * `truetype` or `opentype` for a single sfnt font, or null for anything else.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return string|null
	 */
	private static function sfntFormat(string $bytes): ?string {
		if (strlen($bytes) < 12) {
			return null;
		}

		$format = (self::SFNT_FORMATS[substr($bytes, 0, 4)] ?? null);
		if ($format === null || self::holdsTableDirectory(bytes: $bytes) === false) {
			return null;
		}

		return $format;
	}//end sfntFormat()

	/**
	 * Whether sfnt bytes (at least 12) name one table or more and hold the directory of all of them.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return bool
	 */
	private static function holdsTableDirectory(string $bytes): bool {
		$tables = unpack('n', $bytes, 4)[1];

		return ($tables >= 1 && strlen($bytes) >= (12 + (16 * $tables)));
	}//end holdsTableDirectory()
}//end class
