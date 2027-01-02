<?php

/**
 * DocumentStyleFontReader — read the uploaded fonts of thematiq's document house style.
 *
 * Split out of DocumentStyleReader, which keeps `fonts()` as its public entry and
 * delegates here. A role's font is read in-process from thematiq's font store by
 * the id in its URL; nothing is fetched over HTTP and nothing throws
 * (export-pdf-house-style, design D-1).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Service\Export\Odt\OdtFont;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the embeddable uploaded fonts of a house-style profile, never failing the export.
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */
class DocumentStyleFontReader {

	/**
	 * The optional app that supplies the house style.
	 *
	 * @var string
	 */
	public const THEMATIQ_APP = 'thematiq';

	/**
	 * The service class thematiq keeps its uploaded fonts in.
	 *
	 * @var string
	 */
	public const FONT_SERVICE = 'OCA\\Thematiq\\Service\\FontService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The server container that resolves thematiq's font store.
	 * @param LoggerInterface    $logger    Logs a font that cannot be read or embedded.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The profile's uploaded fonts that can be embedded, per role, read in-process.
	 *
	 * A role without an uploaded font, a font that cannot be read, or one that
	 * {@see OdtFont::fromBytes()} refuses (WOFF2 among them) is left out, so that
	 * role keeps the export's default font. Never throws.
	 *
	 * @param array<string, mixed>|null $profile The house-style profile, or null.
	 *
	 * @return list<OdtFont> The fonts, heading first.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function fonts(?array $profile): array {
		$section = ($profile['fonts'] ?? null);
		if (is_array($section) === false) {
			return [];
		}

		$fonts = [];
		foreach ([OdtFont::ROLE_HEADING, OdtFont::ROLE_BODY] as $role) {
			$font = $this->roleFont(role: $role, entry: ($section[$role] ?? null));
			if ($font !== null) {
				$fonts[] = $font;
			}
		}

		return $fonts;
	}//end fonts()

	/**
	 * One role's font from its profile entry, or null when the entry names no font URL.
	 *
	 * @param string $role  `heading` or `body`.
	 * @param mixed  $entry The profile's entry for that role.
	 *
	 * @return OdtFont|null
	 */
	private function roleFont(string $role, mixed $entry): ?OdtFont {
		if (is_array($entry) === false || is_string($entry['url'] ?? null) === false) {
			return null;
		}

		return $this->font(role: $role, entry: $entry);
	}//end roleFont()

	/**
	 * One role's uploaded font, or null when it cannot be read or embedded.
	 *
	 * @param string                             $role  `heading` or `body`.
	 * @param array{url: string, family?: mixed} $entry The profile's entry: its font URL and family name.
	 *
	 * @return OdtFont|null
	 */
	private function font(string $role, array $entry): ?OdtFont {
		$fontId = $this->fontId(url: $entry['url']);
		if ($fontId === null) {
			return null;
		}

		$bytes = $this->fontBytes(role: $role, fontId: $fontId);
		if ($bytes === null) {
			return null;
		}

		return $this->embeddedFont(role: $role, family: ($entry['family'] ?? null), bytes: $bytes);
	}//end font()

	/**
	 * The font to embed from its bytes, or null (logged) when they are not an embeddable font.
	 *
	 * @param string $role   `heading` or `body`.
	 * @param mixed  $family The profile's family name, as stored.
	 * @param string $bytes  The font file's bytes.
	 *
	 * @return OdtFont|null
	 */
	private function embeddedFont(string $role, mixed $family, string $bytes): ?OdtFont {
		$font = OdtFont::fromBytes(role: $role, family: $family, bytes: $bytes);
		if ($font === null) {
			$this->logger->debug(
				'DocumentStyleReader: the ' . $role . ' font is not a TrueType, OpenType or WOFF font that can be embedded; that role keeps the default font.'
			);
		}

		return $font;
	}//end embeddedFont()

	/**
	 * The id of an uploaded font from its thematiq route, or null for any other URL
	 * or when thematiq's font store is missing.
	 *
	 * @param string $url The profile's font URL.
	 *
	 * @return string|null The font id, or null.
	 */
	private function fontId(string $url): ?string {
		$path = (string) parse_url($url, PHP_URL_PATH);
		if (preg_match('#/' . self::THEMATIQ_APP . '/fonts/(custom-[a-z0-9-]+)\.woff2$#', $path, $matches) !== 1
			|| class_exists(self::FONT_SERVICE) === false
		) {
			return null;
		}

		return $matches[1];
	}//end fontId()

	/**
	 * A stored font's bytes from thematiq's font store, or null when it cannot be read.
	 *
	 * @param string $role   `heading` or `body`, for the log line.
	 * @param string $fontId The font id.
	 *
	 * @return string|null The bytes, or null.
	 */
	private function fontBytes(string $role, string $fontId): ?string {
		try {
			$bytes = $this->container->get(self::FONT_SERVICE)->readFontBytes($fontId);
		} catch (Throwable $e) {
			$this->logger->debug('DocumentStyleReader: the ' . $role . ' font could not be read: ' . $e->getMessage());
			return null;
		}

		if (is_string($bytes) === false) {
			return null;
		}

		return $bytes;
	}//end fontBytes()
}//end class
