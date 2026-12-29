<?php

/**
 * OpenRegister BAG address lookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Bag
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Bag;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Finds the addresses at a postcode and house number in the bag register.
 *
 * The input is normalised the way the register stores it, so "2611 ab" finds
 * "2611AB". Withdrawn addresses are skipped. With only postcode and number
 * every letter and addition at that number is returned, so a form can ask
 * which one.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bag
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
 */
final class BagAddressLookup {

	/**
	 * The register of the BAG addresses (an alias of BagAddressRecord's).
	 */
	public const REGISTER = BagAddressRecord::REGISTER;

	/**
	 * The schema of a BAG address (an alias of BagAddressRecord's).
	 */
	public const SCHEMA = BagAddressRecord::SCHEMA;

	/**
	 * The status of a withdrawn address (an alias of BagAddressRecord's).
	 */
	public const WITHDRAWN = BagAddressRecord::WITHDRAWN;

	/**
	 * The most addresses one postcode and number can carry in an answer.
	 */
	private const LIMIT = 100;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads the bag register.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The addresses at a postcode and house number, optionally narrowed by letter and addition.
	 *
	 * @param string      $postcode   The postcode, in any case and with or without a space.
	 * @param string      $number     The house number.
	 * @param string|null $letter     The house letter, if any.
	 * @param string|null $addition   The house number addition, if any.
	 *
	 * @return array{results: list<array<string, mixed>>, total: int} The addresses; none when nothing matches.
	 *
	 * @throws InvalidArgumentException When the postcode or number is not one.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public function find(string $postcode, string $number, ?string $letter=null, ?string $addition=null): array {
		$asked = [
			'postcode' => self::normalisePostcode(postcode: $postcode),
			'number' => self::normaliseNumber(number: $number),
			'letter' => self::normaliseLetter(letter: $letter),
			'addition' => self::normaliseAddition(addition: $addition),
		];

		$results = self::answersFor(rows: $this->rowsAt(asked: $asked), asked: $asked);

		return ['results' => $results, 'total' => count($results)];
	}//end find()

