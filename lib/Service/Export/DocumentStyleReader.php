<?php

/**
 * DocumentStyleReader — read thematiq's document house style for a PDF export.
 *
 * Thematiq, when installed, publishes `OCA\Thematiq\Service\DocumentStyleService`
 * with `forUser(?string $uid): array` returning the logo, colours, fonts and
 * footer the export should wear (its design D1). This reader duck-types that
 * service: it checks the app is enabled and the class exists, resolves it from
 * the server container and calls it. Any miss or throw returns `null` and logs
 * once, so the export never fails because of the house style
 * (export-pdf-house-style, design D-1).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Service\Export\Odt\OdtFont;
use OCA\OpenRegister\Service\Export\Odt\OdtLogo;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads thematiq's document house-style profile, never failing the export.
 */
class DocumentStyleReader {

	/**
	 * The optional app that supplies the house style.
	 *
	 * @var string
	 */
	public const THEMATIQ_APP = 'thematiq';

	/**
	 * The service class thematiq publishes for the profile.
	 *
	 * @var string
	 */
	public const STYLE_SERVICE = 'OCA\\Thematiq\\Service\\DocumentStyleService';

	/**
	 * The service class thematiq keeps its uploaded document logo in.
	 *
	 * @var string
	 */
	public const ASSET_SERVICE = 'OCA\\Thematiq\\Service\\DocumentAssetService';

	/**
	 * The service class thematiq keeps its uploaded fonts in.
	 *
	 * @var string
	 */
	public const FONT_SERVICE = DocumentStyleFontReader::FONT_SERVICE;

