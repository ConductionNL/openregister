<?php

/**
 * SliceGraph: a stored shapes slice parsed without loading anything remote.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\SchemaImport\Rdf\InlineJsonLdLoader;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfDocumentParser;
use OCA\OpenRegister\Service\Shacl\AttachedSlices;
use OCA\OpenRegister\Service\Shacl\SliceRequest;
use OCA\OpenRegister\Service\Shacl\SliceGraph;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Throwable;

#[CoversClass(SliceGraph::class)]
#[UsesClass(AttachedSlices::class)]
#[UsesClass(SliceRequest::class)]
#[UsesClass(RdfDocumentParser::class)]
#[UsesClass(InlineJsonLdLoader::class)]
final class SliceGraphTest extends TestCase {
	private const NODE_SHAPE = 'http://www.w3.org/ns/shacl#NodeShape';

	/**
	 * A context file the library's default loader would read from disk.
	 *
	 * @var string
	 */
	private string $contextFile = '';

	protected function setUp(): void {
		$this->contextFile = (string) tempnam(sys_get_temp_dir(), 'ctx');
		file_put_contents($this->contextFile, json_encode(['@context' => ['sh' => 'http://www.w3.org/ns/shacl#']]));
	}//end setUp()

	protected function tearDown(): void {
		@unlink($this->contextFile);
	}//end tearDown()

	/**
	 * A JSON-LD slice whose context is named by a path, not written inline.
	 *
	 * @return string
	 */
	private function sliceWithRemoteContext(): string {
		return (string) json_encode(['@context' => 'file://'.$this->contextFile, '@id' => 'https://data.example/shapes#Adres', '@type' => 'sh:NodeShape']);
	}//end sliceWithRemoteContext()

	public function testTurtleAndInlineJsonLdParse(): void {
		$turtle = (new SliceGraph())->of(body: '<https://data.example/shapes#Adres> a <'.self::NODE_SHAPE.'> .', format: 'turtle');
		$jsonLd = (new SliceGraph())->of(
			body: (string) json_encode(['@context' => ['sh' => 'http://www.w3.org/ns/shacl#'], '@id' => 'https://data.example/shapes#Adres', '@type' => 'sh:NodeShape']),
			format: 'jsonld'
		);

		self::assertCount(expectedCount: 1, haystack: $turtle->allOfType(type: self::NODE_SHAPE));
		self::assertCount(expectedCount: 1, haystack: $jsonLd->allOfType(type: self::NODE_SHAPE));
	}//end testTurtleAndInlineJsonLdParse()

	public function testAJsonLdSliceNamingARemoteContextIsRefused(): void {
		try {
			(new SliceGraph())->of(body: $this->sliceWithRemoteContext(), format: 'jsonld');
			self::fail(message: 'a context named by a URL or path must not be loaded');
		} catch (Throwable $refused) {
			$messages = [];
			for ($cause = $refused; $cause !== null; $cause = $cause->getPrevious()) {
				$messages[] = $cause->getMessage();
			}

			self::assertStringContainsString(needle: 'is not loaded', haystack: implode(' | ', $messages), message: 'InlineJsonLdLoader refused the context');
		}
	}//end testAJsonLdSliceNamingARemoteContextIsRefused()

	public function testAnAttachedSliceNamingARemoteContextHasNoOtherFormat(): void {
		$schema = new Schema();
		$schema->setConfiguration(['shacl' => ['shapes' => [['uuid' => 'a', 'format' => 'jsonld', 'body' => $this->sliceWithRemoteContext()]]]]);

		self::assertNull(actual: (new AttachedSlices())->bodyOf(schema: $schema, request: new SliceRequest(uuid: 'a', format: 'turtle')));
	}//end testAnAttachedSliceNamingARemoteContextHasNoOtherFormat()
}//end class
