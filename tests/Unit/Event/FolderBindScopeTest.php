<?php

/**
 * The object scope a folder access denial carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\FolderAccessDeniedEvent;
use OCA\OpenRegister\Event\FolderBindScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The event reads the object's uuid, register and schema from the scope it is given.
 */
#[CoversClass(FolderBindScope::class)]
#[CoversClass(FolderAccessDeniedEvent::class)]
final class FolderBindScopeTest extends TestCase {

	/**
	 * A denial with a scope exposes the scope's values on the event.
	 *
	 * @return void
	 */
	public function testTheEventExposesTheScopeItIsGiven(): void {
		$event = new FolderAccessDeniedEvent(
			folderId: '42',
			actorUid: 'alice',
			reason: 'not a folder',
			scope: new FolderBindScope(objectUuid: 'obj-1', register: 3, schema: 9)
		);

		$this->assertSame(expected: ['obj-1', 3, 9], actual: [$event->objectUuid, $event->register, $event->schema]);
		$this->assertSame(expected: ['42', 'alice', 'not a folder'], actual: [$event->folderId, $event->actorUid, $event->reason]);
	}//end testTheEventExposesTheScopeItIsGiven()

	/**
	 * A denial without a scope, or with a partly known one, leaves the unknown values null.
	 *
	 * @return void
	 */
	public function testUnknownValuesStayNull(): void {
		$bare    = new FolderAccessDeniedEvent(folderId: '42', actorUid: 'system', reason: 'not found');
		$partial = new FolderAccessDeniedEvent(folderId: '42', actorUid: 'system', reason: 'not found', scope: new FolderBindScope(objectUuid: 'obj-1'));

		$this->assertSame(expected: [null, null, null], actual: [$bare->objectUuid, $bare->register, $bare->schema]);
		$this->assertSame(expected: ['obj-1', null, null], actual: [$partial->objectUuid, $partial->register, $partial->schema]);
	}//end testUnknownValuesStayNull()
}//end class
