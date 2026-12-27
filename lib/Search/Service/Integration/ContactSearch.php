<?php

/**
 * The contacts leaf's name search.
 *
 * Finds contacts by part of a name, an e-mail address or an organisation
 * through Nextcloud's contacts manager. The manager only searches the address
 * books registered for the current user, which are the ones that user may
 * read, so this class adds no second reach of its own and widens nothing.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Integration;

use OCP\Contacts\IManager;
use Psr\Log\LoggerInterface;

/**
 * Name search over the current user's readable address books.
 *
 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
 */
class ContactSearch {

	/**
	 * The shortest query that is searched. One letter matches most of an
	 * address book and tells the reader nothing.
	 *
	 * @var int
	 */
	public const MIN_QUERY_LENGTH = 2;

	/**
	 * The most rows one search answers.
	 *
	 * @var int
	 */
	public const LIMIT = 25;

	/**
	 * The vCard properties a query is matched against.
	 *
	 * @var string[]
	 */
	private const SEARCH_PROPERTIES = ['FN', 'EMAIL', 'ORG'];

	/**
	 * Constructor.
	 *
	 * @param IManager        $contactsManager Nextcloud's contacts manager.
	 * @param LoggerInterface $logger          Diagnostics.
	 */
	public function __construct(
		private readonly IManager $contactsManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Contacts matching the query.
	 *
	 * @param string $query Part of a name, e-mail address or organisation.
	 *
	 * @return array<int, array<string, string|int|null>> The rows (see row()).
	 *
	 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md#requirement-the-contacts-leaf-offers-a-name-search
	 */
	public function search(string $query): array {
		$query = trim($query);
		if (mb_strlen($query) < self::MIN_QUERY_LENGTH || $this->contactsManager->isEnabled() === false) {
			return [];
		}

		return $this->distinctRows(found: $this->found(query: $query));
	}//end search()

	/**
	 * The contacts manager's matches for the query; none, logged, when the search fails.
	 *
	 * @param string $query The trimmed query.
	 *
	 * @return array<int, array<string, mixed>> The matches.
	 */
	private function found(string $query): array {
		try {
			return $this->contactsManager->search($query, self::SEARCH_PROPERTIES, ['limit' => self::LIMIT]);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[ContactSearch] The contacts search failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end found()

	/**
	 * One row per contact uid, in the order found, capped at LIMIT; contacts without a uid are skipped.
	 *
	 * @param array<int, array<string, mixed>> $found The contacts manager's matches.
	 *
	 * @return array<int, array<string, string|int|null>> The rows (see row()).
	 */
	private function distinctRows(array $found): array {
		$rows = [];
		foreach ($found as $contact) {
			$uid = (string)($contact['UID'] ?? '');
			if ($uid === '' || isset($rows[$uid]) === true) {
				continue;
			}

			$rows[$uid] = self::row(uid: $uid, contact: $contact);
		}

		return array_slice(array_values($rows), 0, self::LIMIT);
	}//end distinctRows()

	/**
	 * The row for one contact.
	 *
	 * @param string               $uid     The contact's uid.
	 * @param array<string, mixed> $contact The contact as the contacts manager returns it.
	 *
	 * @return array<string, string|int|null> uid, fullName, email, organisation, addressbook, and the picker's
	 *                                        contactUid, displayName, org, addressbookId (int or null) and contactUri.
	 */
	private static function row(string $uid, array $contact): array {
		$row = [
			'uid' => $uid,
			'fullName' => (string)($contact['FN'] ?? ''),
			'email' => self::first(value: ($contact['EMAIL'] ?? '')),
			'organisation' => self::first(value: ($contact['ORG'] ?? '')),
			'addressbook' => (string)($contact['addressbook-key'] ?? ''),
		];

		return $row + self::pickerFields(row: $row, contact: $contact);
	}//end row()

	/**
	 * The same contact under the names CnContactPicker reads and links by: link-existing stores addressbookId and
	 * contactUri, so a row without them could be picked but never linked.
	 *
	 * @param array{uid: string, fullName: string, email: string, organisation: string, addressbook: string} $row     The row so far.
	 * @param array<string, mixed>                                                                          $contact The contact.
	 *
	 * @return array<string, string|int|null> contactUid, displayName, org, addressbookId (int or null) and contactUri.
	 */
	private static function pickerFields(array $row, array $contact): array {
		return [
			'contactUid' => $row['uid'],
			'displayName' => $row['fullName'],
			'org' => $row['organisation'],
			'addressbookId' => self::bookId(addressbook: $row['addressbook']),
			'contactUri' => (string)($contact['URI'] ?? ''),
		];
	}//end pickerFields()

	/**
	 * The numeric id of an address book key, or null when the key is not a number.
	 *
	 * @param string $addressbook The address book key.
	 *
	 * @return int|null The id.
	 */
	private static function bookId(string $addressbook): ?int {
		if (ctype_digit($addressbook) === true) {
			return (int)$addressbook;
		}

		return null;
	}//end bookId()

	/**
	 * The first value of a vCard property that may hold a list.
	 *
	 * @param mixed $value The raw property value.
	 *
	 * @return string The first value, or ''.
	 */
	private static function first(mixed $value): string {
		if (is_array($value) === true) {
			$value = (reset($value) ?? '');
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return (string)$value;
	}//end first()
}//end class
