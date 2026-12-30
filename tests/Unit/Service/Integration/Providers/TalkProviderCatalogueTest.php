<?php

/**
 * Every string TalkProvider translates is in the backend catalogues.
 *
 * A Talk room's type label goes through IL10N, so a key missing from
 * `l10n/nl.json` leaves a Dutch dashboard with English labels.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use PHPUnit\Framework\TestCase;

class TalkProviderCatalogueTest extends TestCase {
	private const DUTCH = [
		'Chat' => 'Chat',
		'Direct message' => 'Direct bericht',
		'Group' => 'Groep',
		'Public' => 'Openbaar',
		'System' => 'Systeem',
		'Note to self' => 'Notitie aan jezelf',
	];

	/**
	 * The strings the provider passes to IL10N::t().
	 *
	 * @return list<string>
	 */
	private static function providerKeys(): array {
		$source = (string) file_get_contents(dirname(__DIR__, 5).'/lib/Service/Integration/Providers/TalkProvider.php');
		preg_match_all("/l10n->t\\('([^']+)'\\)/", $source, $matches);

		return array_values(array_unique($matches[1]));
	}

	/**
	 * @param string $file The catalogue path from the app root.
	 *
	 * @return array<string, mixed> The translations map.
	 */
	private static function catalogue(string $file): array {
		$json = json_decode((string) file_get_contents(dirname(__DIR__, 5).'/'.$file), true, 512, JSON_THROW_ON_ERROR);

		return $json['translations'];
	}

	public function testEveryRoomTypeStringIsInTheEnglishSourceAndInDutch(): void {
		$keys = self::providerKeys();
		$this->assertEqualsCanonicalizing(array_keys(self::DUTCH), $keys, 'the provider translates exactly the six room-type strings');

		$source = self::catalogue('l10n/source/en.json');
		$dutch  = self::catalogue('l10n/nl.json');
		foreach (self::DUTCH as $key => $expected) {
			$this->assertArrayHasKey($key, $source, $key.' is missing from l10n/source/en.json');
			$this->assertSame($expected, $dutch[$key] ?? null, $key.' has no correct Dutch value in l10n/nl.json');
		}
	}
}
