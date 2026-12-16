<?php

/**
 * The statement a user accepts before the application is used, per version.
 *
 * WHY THE VERSION IS THE WHOLE POINT (design D-1). Recording that somebody
 * accepted "the privacy statement" is worth nothing the day the statement
 * changes: the record then says a person agreed to a text nobody can produce
 * any more. So the acceptance carries the version it was given for, and
 * publishing a new version puts every user back in front of it.
 *
 * 🔑 AN UNREADABLE STATEMENT REFUSES (ADR-005). A stored statement that cannot
 * be decoded reads as no statement at all, which means nothing is asked and
 * nothing is recorded. That is the closed direction here: the alternative is a
 * blank page shown as if it were the text somebody agreed to.
 *
 * WHERE THE ACCEPTANCE LIVES. In the user's own configuration, keyed per app,
 * because it is a fact about one account and it must survive without a table of
 * its own. The audit trail carries the same fact for the security officer, so
 * the evidence does not depend on a preference a user could clear.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hardening;

use DateTime;
use InvalidArgumentException;
use Throwable;

/**
 * Publishes the statement, and records who accepted which version.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hardening
 */
class StatementService implements StatementServiceInterface {

	/**
	 * Where the published statement is stored, as JSON.
	 *
	 * @var string
	 */
	public const STATEMENT_KEY = 'hardening_statement';

	/**
	 * The user preference holding the accepted version and the time.
	 *
	 * @var string
	 */
	public const ACCEPTANCE_KEY = 'hardening_statement_accepted';

	/**
	 * Constructor.
	 *
	 * @param PlatformConfiguration $platform The app configuration stores the published statement, the
	 *                                        system configuration one user's acceptance.
	 * @param HardeningAuditWriter  $audit    Records the publication and the acceptance.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PlatformConfiguration $platform,
		private readonly HardeningAuditWriter $audit,
	) {

	}//end __construct()

	/**
	 * The statement in force, or null when nothing is published.
	 *
	 * @return array{version: string, title: string, body: string, publishedAt: string, publishedBy: string}|null The statement.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function published(): ?array {
		$decoded = self::decodedObject(raw: $this->storedStatement());
		if ($decoded === null) {
			return null;
		}

		return self::statementFrom(decoded: $decoded);
	}//end published()

	/**
	 * The stored statement JSON, or an empty string when it cannot be read.
	 *
	 * @return string The raw value.
	 */
	private function storedStatement(): string {
		try {
			return $this->platform->appConfig->getValueString(HardeningPolicy::APP_ID, self::STATEMENT_KEY, '');
		} catch (Throwable) {
			return '';
		}
	}//end storedStatement()

