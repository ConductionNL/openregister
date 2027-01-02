<?php

/**
 * NoteTriggerContext's fallbacks when the note or the link cannot be read.
 *
 * A note whose audience cannot be read narrows nobody away (the rule's own
 * recipients stand); a link actor whose name cannot be looked up is named by
 * its id, and the failure is logged at info level.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\AccessLinkNamesInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NoteAuthorNames;
use OCA\OpenRegister\Notifications\Service\Notification\NoteTriggerContext;
use OCP\Comments\ICommentsManager;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NoteTriggerContext::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\NoteAuthorNames::class)]
final class NoteTriggerContextFallbacksTest extends TestCase {

	public function testWithoutANoteIdTheRecipientsStandAndNoNoteIsRead(): void {
		$comments = $this->createMock(ICommentsManager::class);
		$comments->expects($this->never())->method('get');
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');

		$context = new NoteTriggerContext(logger: new NullLogger(), comments: $comments, groups: $groups);

		$this->assertSame(['anna', 'bert'], $context->withinAudience(['anna', 'bert'], ['noteId' => '']));
		$this->assertSame(['anna', 'bert'], $context->withinAudience(['anna', 'bert'], []));
	}//end testWithoutANoteIdTheRecipientsStandAndNoNoteIsRead()

	public function testWithoutACommentsManagerTheRecipientsStand(): void {
		$context = new NoteTriggerContext(logger: new NullLogger(), groups: $this->createMock(IGroupManager::class));

		$this->assertSame(['anna'], $context->withinAudience(['anna'], ['noteId' => '12']));
	}//end testWithoutACommentsManagerTheRecipientsStand()

	public function testANoteThatCannotBeReadLeavesTheRecipientsAlone(): void {
		$comments = $this->createMock(ICommentsManager::class);
		$comments->expects($this->once())->method('get')->with('12')->willThrowException(new \RuntimeException('gone'));
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');

		$context = new NoteTriggerContext(logger: new NullLogger(), comments: $comments, groups: $groups);

		$this->assertSame(['anna', 'bert'], $context->withinAudience(['anna', 'bert'], ['noteId' => '12']));
	}//end testANoteThatCannotBeReadLeavesTheRecipientsAlone()

	public function testALinkWhoseNameCannotBeLookedUpIsNamedByItsIdAndLogged(): void {
		$links = $this->createMock(AccessLinkNamesInterface::class);
		$links->method('linkName')->with('link-7')->willThrowException(new \RuntimeException('no such link'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('[NoteTriggerContext] link author not found: no such link');

		$enriched = (new NoteTriggerContext(logger: $logger, authors: new NoteAuthorNames(logger: $logger, links: $links)))
			->enrich(['actorType' => 'openregister_links', 'actorId' => 'link-7']);

		$this->assertSame('link-7', $enriched['note.author']);
		$this->assertSame('', $enriched['note.excerpt']);
	}//end testALinkWhoseNameCannotBeLookedUpIsNamedByItsIdAndLogged()

	public function testALinkActorWithoutTheLinkNamesServiceIsNamedByItsId(): void {
		$enriched = (new NoteTriggerContext(logger: new NullLogger()))->enrich(['actorType' => 'openregister_links', 'actorId' => 'link-8']);

		$this->assertSame('link-8', $enriched['note.author']);
	}//end testALinkActorWithoutTheLinkNamesServiceIsNamedByItsId()

	public function testAnotherActorTypeIsNamedByItsIdWithoutALookup(): void {
		$links = $this->createMock(AccessLinkNamesInterface::class);
		$links->expects($this->never())->method('linkName');

		$enriched = (new NoteTriggerContext(logger: new NullLogger(), authors: new NoteAuthorNames(logger: new NullLogger(), links: $links)))->enrich(['actorType' => 'guests', 'actorId' => 'g-1']);

		$this->assertSame('g-1', $enriched['note.author']);
	}//end testAnotherActorTypeIsNamedByItsIdWithoutALookup()
}//end class
