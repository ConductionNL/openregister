<?php

/**
 * PlatformShareRoutingListener::refusal: why a platform share of an object is refused, if it is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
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

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Listener\PlatformShareRoutingListener;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Sharing\PlatformShareGate;
use OCA\OpenRegister\Service\Sharing\PlatformShareObjects;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCP\Constants;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A record whose schema is unknown or not offered is refused as such; a share granting a bit an object has no verb for is refused by name.
 */
#[CoversClass(\OCA\OpenRegister\Listener\PlatformShareRoutingListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformShareGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformShareObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\PlatformSharePermissions::class)]
class PlatformShareRefusalTest extends TestCase {
	private function listener(?Schema $schema, bool $fails = false): PlatformShareRoutingListener {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		if ($fails === true) {
			$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		} else {
			$schemas->method('find')->with('8')->willReturn($schema);
		}
		return new PlatformShareRoutingListener(
			request: $this->createMock(IRequest::class),
			shareObjects: new PlatformShareObjects(objects: $this->createMock(MagicMapperInterface::class), schemas: $schemas),
			container: new OneServiceContainer(PlatformShareGate::class, new PlatformShareGate(sharing: $this->createMock(ObjectSharingServiceInterface::class))),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	private function schema(mixed $offered): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['platformSharing' => $offered]);
		return $schema;
	}

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('8');
		return $object;
	}

	public function testARecordOfAnOfferedSchemaMayBeSharedForReadAndUpdate(): void {
		$listener = $this->listener($this->schema(true));
		$this->assertNull($listener->refusal($this->object(), Constants::PERMISSION_READ));
		$this->assertNull($listener->refusal($this->object(), Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE));
	}

	public function testARecordNotOfferedOrOfAnUnreadableSchemaIsRefused(): void {
		$expected = 'This record is not offered for sharing here';
		$this->assertSame($expected, $this->listener($this->schema(false))->refusal($this->object(), Constants::PERMISSION_READ));
		$this->assertSame($expected, $this->listener($this->schema('true'))->refusal($this->object(), Constants::PERMISSION_READ));
		$this->assertSame($expected, $this->listener(null, true)->refusal($this->object(), Constants::PERMISSION_READ));
	}

	public function testAShareWithoutAVerbForEveryBitIsRefusedWithTheReason(): void {
		$listener = $this->listener($this->schema(true));
		$this->assertSame('A share must grant at least one permission', $listener->refusal($this->object(), 0));
		$reason = $listener->refusal($this->object(), Constants::PERMISSION_READ | Constants::PERMISSION_DELETE);
		$this->assertIsString($reason);
		$this->assertNotSame('This record is not offered for sharing here', $reason);
	}
}
