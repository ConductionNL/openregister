<?php

/**
 * An update entry names only the fields whose value changed: null over an absent or null field is no change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditFlowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
class AuditTrailMapperNullDiffTest extends TestCase {

	/**
	 * A stored object holding the given data.
	 *
	 * @param array<string, mixed> $data Its data.
	 *
	 * @return ObjectEntity
	 */
	private static function object(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('u-7');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject($data);
		$object->setVersion('1.0.0');
		return $object;
	}//end object()

	/**
	 * The changed payload of an update from old to new.
	 *
	 * @param array<string, mixed> $old The stored data.
	 * @param array<string, mixed> $new The saved data.
	 *
	 * @return array<string, mixed>
	 */
	private function changed(array $old, array $new): array {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException(message: 'not registered'));
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$services = new AuditTrailMapperServices(
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			userSession: $session,
			request: $request
		);
		$mapper = new AuditTrailMapper(db: $this->createMock(originalClassName: IDBConnection::class), services: $services);
		$trail = $mapper->buildEntry(change: new AuditedChange(old: self::object(data: $old), new: self::object(data: $new), action: 'update'));

		return $trail->getChanged();
	}//end changed()

	/**
	 * A save that carries the whole record forward, nulls included, names only the field it changed.
	 *
	 * @return void
	 */
	public function testNullOverAnAbsentOrNullFieldIsNoChange(): void {
		$changed = $this->changed(
			old: ['firstName' => 'Audit', 'iban' => 'NL91ABNA0417164300', 'bsn' => null],
			new: ['firstName' => 'Audit', 'iban' => 'NL02RABO0123456789', 'bsn' => null, 'phone' => null, 'endDate' => null],
		);

		$this->assertArrayHasKey(key: 'iban', array: $changed);
		$this->assertSame(expected: ['old' => 'NL91ABNA0417164300', 'new' => 'NL02RABO0123456789'], actual: $changed['iban']);
		foreach (['firstName', 'bsn', 'phone', 'endDate'] as $same) {
			$this->assertArrayNotHasKey(key: $same, array: $changed, message: $same . ' did not change');
		}
	}//end testNullOverAnAbsentOrNullFieldIsNoChange()

	/**
	 * Leaving out a field that was null removes nothing; leaving out a field with a value still does.
	 *
	 * @return void
	 */
	public function testOnlyAFieldWithAValueCanBeRemoved(): void {
		$changed = $this->changed(old: ['title' => 'A', 'note' => null, 'tag' => 'x'], new: ['title' => 'A']);

		$this->assertArrayNotHasKey(key: 'note', array: $changed);
		$this->assertSame(expected: ['old' => 'x', 'new' => null], actual: $changed['tag']);
	}//end testOnlyAFieldWithAValueCanBeRemoved()

	/**
	 * A value over null, and null over a value, are still changes.
	 *
	 * @return void
	 */
	public function testAValueAppearingOrClearingIsAChange(): void {
		$changed = $this->changed(old: ['a' => null, 'b' => 'x'], new: ['a' => 'y', 'b' => null]);

		$this->assertSame(expected: ['old' => null, 'new' => 'y'], actual: $changed['a']);
		$this->assertSame(expected: ['old' => 'x', 'new' => null], actual: $changed['b']);
	}//end testAValueAppearingOrClearingIsAChange()
}//end class
