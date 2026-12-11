<?php

/**
 * A Nextcloud Mail account with a synced inbox, for the email integration's
 * browser tests (integration-email-tab.spec.ts).
 *
 * The CI instance has no IMAP server, so Mail can never sync. OpenRegister's
 * email picker and link endpoint read Mail's own cache tables
 * (mail_accounts, mail_mailboxes, mail_messages, mail_recipients), so this
 * script writes the rows a sync would have written: one account for admin,
 * an INBOX and an Archief folder, and three messages in the INBOX with their
 * senders and RFC Message-IDs. Idempotent: a re-run finds the account by its
 * address and leaves everything in place.
 *
 * Run from the server root: `php <path>/mail-cache.php`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

require_once getcwd() . '/lib/base.php';

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

const ADDRESS = 'e2e-mail@gemeente.example';

$db = \OCP\Server::get(IDBConnection::class);

$find = $db->getQueryBuilder();
$find->select('id')->from('mail_accounts')->where($find->expr()->eq('email', $find->createNamedParameter(ADDRESS)));
$existing = $find->executeQuery()->fetchOne();
if ($existing !== false) {
	echo 'mail cache already present (account ' . $existing . ")\n";
	exit(0);
}

$account = $db->getQueryBuilder();
$account->insert('mail_accounts')->values([
	'user_id' => $account->createNamedParameter('admin'),
	'name' => $account->createNamedParameter('Gemeente e2e'),
	'email' => $account->createNamedParameter(ADDRESS),
	'inbound_host' => $account->createNamedParameter('imap.invalid'),
	'inbound_port' => $account->createNamedParameter('993'),
	'inbound_ssl_mode' => $account->createNamedParameter('ssl'),
	'inbound_user' => $account->createNamedParameter(ADDRESS),
	'outbound_host' => $account->createNamedParameter('smtp.invalid'),
	'outbound_port' => $account->createNamedParameter('465'),
	'outbound_ssl_mode' => $account->createNamedParameter('ssl'),
	'outbound_user' => $account->createNamedParameter(ADDRESS),
]);
$account->executeStatement();
$accountId = $account->getLastInsertId();

$mailboxIds = [];
foreach (['INBOX', 'INBOX.Archief'] as $name) {
	$mailbox = $db->getQueryBuilder();
	$mailbox->insert('mail_mailboxes')->values([
		'name' => $mailbox->createNamedParameter($name),
		'name_hash' => $mailbox->createNamedParameter(md5($name)),
		'account_id' => $mailbox->createNamedParameter($accountId, IQueryBuilder::PARAM_INT),
		'messages' => $mailbox->createNamedParameter(0, IQueryBuilder::PARAM_INT),
		'unseen' => $mailbox->createNamedParameter(0, IQueryBuilder::PARAM_INT),
		'delimiter' => $mailbox->createNamedParameter('.'),
	]);
	$mailbox->executeStatement();
	$mailboxIds[$name] = $mailbox->getLastInsertId();
}

$messages = [
	[1, 'Bezwaar tegen beschikking Westervaart', 'j.devries@burger.example', '2026-11-02 09:15:00'],
	[2, 'Aanvullende stukken bezwaar Westervaart', 'j.devries@burger.example', '2026-11-09 14:40:00'],
	[3, 'Planning hoorzitting', 'secretariaat@commissie.example', '2026-11-16 11:05:00'],
];
foreach ($messages as [$uid, $subject, $from, $sent]) {
	$message = $db->getQueryBuilder();
	$message->insert('mail_messages')->values([
		'uid' => $message->createNamedParameter($uid, IQueryBuilder::PARAM_INT),
		'message_id' => $message->createNamedParameter('<e2e-' . $uid . '@gemeente.example>'),
		'mailbox_id' => $message->createNamedParameter($mailboxIds['INBOX'], IQueryBuilder::PARAM_INT),
		'subject' => $message->createNamedParameter($subject),
		'sent_at' => $message->createNamedParameter(strtotime($sent . ' UTC'), IQueryBuilder::PARAM_INT),
	]);
	$message->executeStatement();
	$messageId = $message->getLastInsertId();

	$sender = $db->getQueryBuilder();
	$sender->insert('mail_recipients')->values([
		'message_id' => $sender->createNamedParameter($messageId, IQueryBuilder::PARAM_INT),
		'type' => $sender->createNamedParameter(0, IQueryBuilder::PARAM_INT),
		'email' => $sender->createNamedParameter($from),
	]);
	$sender->executeStatement();
}

echo 'seeded mail cache (account ' . $accountId . ")\n";
