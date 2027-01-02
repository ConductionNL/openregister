<?php

/**
 * Tests for AccessLinkProjector: what one object publishes through a link.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\Sharing;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use OCA\OpenRegister\Service\Sharing\AccessLinkSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkProjector::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\Sharing\AccessLinkReaderSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\AccessLinkSubject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
class AccessLinkProjectorTest extends TestCase {

	private SchemaMapper&MockObject $schemas;
	private PropertyRbacHandler&MockObject $properties;
	private bool $anonymous = false;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas    = $this->createMock(SchemaMapper::class);
		$this->properties = $this->createMock(PropertyRbacHandler::class);
	}

	private function projector(): AccessLinkProjector {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAsAnonymous')->willReturnCallback(
			function (callable $operation): mixed {
				$this->anonymous = true;
				try {
					return $operation();
				} finally {
					$this->anonymous = false;
				}
			}
		);

		return new AccessLinkProjector(
			sources: new AccessLinkReaderSources(objects: $objects, subjects: new AccessLinkSubject()),
			filters: new AccessLinkReaderFilters(
				schemas: $this->schemas,
				properties: $this->properties,
				timeline: $this->createMock(ObjectTimelineInterface::class),
				masks: new ExplicitRevealMasks()
			),
			logger: new NullLogger()
		);
	}

	private function object(string $schema = '2'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('object-uuid');
		$object->setName('Bezwaar 2026-001');
		$object->setDescription('123456782');
		$object->setRegister('1');
		$object->setSchema($schema);
		$object->setOwner('behandelaar');
		$object->setOrganisation('gemeente');
		$object->setObject(['onderwerp' => 'Bezwaar', 'bsn' => '123456782']);

		return $object;
	}

	public function testOnlyReadablePropertiesAndAllowListedSelfKeysArePublishedAsNobody(): void {
		$this->schemas->method('find')->willReturn(new Schema());
		$this->properties->expects($this->once())
			->method('filterReadableProperties')
			->willReturnCallback(
				function (Schema $schema, array $object): array {
					$this->assertTrue($this->anonymous, 'the property rules must judge the reader as nobody');
					unset($object['bsn']);
					return $object;
				}
			);

		$body = $this->projector()->project(object: $this->object());

		$this->assertSame('Bezwaar', $body['onderwerp']);
		$this->assertArrayNotHasKey('bsn', $body);
		$this->assertSame('object-uuid', $body['id']);
		$this->assertSame('Bezwaar 2026-001', $body['@self']['name']);
		$this->assertArrayNotHasKey('owner', $body['@self']);
		$this->assertArrayNotHasKey('organisation', $body['@self']);
	}

	public function testASelfCopyOfAWithheldPropertyIsLeftOut(): void {
		$schema = new Schema();
		$schema->setConfiguration(['objectDescriptionField' => 'bsn', 'objectNameField' => 'onderwerp']);
		$this->schemas->method('find')->willReturn($schema);
		$this->properties->method('filterReadableProperties')->willReturn(['onderwerp' => 'Bezwaar']);

		$self = $this->projector()->project(object: $this->object())['@self'];

		$this->assertArrayNotHasKey('description', $self, 'the description copies the withheld bsn');
		$this->assertSame('Bezwaar 2026-001', $self['name'], 'the name copies a published property');
	}

	public function testASchemaThatDoesNotResolvePublishesNoPropertiesAndNoCopies(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$this->properties->expects($this->never())->method('filterReadableProperties');

		$body = $this->projector()->project(object: $this->object());

		$this->assertSame(['@self', 'id'], array_keys($body));
		foreach (['name', 'description', 'summary'] as $copy) {
			$this->assertArrayNotHasKey($copy, $body['@self']);
		}

		$this->assertSame('object-uuid', $body['@self']['id']);
	}

	public function testAnObjectWithoutASchemaPublishesNoPropertiesButKeepsItsSelf(): void {
		$this->schemas->expects($this->never())->method('find');

		$body = $this->projector()->project(object: $this->object(schema: ''));

		$this->assertArrayNotHasKey('onderwerp', $body);
		$this->assertSame('Bezwaar 2026-001', $body['@self']['name']);
	}

}//end class
