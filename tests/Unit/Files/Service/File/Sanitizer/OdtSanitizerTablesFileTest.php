<?php

/**
 * The surgery tables OdtSanitizer reads from odt-sanitizer-tables.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\OdtSanitizer;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The namespaces are the ODF 1.x and Dublin Core URIs, every counter starts at zero, and every
 * meta.xml field resolves to a namespace URI the sanitizer registers.
 *
 * @coversNothing
 */
class OdtSanitizerTablesFileTest extends TestCase {
	private function call(string $method, array $args = []): array {
		$reflection = new ReflectionMethod(OdtSanitizer::class, $method);
		return $reflection->invokeArgs(null, $args);
	}

	public function testTheNamespacesAreTheOdfAndDublinCoreUris(): void {
		$this->assertSame(
			[
				'office' => 'urn:oasis:names:tc:opendocument:xmlns:office:1.0',
				'text'   => 'urn:oasis:names:tc:opendocument:xmlns:text:1.0',
				'meta'   => 'urn:oasis:names:tc:opendocument:xmlns:meta:1.0',
				'dc'     => 'http://purl.org/dc/elements/1.1/',
				'xlink'  => 'http://www.w3.org/1999/xlink',
			],
			$this->call('tables')['namespaces']
		);
	}

	public function testEveryReportCounterStartsAtZero(): void {
		$counts = $this->call('tables')['zeroCounts'];
		$this->assertSame(
			['commentsRemoved', 'trackedChangesAccepted', 'trackedChangesDropped', 'hyperlinksFlattened', 'metadataFieldsScrubbed', 'fieldCodesStripped'],
			array_keys($counts)
		);
		$this->assertSame([0], array_values(array_unique($counts)));
	}

	public function testTheIdentityFieldsResolveToTheirNamespaces(): void {
		$this->assertSame(
			[
				['http://purl.org/dc/elements/1.1/', 'creator'],
				['urn:oasis:names:tc:opendocument:xmlns:meta:1.0', 'initial-creator'],
			],
			$this->call('fields', ['identityFields'])
		);
	}

	public function testTheDescriptiveFieldsResolveToTheirNamespaces(): void {
		$this->assertSame(
			[
				['http://purl.org/dc/elements/1.1/', 'title'],
				['http://purl.org/dc/elements/1.1/', 'subject'],
				['urn:oasis:names:tc:opendocument:xmlns:meta:1.0', 'keyword'],
				['http://purl.org/dc/elements/1.1/', 'description'],
			],
			$this->call('fields', ['descriptiveFields'])
		);
	}

	public function testNoFieldIsBothScrubbedAndMasked(): void {
		$identity    = array_column($this->call('fields', ['identityFields']), 1);
		$descriptive = array_column($this->call('fields', ['descriptiveFields']), 1);
		$this->assertSame([], array_intersect($identity, $descriptive));
	}
}
