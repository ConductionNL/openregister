<?php

/**
 * The routes besides the object render: facets, exports, access links and the
 * list render path never answer an explicit-reveal value unmasked.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Export\ExportRequest;
use OCA\OpenRegister\Service\Export\ExportServiceAccess;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RowRedaction;
use OCA\OpenRegister\Service\FieldEncryptionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasker;
use OCA\OpenRegister\Service\Rbac\RevealRecording;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExportService::class)]
#[UsesClass(\OCA\OpenRegister\Db\StoredEntity::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VirtualCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationRender::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(ExportServiceAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasker::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Service\FieldDecryptionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\WithheldProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealMaskRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealRecording::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RowRedaction::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class ExplicitRevealRoutesTest extends TestCase {

	private const BSN = '123457609';

	private const MASK = '*****7609';

	/**
	 * A person schema whose BSN is explicit-reveal.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('brpPerson');
		$schema->setProperties([
			'displayName' => ['type' => 'string', 'facetable' => true],
			'citizenServiceNumber' => [
				'type' => 'string',
				'facetable' => true,
				'authorization' => ['read' => [['group' => 'sensitive']], 'audit' => true, 'reveal' => 'explicit'],
			],
		]);
		$schema->setConfiguration(['objectNameField' => 'citizenServiceNumber']);

		return $schema;
	}//end schema()

	/**
	 * An instance without its constructor, with these private properties set.
	 *
	 * @param string               $class      The class.
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return object The instance.
	 */
	private function bare(string $class, array $properties = []): object {
		$reflection = new ReflectionClass($class);
		$instance = $reflection->newInstanceWithoutConstructor();
		foreach ($properties as $name => $value) {
			$reflection->getProperty($name)->setValue($instance, $value);
		}

		return $instance;
	}//end bare()

	/**
	 * Call a private method.
	 *
	 * @param object       $instance The instance.
	 * @param string       $method   The method.
	 * @param array<mixed> $args     Named arguments.
	 *
	 * @return mixed What it returns.
	 */
	private function call(object $instance, string $method, array $args): mixed {
		return (new ReflectionClass($instance))->getMethod($method)->invokeArgs($instance, $args);
	}//end call()

	/**
	 * No facet is offered on it, whatever the caller may read.
	 *
	 * @return void
	 */
	public function testNoFacetOnIt(): void {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($rbac);
		$facets = $this->bare(MagicFacetHandler::class, ['container' => $container]);

		$this->assertFalse($this->call($facets, 'callerMayFacet', ['schema' => $this->schema(), 'property' => 'citizenServiceNumber']));
		$this->assertTrue($this->call($facets, 'callerMayFacet', ['schema' => $this->schema(), 'property' => 'displayName']));
	}//end testNoFacetOnIt()

	/**
	 * An export writes it masked.
	 *
	 * @return void
	 */
	public function testAnExportWritesItMasked(): void {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$access = new ExportServiceAccess(
			groupManager: $this->createMock(IGroupManager::class),
			propertyRbacHandler: $rbac,
			reveal: (new ReflectionClass(ExplicitReveal::class))->newInstanceWithoutConstructor()
		);
		$export = $this->bare(ExportService::class, ['access' => $access]);
		$object = new ObjectEntity();
		$object->setObject(['displayName' => 'Sanne', 'citizenServiceNumber' => self::BSN]);

		$this->call($export, 'getHeaders', ['request' => new ExportRequest(schema: $this->schema())]);

		$this->assertSame(self::MASK, $this->call($export, 'getObjectValue', ['object' => $object, 'header' => 'citizenServiceNumber']));
		$this->assertSame('Sanne', $this->call($export, 'getObjectValue', ['object' => $object, 'header' => 'displayName']));
	}//end testAnExportWritesItMasked()

	/**
	 * An access link reads it masked.
	 *
	 * @return void
	 */
	public function testAnAccessLinkReadsItMasked(): void {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('filterReadableProperties')->willReturnArgument(1);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn($this->schema());
		$filters = new AccessLinkReaderFilters(schemas: $schemas, properties: $rbac, timeline: $this->createMock(ObjectTimelineInterface::class));
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAsAnonymous')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$sources = new AccessLinkReaderSources(objects: $objects, subjects: new AccessLinkSubject());
		$reader = new AccessLinkProjector(sources: $sources, filters: $filters, logger: $this->createMock(LoggerInterface::class), masks: new \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks());
		$object = new ObjectEntity();
		$object->setSchema('7');
		$object->setObject(['citizenServiceNumber' => self::BSN]);

		$this->assertSame(self::MASK, $this->call($reader, 'filteredProperties', ['object' => $object])['citizenServiceNumber']);
	}//end testAnAccessLinkReadsItMasked()

	/**
	 * A list row is masked and its `@self` name copy withheld, whatever `_rbac` says.
	 *
	 * @return void
	 */
	public function testAListRowIsMaskedWithItsNameCopy(): void {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$masker = new ExplicitRevealMasker(new ExplicitReveal(), $rbac, $this->createMock(IUserSession::class), new RevealRecording($this->createMock(LoggerInterface::class)));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($masker);
		$render = $this->bare(RenderObject::class, ['runtime' => new \OCA\OpenRegister\Service\Object\RenderRuntime(logger: $this->createMock(\Psr\Log\LoggerInterface::class), extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(), container: $container)]);

		$row = $this->call($render, 'maskRowReveals', [
			'row' => ['id' => '11111111-1111-4111-8111-111111111111', 'citizenServiceNumber' => self::BSN, '@self' => ['name' => self::BSN]],
			'schema' => $this->schema(),
		]);

		$this->assertSame(self::MASK, $row['citizenServiceNumber']);
		$this->assertNull($row['@self']['name']);
	}//end testAListRowIsMaskedWithItsNameCopy()

	/**
	 * A rendered entity loses the copy of the value on `@self` too, not only the body.
	 *
	 * @return void
	 */
	public function testAnEntityIsMaskedWithItsNameCopy(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('11111111-1111-4111-8111-111111111111');
		$entity->setName(self::BSN);
		$entity->setObject(['citizenServiceNumber' => self::BSN]);

		$this->call($this->masking(), 'maskEntityReveals', ['entity' => $entity, 'schema' => $this->schema()]);

		$this->assertSame(self::MASK, $entity->getObject()['citizenServiceNumber']);
		$this->assertNull($entity->getName());
	}//end testAnEntityIsMaskedWithItsNameCopy()

	/**
	 * An encrypted list row is masked after decryption: the mask is of the value, not of its ciphertext.
	 *
	 * @return void
	 */
	public function testAnEncryptedRowIsMaskedAfterDecryption(): void {
		$schema = $this->schema();
		$properties = $schema->getProperties();
		$properties['citizenServiceNumber']['x-openregister-encrypted'] = true;
		$schema->setProperties($properties);

		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$rbac->method('filterReadableProperties')->willReturnArgument(1);
		$encryption = $this->createMock(FieldEncryptionHandler::class);
		$encryption->method('decryptInScope')->willReturnCallback(
			static fn (array $data): array => (['citizenServiceNumber' => self::BSN] + $data)
		);
		$render = $this->bare(RenderObject::class, ['runtime' => $this->maskingRuntime($encryption)]);
		$reflection = new ReflectionClass($render);
		$reflection->getProperty('propertyRbacHandler')->setValue($render, $rbac);
		$reflection->getProperty('schemasCache')->setValue($render, [7 => $schema]);

		$row = $this->call($render, 'redactArrayRow', [
			'pass' => new RowRedaction(),
			'row' => ['citizenServiceNumber' => 'ciphertext-9999', '@self' => ['schema' => 7]],
		]);

		$this->assertSame(self::MASK, $row['citizenServiceNumber']);
	}//end testAnEncryptedRowIsMaskedAfterDecryption()

	/**
	 * A render that can mask explicit-reveal values.
	 *
	 * @return RenderObject The render.
	 */
	private function masking(): RenderObject {
		return $this->bare(RenderObject::class, ['runtime' => $this->maskingRuntime(null)]);
	}//end masking()

	/**
	 * The runtime of a render that can mask explicit-reveal values.
	 *
	 * @param FieldEncryptionHandler|null $encryption The field encryption handler, if any.
	 *
	 * @return \OCA\OpenRegister\Service\Object\RenderRuntime The runtime.
	 */
	private function maskingRuntime(?FieldEncryptionHandler $encryption): \OCA\OpenRegister\Service\Object\RenderRuntime {
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);
		$masker = new ExplicitRevealMasker(new ExplicitReveal(), $rbac, $this->createMock(IUserSession::class), new RevealRecording($this->createMock(LoggerInterface::class)));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($masker);

		return new \OCA\OpenRegister\Service\Object\RenderRuntime(logger: $this->createMock(\Psr\Log\LoggerInterface::class), extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(fieldEncryption: $encryption), container: $container);
	}//end maskingRuntime()
}//end class
