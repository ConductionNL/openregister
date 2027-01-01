<?php

/**
 * Tests for the example set's email links.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-link-mail-to-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A fragment links a mail to an organisation, once, and remove deletes the link.
 */
class ExampleSetEmailLinksTest extends ExampleSetTestCase {

	/**
	 * Set up an organisation schema and the cast.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store->offer(register: 'crm', schema: 'client');
		$this->app(app: 'openregister', fragment: $this->castFile());
	}//end setUp()

	/**
	 * An organisation with the given links.
	 *
	 * @param array<int, array<string, mixed>> $rows The link rows.
	 *
	 * @return void
	 */
	private function organisationWithLinks(array $rows): void {
		$this->app(app: 'alpha', fragment: [
			'objects'    => [['key' => 'oost', 'register' => 'crm', 'schema' => 'client', 'data' => ['name' => 'Buurtvereniging Oost']]],
			'emailLinks' => $rows,
		]);
	}//end organisationWithLinks()

	/**
	 * The subsidy mail, declared by its Message-ID.
	 *
	 * @param array<string, mixed> $extra Fields to add or replace.
	 *
	 * @return array<string, mixed>
	 */
	private static function subsidyMail(array $extra = []): array {
		return [...[
			'object'    => '{{object:oost.id}}',
			'messageId' => '<subsidie-6-okt@zuiddrecht.nl>',
			'subject'   => 'Subsidieformulier en de lijst met documenten gestuurd.',
			'sender'    => 'esra.demir@zuiddrecht.nl',
			'mailDate'  => '2026-10-06T16:05:00+02:00',
			'linkedBy'  => '{{cast:esra.uid}}',
		], ...$extra];
	}//end subsidyMail()

	/**
	 * The link is on the object, with the mail as it shows, written once, and remove deletes it.
	 *
	 * @return void
	 */
	public function testALinkIsWrittenOnceAndRemoved(): void {
		$this->organisationWithLinks(rows: [['key' => 'subsidie', 'data' => self::subsidyMail()]]);
		$plan = $this->catalogue->gather(set: 'demo');

		$this->assertSame([], $this->installer->check(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()))['refusals']);
		$this->assertSame([], $this->emailLinks, 'the check writes no link');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertCount(1, $this->emailLinks);
		$link = array_values($this->emailLinks)[0]->jsonSerialize();
		$this->assertSame('Subsidieformulier en de lijst met documenten gestuurd.', $link['subject']);
		$this->assertSame('esra.demir@zuiddrecht.nl', $link['sender']);
		$mailDate = (new \DateTime($link['mailDate']))->setTimezone(new \DateTimeZone('UTC'));
		$this->assertSame('2026-10-06T14:05:00+00:00', $mailDate->format('c'));
		$this->assertSame('esra.demir', $link['linkedBy']);
		$this->assertSame('<subsidie-6-okt@zuiddrecht.nl>', $link['mailMessageUid']);
		$this->assertSame([0, 0], [$link['mailAccountId'], $link['mailMessageId']], 'a declared mail has no Mail ids');
		$this->assertNotNull($link['registerId']);
		$this->assertSame('example-set:alpha/subsidie', json_decode((string) $link['metadata'], true)['source']);

		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertCount(1, $this->emailLinks, 'a kept link is written once');

