<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantHolderCeiling;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Constants;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-ownership/spec.md
 */
class GrantHolderCeilingTest extends TestCase {

	/**
	 * The ceiling for each set of actions the schema's rules give.
	 *
	 * @return array<string, array{0: list<string>, 1: int}>
	 */
	public static function rules(): array {
		return [
			'nothing' => [[], 0],
			'update without read holds nothing' => [['update', 'delete'], 0],
			'read' => [['read'], Constants::PERMISSION_READ],
			'read and update' => [['read', 'update'], Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE],
			'everything' => [['read', 'update', 'delete'], Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE | Constants::PERMISSION_DELETE],
		];
	}//end rules()

	/**
	 * @param list<string> $give     The actions the rules give.
	 * @param int          $expected The ceiling.
	 */
	#[DataProvider('rules')]
	public function testTheCeilingIsWhatTheSchemasRulesGiveAskedWithoutTheRecord(array $give, int $expected): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$asked = [];
		$rules = $this->createMock(PermissionHandlerInterface::class);
		$rules->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use ($give, &$asked): bool {
				$asked[] = $ask->check();
				return in_array($ask->action, $give, true);
			}
		);

		$this->assertSame($expected, (new GrantHolderCeiling(schemas: $schemas, permissions: $rules))->held(object: $this->record(), uid: 'service-account'));
		foreach ($asked as $check) {
			$this->assertNull($check->object);
		}
	}//end testTheCeilingIsWhatTheSchemasRulesGiveAskedWithoutTheRecord()

	public function testASchemaThatCannotBeLoadedHoldsNothing(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		$rules = $this->createMock(PermissionHandlerInterface::class);
		$rules->method('hasPermission')->willReturn(true);

		$this->assertSame(0, (new GrantHolderCeiling(schemas: $schemas, permissions: $rules))->held(object: $this->record(), uid: 'service-account'));
	}//end testASchemaThatCannotBeLoadedHoldsNothing()

	private function record(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('record-1');
		$object->setSchema('12');
		$object->setAuthorization(['scope' => 'private']);

		return $object;
	}//end record()

	/**
	 * A rules check that fails withholds that action only, never grants it.
	 *
	 * @return void
	 */
	public function testARulesCheckThatFailsWithholdsThatAction(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$rules = $this->createMock(PermissionHandlerInterface::class);
		$rules->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask): bool {
				if ($ask->action === 'update') {
					throw new \RuntimeException('rules unreadable');
				}

				return true;
			}
		);

		$held = (new GrantHolderCeiling(schemas: $schemas, permissions: $rules))->held(object: $this->record(), uid: 'service-account');

		$this->assertSame(Constants::PERMISSION_READ | Constants::PERMISSION_DELETE, $held);
	}//end testARulesCheckThatFailsWithholdsThatAction()

	/**
	 * A failing read check holds nothing, whatever the other actions answer.
	 *
	 * @return void
	 */
	public function testAFailingReadCheckHoldsNothing(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$rules = $this->createMock(PermissionHandlerInterface::class);
		$rules->method('hasPermission')->willThrowException(new \RuntimeException('rules unreadable'));

		$this->assertSame(0, (new GrantHolderCeiling(schemas: $schemas, permissions: $rules))->held(object: $this->record(), uid: 'service-account'));
	}//end testAFailingReadCheckHoldsNothing()

}//end class
