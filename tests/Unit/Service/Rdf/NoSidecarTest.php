<?php

/**
 * Architecture test NoSidecarTest for lib/Service/Rdf.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Service\Rdf;

use OCA\OpenRegister\Service\Rdf\QuadsFromJsonLd;
use OCA\OpenRegister\Service\Rdf\RdfFormat;
use OCA\OpenRegister\Service\Rdf\RdfRemoteContextRefused;
use OCA\OpenRegister\Service\Rdf\RdfSerialiserRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Every syntax is written in process: no HTTP client, socket or sidecar, and a remote context is refused
 * instead of fetched.
 *
 * @spec openspec/changes/rdf-serialisation/specs/rdf-serialisation/spec.md#requirement-rdf-support-must-run-without-a-sidecar
 */
class NoSidecarTest extends TestCase {
	private const NETWORK = ['IClientService', 'GuzzleHttp', 'curl_', 'fsockopen', 'stream_socket_client', 'file_get_contents', 'FileGetContentsLoader', 'proc_open', 'exec('];

	public function testNoClassUnderRdfOpensTheNetwork(): void {
		foreach (glob(dirname(__DIR__, 4).'/lib/Service/Rdf/*.php') as $file) {
			$code = (string) file_get_contents($file);
			foreach (self::NETWORK as $call) {
				$this->assertStringNotContainsString(needle: $call, haystack: $code, message: basename($file).' must not use '.$call);
			}
		}
	}

	public function testSerialisersNeedNoNetwork(): void {
		$document = [
			'@context' => ['schema' => 'https://schema.org/', 'name' => 'schema:name'],
			'@id' => 'https://nc.example.org/objects/r/s/1#this',
			'name' => 'Offline',
		];
		$quads = (new QuadsFromJsonLd())->quads($document, 'https://nc.example.org/ld/r');
		$registry = new RdfSerialiserRegistry();

		foreach (RdfFormat::cases() as $format) {
			if ($format !== RdfFormat::JsonLd) {
				$this->assertStringContainsString(needle: 'Offline', haystack: $registry->serialise($quads, $format), message: $format->value);
			}
		}
	}

	public function testRemoteContextIsRefusedNotFetched(): void {
		$this->expectException(exception: RdfRemoteContextRefused::class);
		(new QuadsFromJsonLd())->quads(['@context' => 'http://127.0.0.1:9/never', 'name' => 'x'], null);
	}
}
