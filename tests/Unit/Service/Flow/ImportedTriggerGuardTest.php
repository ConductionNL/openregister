<?php

declare(strict_types=1);

/**
 * ImportedTriggerGuard Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidatorInterface;
use OCA\OpenRegister\Service\Flow\ImportedTriggerGuard;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which triggers of an imported flow are held back from going live.
 */
#[CoversClass(ImportedTriggerGuard::class)]
#[UsesClass(Flow::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ImportedTriggerGuardTest extends TestCase {

	/**
	 * A flow with the given nodes.
	 *
	 * @param array $nodes The node list.
	 */
	private function flowWith(array $nodes): Flow {
		$flow = new Flow();
		$flow->setNodes($nodes);

		return $flow;
	}//end flowWith()

	/**
	 * A schedule trigger node with the given config.
	 *
	 * @param array $config The node config.
	 */
	private function trigger(array $config): array {
		return ['id' => 't1', 'type' => 'openregister.trigger-schedule', 'config' => $config];
	}//end trigger()

	/**
	 * A session signed in as the given uid.
	 *
	 * @param string $uid The uid.
	 */
	private function sessionOf(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionOf()

	/**
	 * Without a session, a trigger naming a user is held, with its node id and the user.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testWithoutASessionATriggerNamingAUserIsHeld(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$hold = new ImportedTriggerGuard(userSession: $session);

		$held = $hold->heldTriggers(flow: $this->flowWith(nodes: [$this->trigger(config: ['cron' => '0 * * * *', 'runAs' => ' bob '])]));

		$this->assertSame([['node' => 't1', 'runAs' => 'bob']], $held);
	}//end testWithoutASessionATriggerNamingAUserIsHeld()

	/**
	 * With no session service at all, the hold counts the import as sessionless.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testWithoutASessionServiceTheImportCountsAsSessionless(): void {
		$hold = new ImportedTriggerGuard();

		$held = $hold->heldTriggers(flow: $this->flowWith(nodes: [['type' => 'x', 'config' => ['runAs' => 'bob']]]));

		$this->assertSame([['node' => '#0', 'runAs' => 'bob']], $held);
	}//end testWithoutASessionServiceTheImportCountsAsSessionless()

	/**
	 * A trigger stamped by the validator, one that names the importer, and one that names nobody all go live.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testStampedOwnAndAnonymousTriggersAreNotHeld(): void {
		$hold = new ImportedTriggerGuard(userSession: $this->sessionOf(uid: 'admin'));

		$held = $hold->heldTriggers(flow: $this->flowWith(nodes: [
			$this->trigger(config: ['runAs' => 'bob', 'runAsDeclaredBy' => 'admin']),
			$this->trigger(config: ['runAs' => 'admin']),
			$this->trigger(config: ['runAs' => '']),
			$this->trigger(config: []),
			['id' => 'n2', 'type' => 'action'],
			'not a node',
		]));

		$this->assertSame([], $held);
	}//end testStampedOwnAndAnonymousTriggersAreNotHeld()

	/**
	 * With a session, a trigger naming someone else without a stamp is still held.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testWithASessionAnUnstampedTriggerForSomeoneElseIsHeld(): void {
		$hold = new ImportedTriggerGuard(userSession: $this->sessionOf(uid: 'admin'));

		$held = $hold->heldTriggers(flow: $this->flowWith(nodes: [$this->trigger(config: ['runAs' => 'bob', 'runAsDeclaredBy' => ' '])]));

		$this->assertSame([['node' => 't1', 'runAs' => 'bob']], $held);
	}//end testWithASessionAnUnstampedTriggerForSomeoneElseIsHeld()

	/**
	 * validate() drops a bundle's own stamp from every node, then hands the flow to the trigger validator.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function testValidateDropsTheBundlesStampBeforeTheValidatorRuns(): void {
		$validator = $this->createMock(FlowTriggerValidatorInterface::class);
		$validator->expects($this->once())->method('validate')
			->with($this->callback(static fn (Flow $flow): bool => array_key_exists('runAsDeclaredBy', $flow->getNodes()[0]['config']) === false));
		$guard = new ImportedTriggerGuard(triggerValidator: $validator);
		$flow = $this->flowWith(nodes: [$this->trigger(config: ['runAs' => 'bob', 'runAsDeclaredBy' => 'bob']), ['id' => 'n2']]);

		$guard->validate(flow: $flow);

		$this->assertSame(['runAs' => 'bob'], $flow->getNodes()[0]['config']);
		$this->assertSame(['id' => 'n2'], $flow->getNodes()[1]);
	}//end testValidateDropsTheBundlesStampBeforeTheValidatorRuns()
}//end class