	/**
	 * A stored JSON object as an array, or null when blank or not an object or list.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return array<mixed>|null The decoded value.
	 */
	private static function decodedObject(string $raw): ?array {
		if (trim($raw) === '') {
			return null;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end decodedObject()

	/**
	 * The statement a decoded value holds, or null without a version or a text.
	 *
	 * @param array<mixed> $decoded The decoded statement.
	 *
	 * @return array{version: string, title: string, body: string, publishedAt: string, publishedBy: string}|null The statement.
	 */
	private static function statementFrom(array $decoded): ?array {
		$version = (string)($decoded['version'] ?? '');
		$body = (string)($decoded['body'] ?? '');
		if ($version === '' || $body === '') {
			return null;
		}

		return [
			'version' => $version,
			'title' => (string)($decoded['title'] ?? ''),
			'body' => $body,
			'publishedAt' => (string)($decoded['publishedAt'] ?? ''),
			'publishedBy' => (string)($decoded['publishedBy'] ?? ''),
		];

	}//end statementFrom()

	/**
	 * Publish a statement, or a new version of one.
	 *
	 * @param StatementPublication $publication The version, the text, the heading and who published it; trimmed before use.
	 *
	 * @return array{version: string, title: string, body: string, publishedAt: string, publishedBy: string} The statement now in force.
	 *
	 * @throws InvalidArgumentException When the version or the text is missing.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function publish(StatementPublication $publication): array {
		return $this->publishStatement(publication: $publication->trimmed());
	}//end publish()

	/**
	 * Store a publication as the statement in force, and audit the version it replaces.
	 *
	 * @param StatementPublication $publication The trimmed publication.
	 *
	 * @return array{version: string, title: string, body: string, publishedAt: string, publishedBy: string} The statement now in force.
	 *
	 * @throws InvalidArgumentException When the version or the text is missing.
	 */
	private function publishStatement(StatementPublication $publication): array {
		self::assertPublishable(publication: $publication);

		$before = ($this->published()['version'] ?? '');

		$statement = [
			'version' => $publication->version,
			'title' => $publication->title,
			'body' => $publication->body,
			'publishedAt' => (new DateTime())->format('c'),
			'publishedBy' => $publication->publishedBy,
		];

		$this->platform->appConfig->setValueString(HardeningPolicy::APP_ID, self::STATEMENT_KEY, (string)json_encode($statement));
		$this->audit->accepted(change: new HardeningFact(fact: 'statement.published', before: $before, after: $publication->version));

		return $statement;
	}//end publishStatement()

	/**
	 * Refuse a publication without a version or a text.
	 *
	 * @param StatementPublication $publication The trimmed publication.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the version or the text is missing.
	 */
	private static function assertPublishable(StatementPublication $publication): void {
		if ($publication->version === '') {
			throw new InvalidArgumentException('A statement carries a version, so an acceptance can name one.');
		}

		if ($publication->body === '') {
			throw new InvalidArgumentException('A statement carries the text a user is asked to accept.');
		}
	}//end assertPublishable()

	/**
	 * Withdraw the statement, so nothing is asked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function withdraw(): void {
		$before = ($this->published()['version'] ?? '');
		$this->platform->appConfig->setValueString(HardeningPolicy::APP_ID, self::STATEMENT_KEY, '');
		$this->audit->accepted(change: new HardeningFact(fact: 'statement.withdrawn', before: $before, after: ''));

	}//end withdraw()

	/**
	 * What one user has accepted, or null when they have accepted nothing.
	 *
	 * @param string $userId The account.
	 *
	 * @return array{version: string, acceptedAt: string}|null The acceptance.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function acceptanceOf(string $userId): ?array {
		if (trim($userId) === '') {
			return null;
		}

		$decoded = self::decodedObject(raw: $this->storedAcceptance(userId: $userId));
		if ($decoded === null) {
			return null;
		}

		return self::acceptanceFrom(decoded: $decoded);
	}//end acceptanceOf()

	/**
	 * The stored acceptance JSON of one user, or an empty string when it cannot be read.
	 *
	 * @param string $userId The account.
	 *
	 * @return string The raw value.
	 */
	private function storedAcceptance(string $userId): string {
		try {
			return (string)$this->platform->config->getUserValue($userId, HardeningPolicy::APP_ID, self::ACCEPTANCE_KEY, '');
		} catch (Throwable) {
			return '';
		}
	}//end storedAcceptance()

	/**
	 * The acceptance a decoded value holds, or null without a version.
	 *
	 * @param array<mixed> $decoded The decoded acceptance.
	 *
	 * @return array{version: string, acceptedAt: string}|null The acceptance.
	 */
	private static function acceptanceFrom(array $decoded): ?array {
		$version = (string)($decoded['version'] ?? '');
		if ($version === '') {
			return null;
		}

		return [
			'version' => $version,
			'acceptedAt' => (string)($decoded['acceptedAt'] ?? ''),
		];

	}//end acceptanceFrom()

	/**
	 * Whether this user is asked before the application renders.
	 *
	 * An anonymous caller is never asked: there is nobody to record the
	 * acceptance against, and a statement accepted by nobody is not evidence.
	 *
	 * @param string $userId The account, or an empty string for an anonymous caller.
	 *
	 * @return bool True when the statement must be shown and accepted first.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function needsAcceptance(string $userId): bool {
		$statement = $this->published();
		if ($statement === null || trim($userId) === '') {
			return false;
		}

		$acceptance = $this->acceptanceOf(userId: $userId);
		if ($acceptance === null) {
			return true;
		}

		return $acceptance['version'] !== $statement['version'];

	}//end needsAcceptance()

	/**
	 * Record that this user accepted this version.
	 *
	 * The version is checked against the one in force rather than trusted from
	 * the request: a client that posts an old version would otherwise close the
	 * gate on a text the user was never shown.
	 *
	 * @param string $userId  The account accepting.
	 * @param string $version The version they were shown.
	 *
	 * @return array{version: string, acceptedAt: string} The acceptance as recorded.
	 *
	 * @throws InvalidArgumentException When nothing is published, or the version is not the one in force.
	 *
	 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-a-published-statement-is-accepted-before-use-per-version-req-ihc-001
	 */
	#[\Override]
	public function accept(string $userId, string $version): array {
		$statement = $this->statementToAccept(userId: $userId);
		$this->refuseAnotherVersion(version: $version, statement: $statement);

		$acceptance = [
			'version' => $statement['version'],
			'acceptedAt' => (new DateTime())->format('c'),
		];

		$this->storeAcceptance(userId: $userId, acceptance: $acceptance);
		$this->auditAcceptance(userId: $userId, acceptance: $acceptance);

		return $acceptance;

	}//end accept()

	/**
	 * The statement in force, when there is one and an account to accept it.
	 *
	 * @param string $userId The account accepting.
	 *
	 * @return array<string, string> The published statement.
	 *
	 * @throws InvalidArgumentException When nothing is published, or no account is named.
	 */
	private function statementToAccept(string $userId): array {
		$statement = $this->published();
		if ($statement === null) {
			throw new InvalidArgumentException('This instance publishes no statement, so there is nothing to accept.');
		}

		if (trim($userId) === '') {
			throw new InvalidArgumentException('An acceptance is recorded against an account.');
		}

		return $statement;

	}//end statementToAccept()

	/**
	 * Refuse, and audit the refusal, when the version shown is not the one in force.
	 *
	 * @param string                $version   The version the user was shown.
	 * @param array<string, string> $statement The published statement.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the version is not the one in force.
	 */
	private function refuseAnotherVersion(string $version, array $statement): void {
		if (trim($version) === $statement['version']) {
			return;
		}

		$this->audit->refused(
			change: new HardeningFact(fact: 'statement.accepted', before: trim($version), after: $statement['version']),
			refusal: 'The version accepted is not the version in force.'
		);

		throw new InvalidArgumentException(
			'The statement has moved on to version ' . $statement['version'] . '. Read it again before accepting.'
		);

	}//end refuseAnotherVersion()

	/**
	 * Store the acceptance on the account.
	 *
	 * @param string                $userId     The account accepting.
	 * @param array<string, string> $acceptance The version and the moment.
	 *
	 * @return void
	 */
	private function storeAcceptance(string $userId, array $acceptance): void {
		$this->platform->config->setUserValue(
			$userId,
			HardeningPolicy::APP_ID,
			self::ACCEPTANCE_KEY,
			(string)json_encode($acceptance)
		);

	}//end storeAcceptance()

	/**
	 * Audit the acceptance, naming the account.
	 *
	 * @param string                $userId     The account accepting.
	 * @param array<string, string> $acceptance The version and the moment.
	 *
	 * @return void
	 */
	private function auditAcceptance(string $userId, array $acceptance): void {
		$this->audit->accepted(
			change: new HardeningFact(
				fact: 'statement.accepted',
				before: '',
				after: [
					'user' => $userId,
					'version' => $acceptance['version'],
					'acceptedAt' => $acceptance['acceptedAt'],
				]
			)
		);

	}//end auditAcceptance()
}//end class