		$removed = $this->remover->remove(set: 'demo');
		$this->assertSame([], $removed['failed']);
		$this->assertSame([], $this->emailLinks);
	}//end testALinkIsWrittenOnceAndRemoved()

	/**
	 * A real Mail message (a GreenMail test account's) is linked by its ids, and the shipping app links it without linkedBy.
	 *
	 * @return void
	 */
	public function testARealMailMessageIsLinkedByItsIds(): void {
		$row = self::subsidyMail(extra: ['mailAccountId' => 3, 'mailMessageId' => 41]);
		unset($row['messageId'], $row['linkedBy']);
		$this->organisationWithLinks(rows: [['key' => 'subsidie', 'data' => $row]]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$link = array_values($this->emailLinks)[0]->jsonSerialize();
		$this->assertSame([3, 41, 'alpha'], [$link['mailAccountId'], $link['mailMessageId'], $link['linkedBy']]);
	}//end testARealMailMessageIsLinkedByItsIds()

	/**
	 * A link carries the sender's name and the details the board shows under
	 * the subject (DqZaakEmail): direction, recipient, attachments, how it was
	 * linked and its archive copy, beside the set's source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/email-link-sender-name-and-details/spec.md#scenario-the-lindelaan-mail
	 */
	public function testALinkCarriesTheSenderNameAndItsDetails(): void {
		$row = self::subsidyMail(extra: [
			'senderName'      => 'Esra Demir',
			'direction'       => 'inbound',
			'recipientName'   => 'Buurtvereniging Oost',
			'attachmentCount' => 1,
			'linkedVia'       => 'mailbox',
			'archivedAs'      => 'pdf',
		]);
		$this->organisationWithLinks(rows: [['key' => 'subsidie', 'data' => $row]]);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$link = array_values($this->emailLinks)[0]->jsonSerialize();
		$this->assertSame('Esra Demir', $link['senderName']);
		$this->assertSame(
			[
				'direction'       => 'inbound',
				'recipientName'   => 'Buurtvereniging Oost',
				'attachmentCount' => 1,
				'linkedVia'       => 'mailbox',
				'archivedAs'      => 'pdf',
				'mailboxName'     => null,
			],
			$link['details']
		);
		$this->assertSame('example-set:alpha/subsidie', json_decode((string) $link['metadata'], true)['source']);
	}//end testALinkCarriesTheSenderNameAndItsDetails()

	/**
	 * `--refresh` writes a held link again from today's declaration, so a
	 * changed detail reaches it; without `--refresh` the held link is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-rewrites-every-object-the-set-declares
	 */
	public function testARefreshWritesTheLinkAgainFromTodaysDeclaration(): void {
		$this->organisationWithLinks(rows: [['key' => 'subsidie', 'data' => self::subsidyMail(extra: ['mailboxName' => 'Woo-postvak'])]]);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->organisationWithLinks(rows: [['key' => 'subsidie', 'data' => self::subsidyMail(extra: ['mailboxName' => 'het Woo-postvak'])]]);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$held = array_values($this->emailLinks)[0]->jsonSerialize();
		$this->assertSame('Woo-postvak', $held['details']['mailboxName'], 'a plain install keeps the held link');

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: ($plan + ['refresh' => true]), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['alpha/subsidie' => 'refreshed'], $report['emailLinks']);
		$this->assertCount(1, $this->emailLinks, 'the old link is taken away, not doubled');
		$this->assertSame('het Woo-postvak', array_values($this->emailLinks)[0]->jsonSerialize()['details']['mailboxName']);
	}//end testARefreshWritesTheLinkAgainFromTodaysDeclaration()

	/**
	 * A faulty link is refused at check time and nothing is written.
	 *
	 * @param array<string, mixed> $data   The row's fields.
	 * @param string               $reason A part of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedLinks')]
	public function testACheckRefusesAFaultyLink(array $data, string $reason): void {
		$this->organisationWithLinks(rows: [['key' => 'bad', 'data' => $data]]);

		$refusals = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()))['refusals'];

		$this->assertCount(1, $refusals);
		$this->assertStringContainsString($reason, $refusals[0]);
	}//end testACheckRefusesAFaultyLink()

	/**
	 * The faulty links and a part of their refusal.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedLinks(): array {
		$noMail = self::subsidyMail();
		unset($noMail['messageId']);

		return [
			'no object'       => [self::subsidyMail(extra: ['object' => '']), 'needs the object it is on'],
			'no subject'      => [self::subsidyMail(extra: ['subject' => '']), 'needs a subject'],
			'no mail'         => [$noMail, 'messageId, or mailAccountId and mailMessageId'],
			'foreign linker'  => [self::subsidyMail(extra: ['linkedBy' => 'nobody']), 'not an account the set creates or adopts'],
			'no moment'       => [self::subsidyMail(extra: ['mailDate' => 'gisteren']), 'mailDate is a date and time'],
			'unknown field'   => [self::subsidyMail(extra: ['folder' => 'INBOX']), 'not an email link field'],
			'bad direction'   => [self::subsidyMail(extra: ['direction' => 'sideways']), 'direction is inbound or outbound'],
			'bad linked via'  => [self::subsidyMail(extra: ['linkedVia' => 'pigeon']), 'linkedVia is manual, mailbox or file'],
			'bad attachments' => [self::subsidyMail(extra: ['attachmentCount' => -1]), 'attachmentCount is a whole number of 0 or more'],
		];
	}//end refusedLinks()
}//end class
