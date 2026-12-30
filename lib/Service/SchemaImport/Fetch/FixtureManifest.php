<?php

/**
 * OpenRegister Schema Import — the checked-in upstream a test run fetches from instead of the network.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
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

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

use InvalidArgumentException;

/**
 * A directory of upstream responses, read from its manifest.json.
 *
 * The manifest has two maps. `responses` maps an exact URL to the response
 * it gets: `status` (default 200), `headers` and either `file` (a path
 * relative to the directory) or `body`. `hosts` maps a host name to the
 * addresses its lookup answers; a host that is not listed does not resolve,
 * so a test run never asks a real name server.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FixtureManifest {

	/**
	 * The responses by URL.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $responses;

	/**
	 * The addresses by lower-case host name.
	 *
	 * @var array<string, list<string>>
	 */
	private readonly array $hosts;

	/**
	 * Constructor.
	 *
	 * @param string                                                          $directory The fixture directory, without a trailing slash.
	 * @param array{responses: array<string, mixed>, hosts: array<string, list<string>>} $maps      The responses by URL and the addresses by host.
	 */
	private function __construct(
		private readonly string $directory,
		array $maps,
	) {
		$this->responses = $maps['responses'];
		$this->hosts     = $maps['hosts'];
	}//end __construct()

	/**
	 * Read the manifest of a fixture directory.
	 *
	 * @param string $directory The fixture directory.
	 *
	 * @return self The manifest.
	 *
	 * @throws InvalidArgumentException When the directory has no readable, well-formed manifest.json.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function load(string $directory): self {
		$directory = rtrim($directory, '/');
		$manifest  = json_decode(
			self::read(path: $directory . '/manifest.json', missing: 'No manifest.json in the schema import fixture directory ' . $directory . '.'),
			true
		);
		if (is_array($manifest) === false) {
			throw new InvalidArgumentException('The schema import fixture manifest in ' . $directory . ' is not a JSON object.');
		}

		return new self(directory: $directory, maps: self::mapsOf(manifest: $manifest));
	}//end load()

	/**
	 * The response a URL gets, or null when the manifest has none.
	 *
	 * @param string $url The exact URL requested.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}|null The response.
	 *
	 * @throws InvalidArgumentException When the entry names a file that cannot be read.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function response(string $url): ?array {
		if (isset($this->responses[$url]) === false) {
			return null;
		}

		$entry   = (array) $this->responses[$url];
		$headers = [];
		foreach ((array) ($entry['headers'] ?? []) as $name => $value) {
			$headers[strtolower((string) $name)] = (string) $value;
		}

		return [
			'status'  => (int) ($entry['status'] ?? 200),
			'headers' => $headers,
			'body'    => $this->body(entry: $entry),
		];
	}//end response()

	/**
	 * The addresses a host name looks up to; empty when the manifest does not list it.
	 *
	 * @param string $host The host name.
	 *
	 * @return list<string> The addresses.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function addressesOf(string $host): array {
		return $this->hosts[strtolower($host)] ?? [];
	}//end addressesOf()

	/**
	 * The body of an entry: its file's contents, its inline body, or empty.
	 *
	 * @param array<string, mixed> $entry The manifest entry.
	 *
	 * @return string The body.
	 *
	 * @throws InvalidArgumentException When the file is outside the directory or cannot be read.
	 */
	private function body(array $entry): string {
		if (isset($entry['file']) === false) {
			return (string) ($entry['body'] ?? '');
		}

		$file = (string) $entry['file'];
		if (str_contains($file, '..') === true || str_starts_with($file, '/') === true) {
			throw new InvalidArgumentException('A schema import fixture file must be inside the fixture directory: ' . $file . '.');
		}

		$path = $this->directory . '/' . $file;
		self::assertInside(directory: $this->directory, path: $path, file: $file);

		return self::read(path: $path, missing: 'The schema import fixture file ' . $file . ' cannot be read.');
	}//end body()

	/**
	 * Refuse a fixture file whose resolved path leaves the fixture directory, for example through a symlink.
	 *
	 * A path that does not resolve is left to read(), which reports it as unreadable.
	 *
	 * @param string $directory The fixture directory.
	 * @param string $path      The fixture file's path.
	 * @param string $file      The file as the manifest names it.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the resolved file is outside the resolved directory.
	 */
	private static function assertInside(string $directory, string $path, string $file): void {
		$root     = realpath($directory);
		$resolved = realpath($path);
		if ($root === false || $resolved === false) {
			return;
		}

		if (str_starts_with($resolved, rtrim($root, '/') . '/') === false) {
			throw new InvalidArgumentException('A schema import fixture file must be inside the fixture directory: ' . $file . '.');
		}
	}//end assertInside()

	/**
	 * The responses and the normalised host map of a decoded manifest.
	 *
	 * @param array<mixed> $manifest The decoded manifest.
	 *
	 * @return array{responses: array<string, mixed>, hosts: array<string, list<string>>} The two maps.
	 */
	private static function mapsOf(array $manifest): array {
		return [
			'responses' => (array) ($manifest['responses'] ?? []),
			'hosts'     => self::hostsOf(hosts: (array) ($manifest['hosts'] ?? [])),
		];
	}//end mapsOf()

	/**
	 * The host map with lower-case names and string addresses.
	 *
	 * @param array<mixed> $hosts The manifest's hosts map.
	 *
	 * @return array<string, list<string>> The addresses by host name.
	 */
	private static function hostsOf(array $hosts): array {
		$out = [];
		foreach ($hosts as $host => $addresses) {
			$out[strtolower((string) $host)] = array_values(array_map('strval', (array) $addresses));
		}

		return $out;
	}//end hostsOf()

	/**
	 * The contents of a readable file, or a refusal.
	 *
	 * @param string $path    The file.
	 * @param string $missing The message when it cannot be read.
	 *
	 * @return string The contents.
	 *
	 * @throws InvalidArgumentException When the file is missing or unreadable.
	 */
	private static function read(string $path, string $missing): string {
		$contents = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$contents = file_get_contents($path);
		}

		if ($contents === false) {
			throw new InvalidArgumentException($missing);
		}

		return $contents;
	}//end read()

}//end class
