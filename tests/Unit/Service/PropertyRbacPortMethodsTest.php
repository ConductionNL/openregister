<?php

/**
 * Unit tests for PropertyRbacPortMethods, the port-facing methods of PropertyRbacHandler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The port's write check and field-rules read, run through a real PropertyRbacHandler.
 */
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversTrait(\OCA\OpenRegister\Service\PropertyRbacPortMethods::class)]
final class PropertyRbacPortMethodsTest extends TestCase {

	/**
	 * The lifecycle field-rules source the handler asks.
	 *
	 * @var FieldRulesSourceInterface&MockObject
	 */
	private FieldRulesSourceInterface&MockObject $fieldRules;

	/**
	 * A fresh field-rules source for every test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->fieldRules = $this->createMock(FieldRulesSourceInterface::class);
	}//end setUp()

	/**
	 * The handler under test, for ann in group g1 (not an administrator).
	 *
	 * @return PropertyRbacHandler The handler.
	 */
	private function handler(): PropertyRbacHandler {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ann');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn(['g1']);
		$groups->method('isAdmin')->willReturn(false);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller(userSession: $session, groupManager: $groups),
			rules: new PropertyRbacRules(conditionMatcher: $this->createMock(ConditionMatcher::class), stateFieldRules: $this->fieldRules),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end handler()

	/**
	 * A schema where only g3 may update `budget`, and `name` is ungoverned.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name' => ['type' => 'string'],
				'budget' => ['type' => 'number', 'authorization' => ['update' => ['g3']]],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * A changed governed property the caller may not update is refused; the ungoverned one is not.
	 *
	 * @return void
	 */
	public function testAChangedGovernedPropertyIsRefused(): void {
		$this->fieldRules->method('resolve')->willReturn(new StateFieldRules());

		$refused = $this->handler()->unauthorizedWrites(
			schema: self::schema(),
			write: new PropertyWrite(stored: ['name' => 'Old', 'budget' => 10], isCreate: false, incoming: ['name' => 'New', 'budget' => 20])
		);

		self::assertSame(['budget'], $refused);
	}//end testAChangedGovernedPropertyIsRefused()

	/**
	 * The stored object reaches the check: resubmitting the stored value on an update is no write.
	 *
	 * @return void
	 */
	public function testResubmittingTheStoredValueIsNoWrite(): void {
		$this->fieldRules->method('resolve')->willReturn(new StateFieldRules());

		$refused = $this->handler()->unauthorizedWrites(
			schema: self::schema(),
			write: new PropertyWrite(stored: ['budget' => 10], isCreate: false, incoming: ['budget' => 10])
		);

		self::assertSame([], $refused);
	}//end testResubmittingTheStoredValueIsNoWrite()

	/**
	 * The create flag reaches the check: on a create the same value is still a write, so it is refused.
	 *
	 * @return void
	 */
	public function testOnACreateTheSameValueIsStillAWrite(): void {
		$this->fieldRules->method('resolve')->willReturn(new StateFieldRules());

		$refused = $this->handler()->unauthorizedWrites(
			schema: self::schema(),
			write: new PropertyWrite(stored: ['budget' => 10], isCreate: true, incoming: ['budget' => 10])
		);

		self::assertSame(['budget'], $refused);
	}//end testOnACreateTheSameValueIsStillAWrite()

	/**
	 * A field the object's state hides is refused when it changes, read off the stored object.
	 *
	 * @return void
	 */
	public function testAFieldTheStateHidesIsRefused(): void {
		$stored = ['name' => 'Old', 'status' => 'closed'];
		$this->fieldRules->expects(self::once())->method('resolve')
			->with(self::isInstanceOf(Schema::class), $stored)
			->willReturn(new StateFieldRules(state: 'closed', fields: new StateFieldLists(hidden: ['name'])));

		$refused = $this->handler()->unauthorizedWrites(
			schema: self::schema(),
			write: new PropertyWrite(stored: $stored, isCreate: false, incoming: ['name' => 'New'])
		);

		self::assertSame(['name'], $refused);
	}//end testAFieldTheStateHidesIsRefused()

	/**
	 * The field rules for an object are the source's answer for that schema and object, unchanged.
	 *
	 * @return void
	 */
	public function testStateFieldRulesForReturnsTheSourcesRules(): void {
		$schema = self::schema();
		$object = ['status' => 'open'];
		$rules  = new StateFieldRules(state: 'open', fields: new StateFieldLists(readOnly: ['budget']));
		$this->fieldRules->expects(self::once())->method('resolve')->with($schema, $object)->willReturn($rules);

		self::assertSame($rules, $this->handler()->stateFieldRulesFor(schema: $schema, object: $object));
	}//end testStateFieldRulesForReturnsTheSourcesRules()
}//end class
