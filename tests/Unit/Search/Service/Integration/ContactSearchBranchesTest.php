<?php

/**
 * The branches of ContactSearch its main test does not reach.
 *
 * A failing contacts backend answers no rows and logs why; a disabled contacts
 * manager is not asked; a value that is not a plain string reads as empty; the
 * answer stops at the limit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Integration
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Integration;

use OCA\OpenRegister\Search\Service\Integration\ContactSearch;
use OCP\Contacts\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Search\Service\Integration\ContactSearch::class)]
final class ContactSearchBranchesTest extends TestCase {

	public function testAFailingBackendAnswersNoRowsAndLogsWhy(): void {
		$contacts = $this->createMock(IManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->method('search')->willThrowException(new \RuntimeException('carddav down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[ContactSearch] The contacts search failed: carddav down',
			$this->callback(static fn (array $context): bool => isset($context['file'], $context['line']))
		);

		$this->assertSame([], (new ContactSearch(contactsManager: $contacts, logger: $logger))->search(query: 'jansen'));
	}//end testAFailingBackendAnswersNoRowsAndLogsWhy()

	public function testADisabledContactsManagerIsNotAsked(): void {
		$contacts = $this->createMock(IManager::class);
		$contacts->method('isEnabled')->willReturn(false);
		$contacts->expects($this->never())->method('search');

		$search = new ContactSearch(contactsManager: $contacts, logger: $this->createMock(LoggerInterface::class));
		$this->assertSame([], $search->search(query: 'jansen'));
	}//end testADisabledContactsManagerIsNotAsked()

	public function testAValueThatIsNotAPlainStringReadsAsEmpty(): void {
		$contacts = $this->createMock(IManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->expects($this->once())->method('search')->with('pi', $this->anything(), $this->anything())->willReturn(
			[
				['UID' => 'c-1', 'FN' => 'Piet', 'EMAIL' => [['nested@example.nl']], 'ORG' => []],
				['UID' => 'c-2', 'FN' => 'Klaas', 'EMAIL' => new \stdClass(), 'ORG' => 7],
			]
		);

		$rows = (new ContactSearch(contactsManager: $contacts, logger: $this->createMock(LoggerInterface::class)))->search(query: '  pi  ');

		$this->assertSame('', $rows[0]['email']);
		$this->assertSame('', $rows[0]['organisation']);
		$this->assertSame('', $rows[0]['addressbook']);
		$this->assertSame('', $rows[1]['email']);
		$this->assertSame('7', $rows[1]['organisation']);
	}//end testAValueThatIsNotAPlainStringReadsAsEmpty()

	public function testTheAnswerStopsAtTheLimit(): void {
		$found = [];
		for ($i = 0; $i < (ContactSearch::LIMIT + 5); $i++) {
			$found[] = ['UID' => 'c-' . $i, 'FN' => 'Contact ' . $i];
		}

		$contacts = $this->createMock(IManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->expects($this->once())->method('search')
			->with('co', ['FN', 'EMAIL', 'ORG'], ['limit' => ContactSearch::LIMIT])
			->willReturn($found);

		$rows = (new ContactSearch(contactsManager: $contacts, logger: $this->createMock(LoggerInterface::class)))->search(query: 'co');

		$this->assertCount(ContactSearch::LIMIT, $rows);
		$this->assertSame('c-24', $rows[24]['uid']);
	}//end testTheAnswerStopsAtTheLimit()
}//end class
