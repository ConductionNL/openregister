<?php

/**
 * Unit tests for TimelineEntryActions: reading, pinning, closing and withdrawing an entry.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\EntryPin;
use OCA\OpenRegister\Notifications\Service\Timeline\LanguageDetector;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryActions;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryGuards;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryRecords;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineEntryService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelinePermissionException;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(TimelineEntryActions::class)]
final class TimelineEntryActionsTest extends TestCase {

	private TimelineEntryMapper&MockObject $entryMapper;

	private TimelineVisibilityService&MockObject $visibility;

	private IUserSession&MockObject $userSession;

	private TimelineEntryActions $actions;

	protected function setUp(): void {
		parent::setUp();

		$this->entryMapper = $this->createMock(TimelineEntryMapper::class);
		$this->visibility  = $this->createMock(TimelineVisibilityService::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$this->actions = new TimelineEntryActions(
			records: new TimelineEntryRecords(
				entryMapper: $this->entryMapper,
				kinds: $this->createMock(TimelineKindService::class),
				languages: new LanguageDetector()
			),
			visibility: $this->visibility,
			guards: new TimelineEntryGuards(audience: new TimelineAudience(userSession: $this->userSession, groups: null)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	private function object(string $uuid = 'case-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema('3');

		return $object;
	}

	private function entryOn(string $objectUuid): TimelineEntry {
		$entry = new TimelineEntry();
		$entry->setUuid('entry-a');
		$entry->setObjectUuid($objectUuid);

		return $entry;
	}

	public function testAnEntryIsFoundOnlyThroughItsOwnObject(): void {
		$this->entryMapper->method('findByUuid')->willReturn($this->entryOn('case-1'));

		$this->assertSame('entry-a', $this->actions->get($this->object('case-1'), 'entry-a')?->getUuid());
		$this->assertNull($this->actions->get($this->object('case-2'), 'entry-a'));
	}

	public function testAReaderCannotPinAndNothingIsWritten(): void {
		$this->visibility->method('mayManage')->willReturn(false);
		$this->entryMapper->expects($this->never())->method('update');

		$this->expectException(TimelinePermissionException::class);

		$this->actions->pin($this->object(), new EntryPin(new TimelineEntry(), true));
	}

	public function testPinningNamesWhoPinnedIt(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('supervisor');
		$this->userSession->method('getUser')->willReturn($user);
		$this->visibility->method('mayManage')->willReturn(true);
		$this->entryMapper->method('update')->willReturnArgument(0);

		$entry = $this->actions->pin($this->object(), new EntryPin(new TimelineEntry(), true));

		$this->assertTrue($entry->getPinned());
		$this->assertSame('supervisor', $entry->getPinnedBy());
	}

	public function testAnEntryWithoutAFollowUpHasNothingToClose(): void {
		$this->visibility->method('mayManage')->willReturn(true);

		$this->expectException(TimelineValidationException::class);

		$this->actions->closeFollowUp($this->object(), new TimelineEntry());
	}

	public function testTheWithdrawalPrecheckTrimsTheReasonAndRefusesAnEmptyOne(): void {
		$this->visibility->method('mayManage')->willReturn(true);
		$this->entryMapper->expects($this->never())->method('update');

		$this->assertSame('wrongly filed', $this->actions->assertMayWithdraw($this->object(), '  wrongly filed '));

		$this->expectException(TimelineValidationException::class);
		$this->actions->assertMayWithdraw($this->object(), '   ');
	}

	public function testTheServiceKeepsTheWithdrawAuditActionAsAnAlias(): void {
		$this->assertSame(TimelineEntryActions::WITHDRAW_AUDIT_ACTION, TimelineEntryService::WITHDRAW_AUDIT_ACTION);
	}
}