	/**
	 * The stored address rows at the asked postcode and house number, up to the limit.
	 *
	 * Read without RBAC or multitenancy: the BAG is public reference data.
	 *
	 * @param array{postcode: string, number: int, letter: ?string, addition: ?string} $asked The normalised address asked for.
	 *
	 * @return array<int, mixed> The rows.
	 */
	private function rowsAt(array $asked): array {
		return (array) $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA),
			filters: ['postcode' => $asked['postcode'], 'huisnummer' => $asked['number'], '_limit' => self::LIMIT],
			_rbac: false,
			_multitenancy: false
		);
	}//end rowsAt()

	/**
	 * The answers for the rows that match the asked letter and addition, in answer order.
	 *
	 * @param array<int, mixed>                                                         $rows  The stored rows.
	 * @param array{postcode: string, number: int, letter: ?string, addition: ?string} $asked The normalised address asked for.
	 *
	 * @return list<array<string, mixed>> The answers.
	 */
	private static function answersFor(array $rows, array $asked): array {
		$results = [];
		foreach ($rows as $row) {
			$address = self::dataOf(row: $row);
			if (self::matches(address: $address, asked: $asked) === true) {
				$results[] = self::answer(address: $address);
			}
		}

		usort($results, static fn (array $a, array $b): int => self::compareAnswers(a: $a, b: $b));

		return $results;
	}//end answersFor()

	/**
	 * A postcode as stored: four digits not starting with 0, then two upper case letters, no space.
	 *
	 * Delegates to {@see BagAddressRecord}.
	 *
	 * @param string $postcode The postcode.
	 *
	 * @return string The normalised postcode.
	 *
	 * @throws InvalidArgumentException When it is not a Dutch postcode.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normalisePostcode(string $postcode): string {
		return BagAddressRecord::normalisePostcode(postcode: $postcode);
	}//end normalisePostcode()

	/**
	 * A house number as stored: an integer from 1 to 99999.
	 *
	 * Delegates to {@see BagAddressRecord}.
	 *
	 * @param string $number The number.
	 *
	 * @return int The number.
	 *
	 * @throws InvalidArgumentException When it is not a house number.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normaliseNumber(string $number): int {
		return BagAddressRecord::normaliseNumber(number: $number);
	}//end normaliseNumber()

	/**
	 * A house letter as stored: one upper case letter, or null.
	 *
	 * Delegates to {@see BagAddressRecord}.
	 *
	 * @param string|null $letter The letter.
	 *
	 * @return string|null The letter.
	 *
	 * @throws InvalidArgumentException When it is not one letter.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normaliseLetter(?string $letter): ?string {
		return BagAddressRecord::normaliseLetter(letter: $letter);
	}//end normaliseLetter()

	/**
	 * A house number addition as stored: up to four upper case letters or digits, or null.
	 *
	 * Delegates to {@see BagAddressRecord}.
	 *
	 * @param string|null $addition The addition.
	 *
	 * @return string|null The addition.
	 *
	 * @throws InvalidArgumentException When it is longer than four characters or not alphanumeric.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function normaliseAddition(?string $addition): ?string {
		return BagAddressRecord::normaliseAddition(addition: $addition);
	}//end normaliseAddition()

	/**
	 * Whether a stored address is a live one at the asked postcode, number, letter and addition.
	 *
	 * The search narrows; this decides, so stored values in another case or a
	 * store that ignores a filter can never answer another address. A null
	 * letter or addition in what was asked matches any.
	 *
	 * @param array<string, mixed>                                                     $address The stored address.
	 * @param array{postcode: string, number: int, letter: ?string, addition: ?string} $asked   What was asked, normalised.
	 *
	 * @return bool True when it matches.
	 */
	private static function matches(array $address, array $asked): bool {
		if ((string) ($address['status'] ?? '') === self::WITHDRAWN) {
			return false;
		}

		if (self::sameStreetNumber(address: $address, asked: $asked) === false) {
			return false;
		}

		return self::sameSuffix(address: $address, asked: $asked);
	}//end matches()

	/**
	 * Whether an address has the asked postcode and house number.
	 *
	 * @param array<string, mixed> $address The stored address.
	 * @param array<string, mixed> $asked   The normalised ask.
	 *
	 * @return bool
	 */
	private static function sameStreetNumber(array $address, array $asked): bool {
		return strtoupper(str_replace(' ', '', (string) ($address['postcode'] ?? ''))) === $asked['postcode']
			&& (int) ($address['huisnummer'] ?? 0) === $asked['number'];
	}//end sameStreetNumber()

	/**
	 * Whether an address has the asked house letter and addition; one the ask leaves out matches any.
	 *
	 * @param array<string, mixed> $address The stored address.
	 * @param array<string, mixed> $asked   The normalised ask.
	 *
	 * @return bool
	 */
	private static function sameSuffix(array $address, array $asked): bool {
		if ($asked['letter'] !== null && self::stored(value: ($address['huisletter'] ?? null)) !== $asked['letter']) {
			return false;
		}

		return $asked['addition'] === null || self::stored(value: ($address['huisnummertoevoeging'] ?? null)) === $asked['addition'];
	}//end sameSuffix()

	/**
	 * An address as the lookup answers it.
	 *
	 * @param array<string, mixed> $address The stored address.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private static function answer(array $address): array {
		return [
			'nummeraanduiding' => (string) ($address['identificatie'] ?? ''),
			'verblijfsobject'  => self::verblijfsobject(address: $address),
			'straat'           => (string) ($address['openbareRuimteNaam'] ?? ''),
			'huisnummer'       => (int) ($address['huisnummer'] ?? 0),
			'huisletter'       => self::stored(value: ($address['huisletter'] ?? null)),
			'toevoeging'       => self::stored(value: ($address['huisnummertoevoeging'] ?? null)),
			'postcode'         => strtoupper(str_replace(' ', '', (string) ($address['postcode'] ?? ''))),
			'plaats'           => (string) ($address['woonplaatsNaam'] ?? ''),
		];
	}//end answer()

	/**
	 * The addressable object's identification: the embedded object's id or the plain value, null when absent or empty.
	 *
	 * @param array<string, mixed> $address One address from the lookup response.
	 *
	 * @return string|null The verblijfsobject identification.
	 */
	private static function verblijfsobject(array $address): ?string {
		$object = ($address['adresseerbaarObject'] ?? ($address['verblijfsobject'] ?? null));
		if (is_array($object) === true) {
			$object = self::identifierOf(object: $object);
		}

		if ($object === null || $object === '') {
			return null;
		}

		return (string) $object;
	}//end verblijfsobject()

	/**
	 * The identifier an embedded object carries: its `identificatie`, else its `id`.
	 *
	 * @param array<string, mixed> $object The embedded object.
	 *
	 * @return mixed
	 */
	private static function identifierOf(array $object): mixed {
		return ($object['identificatie'] ?? ($object['id'] ?? null));
	}//end identifierOf()

	/**
	 * Order answers by letter, then addition; the plain number first.
	 *
	 * @param array<string, mixed> $a An answer.
	 * @param array<string, mixed> $b Another answer.
	 *
	 * @return int The comparison.
	 */
	private static function compareAnswers(array $a, array $b): int {
		return [(string) $a['huisletter'], (string) $a['toevoeging']] <=> [(string) $b['huisletter'], (string) $b['toevoeging']];
	}//end compareAnswers()

	/**
	 * A stored letter or addition in upper case, or null when empty.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The value.
	 */
	private static function stored(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return strtoupper(trim($value));
	}//end stored()

	/**
	 * A found row as an array.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed> Its data.
	 */
	private static function dataOf(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			return (array) $row->getObject();
		}

		if ($row instanceof \JsonSerializable) {
			return (array) $row->jsonSerialize();
		}

		return [];
	}//end dataOf()
}//end class
