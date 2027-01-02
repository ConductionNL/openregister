<?php

/**
 * JsonLdNodes builds the thing node and the document node of one rendered object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\JsonLd\JsonLdNodes;
use OCA\OpenRegister\Service\JsonLd\JsonLdPage;
use OCA\OpenRegister\Service\JsonLd\JsonLdTarget;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(JsonLdNodes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(JsonLdContextService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(JsonLdPage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(JsonLdTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdRelationProperties::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdOrTerms::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdRouteSlug::class)]
final class JsonLdNodesTest extends TestCase {

	/**
	 * The nodes under test.
	 *
	 * @var JsonLdNodes
	 */
	private JsonLdNodes $nodes;

	/**
	 * The register and schema of the objects.
	 *
	 * @var JsonLdTarget
	 */
	private JsonLdTarget $target;

	/**
	 * A URL generator that spells the object route out, and a schema with one relation.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $params = []): string => 'https://nc.test/api/objects/'
				. $params['register'] . '/' . $params['schema'] . '/' . $params['id']
		);
		$this->nodes = new JsonLdNodes(contextService: new JsonLdContextService($urls), urlGenerator: $urls);

		$register = new Register();
		$register->setSlug('personen');
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('persoon');
		$schema->setProperties(['name' => ['type' => 'string'], 'partner' => ['type' => 'string', '$ref' => 'persoon']]);
		$this->target = new JsonLdTarget(register: $register, schema: $schema);
	}//end setUp()

	/**
	 * Without a stored uri the document IRI is the object route, and the thing IRI is it plus `#this`.
	 *
	 * @return void
	 */
	public function testTheDocumentIriFallsBackToTheObjectRoute(): void {
		$page = new JsonLdPage(target: $this->target, relatedIris: []);
		[$thing, $document] = $this->nodes->of(renderedObject: ['name' => 'Jansen', '@self' => ['id' => 'u-1']], page: $page);

		$this->assertSame('https://nc.test/api/objects/personen/persoon/u-1#this', $thing['@id']);
		$this->assertSame(['@id' => 'https://nc.test/api/objects/personen/persoon/u-1'], $thing['foaf:isPrimaryTopicOf']);
		$this->assertSame('Jansen', $thing['name']);
		$this->assertSame('https://nc.test/api/objects/personen/persoon/u-1', $document['@id']);
		$this->assertSame(['foaf:Document', 'or:ObjectDocument'], $document['@type']);
		$this->assertSame(['@id' => 'https://nc.test/api/objects/personen/persoon/u-1#this'], $document['foaf:primaryTopic']);
	}//end testTheDocumentIriFallsBackToTheObjectRoute()

	/**
	 * A stored uri is the document IRI, and a related UUID points at the related thing.
	 *
	 * @return void
	 */
	public function testAStoredUriAndARelatedThing(): void {
		$page = new JsonLdPage(target: $this->target, relatedIris: ['u-2' => 'https://example.org/doc/2']);
		[$thing, $document] = $this->nodes->of(
			renderedObject: ['name' => 'Jansen', 'partner' => 'u-2', '@self' => ['id' => 'u-1', 'uri' => 'https://example.org/doc/1']],
			page: $page
		);

		$this->assertSame('https://example.org/doc/1#this', $thing['@id']);
		$this->assertSame('https://example.org/doc/2#this', $thing['partner']);
		$this->assertSame('https://example.org/doc/1', $document['@id']);
	}//end testAStoredUriAndARelatedThing()

	/**
	 * The thing IRI of a document IRI is the document IRI plus `#this`.
	 *
	 * @return void
	 */
	public function testTheThingIriOfADocument(): void {
		$this->assertSame('https://example.org/doc/1#this', JsonLdNodes::thingIri(documentIri: 'https://example.org/doc/1'));
	}//end testTheThingIriOfADocument()
}//end class
