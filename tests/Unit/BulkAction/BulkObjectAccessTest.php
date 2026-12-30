<?php

/**
 * Unit tests for the member helpers on BulkObjectAccess.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BulkAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BulkAction;

use OCA\OpenRegister\BulkAction\BulkObjectAccess;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The schema of a member is read without RBAC, and a call runs as the actor when there is one.
 *
 * @coversDefaultClass \OCA\OpenRegister\BulkAction\BulkObjectAccess
 */
class BulkObjectAccessTest extends TestCase {

	/**
	 * The object operations double.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private $objects;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private $schemas;

	/**
	 * The helper under test.
	 *
	 * @var BulkObjectAccess
	 */
	private BulkObjectAccess $access;

	/**
	 * Build fresh doubles for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->access  = new BulkObjectAccess($this->objects, $this->schemas, new NullLogger());

	}//end setUp()

	/**
	 * An object of schema 12.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function member(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema('12');

		return $object;

	}//end member()

	/**
	 * The schema is read by the member's schema id, without multitenancy or RBAC.
	 *
	 * @return void
	 */
	#[CoversFunction('schemaOf')]
	public function testSchemaOfReadsWithoutRbac(): void {
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')
			->with('12', [], false, false)
			->willReturn($schema);

		$this->assertSame($schema, $this->access->schemaOf(object: self::member()));

	}//end testSchemaOfReadsWithoutRbac()

	/**
	 * A schema that cannot be read answers null instead of throwing.
	 *
	 * @return void
	 */
	#[CoversFunction('schemaOf')]
	public function testSchemaOfAnswersNullWhenTheSchemaCannotBeRead(): void {
		$this->schemas->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull($this->access->schemaOf(object: self::member()));

	}//end testSchemaOfAnswersNullWhenTheSchemaCannotBeRead()

	/**
	 * Without an actor the call runs directly, never through runAs.
	 *
	 * @return void
	 */
	#[CoversFunction('asActor')]
	public function testAsActorWithoutAnActorRunsTheCallDirectly(): void {
		$this->objects->expects($this->never())->method('runAs');

		$this->assertSame(['ran' => 'direct'], $this->access->asActor(actor: null, call: static fn (): array => ['ran' => 'direct']));

	}//end testAsActorWithoutAnActorRunsTheCallDirectly()

	/**
	 * With an actor the call runs as that user, and its answer is passed back.
	 *
	 * @return void
	 */
	#[CoversFunction('asActor')]
	public function testAsActorRunsTheCallAsTheActor(): void {
		$actor = $this->createMock(IUser::class);
		$this->objects->expects($this->once())->method('runAs')
			->with($actor)
			->willReturnCallback(static fn (IUser $user, callable $call): array => ['as' => 'actor'] + $call());

		$answer = $this->access->asActor(actor: $actor, call: static fn (): array => ['ran' => 'call']);

		$this->assertSame(['as' => 'actor', 'ran' => 'call'], $answer);

	}//end testAsActorRunsTheCallAsTheActor()
}//end class