	/**
	 * Reads the profile's uploaded fonts.
	 *
	 * @var DocumentStyleFontReader
	 */
	private readonly DocumentStyleFontReader $fontReader;

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager Whether thematiq is enabled.
	 * @param ContainerInterface $container  The server container that resolves thematiq's service.
	 * @param LoggerInterface    $logger     Logs a miss or a throw, once.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		$this->fontReader = new DocumentStyleFontReader(container: $container, logger: $logger);
	}//end __construct()

	/**
	 * The house-style profile for the requesting user, or `null` when thematiq
	 * is not installed, not enabled, or cannot answer.
	 *
	 * @param string|null $uid The requesting user, or null for the instance default.
	 *
	 * @return array<string, mixed>|null The profile, or null.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function forUser(?string $uid): ?array {
		if ($this->styleServiceAvailable() === false) {
			return null;
		}

		$profile = $this->readProfile(uid: $uid);
		if (is_array($profile) === false) {
			return null;
		}

		return $profile;
	}//end forUser()

	/**
	 * Whether thematiq is enabled and publishes its style service.
	 *
	 * @return bool
	 */
	private function styleServiceAvailable(): bool {
		if ($this->appManager->isEnabledForUser(appId: self::THEMATIQ_APP) === false) {
			return false;
		}

		if (class_exists(self::STYLE_SERVICE) === false) {
			$this->logger->debug('DocumentStyleReader: thematiq is enabled but its DocumentStyleService class is missing.');
			return false;
		}

		return true;
	}//end styleServiceAvailable()

	/**
	 * What thematiq's style service answers for a user, or null when it throws.
	 *
	 * @param string|null $uid The requesting user, or null for the instance default.
	 *
	 * @return mixed The answer, unchecked.
	 */
	private function readProfile(?string $uid): mixed {
		try {
			return $this->container->get(self::STYLE_SERVICE)->forUser($uid);
		} catch (Throwable $e) {
			$this->logger->debug('DocumentStyleReader: the document house style could not be read: ' . $e->getMessage());
			return null;
		}
	}//end readProfile()

	/**
	 * The profile's logo, read in-process and checked for embedding, or null.
	 *
	 * The uploaded document logo is read from thematiq's asset store; a token
	 * set's bundled logo (a URL under thematiq's `img/`) is read from thematiq's
	 * install folder. Nothing is fetched over HTTP. A logo that cannot be read
	 * or does not pass {@see OdtLogo::fromBytes()} gives null. Never throws.
	 *
	 * @param array<string, mixed>|null $profile The profile {@see forUser()} returned, or null.
	 *
	 * @return OdtLogo|null The logo, or null.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function logo(?array $profile): ?OdtLogo {
		$logo = ($profile['logo'] ?? null);
		if (is_array($logo) === false || is_string($logo['url'] ?? null) === false) {
			return null;
		}

		return $this->checkedLogo(bytes: $this->logoBytes(url: $logo['url']));
	}//end logo()

	/**
	 * The uploaded logo's bytes, else the bundled logo's, or null when neither can be read.
	 *
	 * @param string $url The profile's logo URL.
	 *
	 * @return string|null The bytes, or null.
	 */
	private function logoBytes(string $url): ?string {
		try {
			return ($this->uploadedLogo() ?? $this->bundledLogo(url: $url));
		} catch (Throwable $e) {
			$this->logger->debug('DocumentStyleReader: the document logo could not be read: ' . $e->getMessage());
			return null;
		}
	}//end logoBytes()

	/**
	 * The logo when its bytes pass {@see OdtLogo::fromBytes()}, else null.
	 *
	 * @param string|null $bytes The logo bytes, or null when none were read.
	 *
	 * @return OdtLogo|null The logo, or null.
	 */
	private function checkedLogo(?string $bytes): ?OdtLogo {
		if ($bytes === null) {
			return null;
		}

		$checked = OdtLogo::fromBytes(bytes: $bytes);
		if ($checked === null) {
			$this->logger->debug('DocumentStyleReader: the document logo is too large or not a safe PNG, JPEG or SVG; the export has no logo.');
		}

		return $checked;
	}//end checkedLogo()

	/**
	 * The profile's uploaded fonts that can be embedded, per role, read in-process.
	 *
	 * A role's font is read from thematiq's font store by the id in its URL
	 * (`/thematiq/fonts/<id>.woff2`); nothing is fetched over HTTP. A role
	 * without an uploaded font, a font that cannot be read, or one that
	 * {@see OdtFont::fromBytes()} refuses (WOFF2 among them) is left out, so that
	 * role keeps the export's default font. Never throws. The reading itself is
	 * {@see DocumentStyleFontReader}'s.
	 *
	 * @param array<string, mixed>|null $profile The profile {@see forUser()} returned, or null.
	 *
	 * @return list<OdtFont> The fonts, heading first.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	public function fonts(?array $profile): array {
		return $this->fontReader->fonts(profile: $profile);
	}//end fonts()

	/**
	 * The uploaded document logo from thematiq's asset store, or null when there is none.
	 *
	 * @return string|null The bytes, or null.
	 */
	private function uploadedLogo(): ?string {
		if (class_exists(self::ASSET_SERVICE) === false) {
			return null;
		}

		$asset = $this->container->get(self::ASSET_SERVICE)->read('logo');
		if (is_array($asset) === false || is_string($asset['bytes'] ?? null) === false) {
			return null;
		}

		return $asset['bytes'];
	}//end uploadedLogo()

	/**
	 * A token set's bundled logo, read from thematiq's `img/` folder, or null.
	 *
	 * The URL must point under thematiq's `img/`; the resolved file must stay
	 * inside that folder and be no larger than {@see OdtLogo::MAX_BYTES}.
	 *
	 * @param string $url The profile's logo URL.
	 *
	 * @return string|null The bytes, or null.
	 */
	private function bundledLogo(string $url): ?string {
		$file = $this->bundledLogoFile(url: $url);
		if ($file === null) {
			return null;
		}

		$bytes = file_get_contents($file);
		if ($bytes === false) {
			return null;
		}

		return $bytes;
	}//end bundledLogo()

	/**
	 * The file a bundled logo URL resolves to inside thematiq's `img/`, or null.
	 *
	 * @param string $url The profile's logo URL.
	 *
	 * @return string|null The resolved file, or null when it is not an embeddable file in that folder.
	 */
	private function bundledLogoFile(string $url): ?string {
		$path     = (string) parse_url($url, PHP_URL_PATH);
		$marker   = '/' . self::THEMATIQ_APP . '/img/';
		$position = strpos($path, $marker);
		if ($position === false) {
			return null;
		}

		$folder = realpath($this->appManager->getAppPath(self::THEMATIQ_APP) . '/img');
		$file   = realpath($folder . '/' . rawurldecode(substr($path, ($position + strlen($marker)))));
		if ($this->isLogoFileInside(folder: $folder, file: $file) === false) {
			return null;
		}

		return $file;
	}//end bundledLogoFile()

	/**
	 * Whether a resolved file lies inside a resolved folder and is small enough to embed.
	 *
	 * @param string|false $folder The resolved folder, or false when it does not exist.
	 * @param string|false $file   The resolved file, or false when it does not exist.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true string $file
	 */
	private function isLogoFileInside(string|false $folder, string|false $file): bool {
		return $folder !== false && $file !== false && str_starts_with($file, $folder . DIRECTORY_SEPARATOR) === true
			&& is_file($file) === true && filesize($file) <= OdtLogo::MAX_BYTES;
	}//end isLogoFileInside()
}//end class
