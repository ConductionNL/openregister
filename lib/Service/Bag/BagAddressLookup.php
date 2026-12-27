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
		$postcode = self::normalisePostcode(postcode: $postcode);
		$number   = self::normaliseNumber(number: $number);
		$letter   = self::normaliseLetter(letter: $letter);
		$addition = self::normaliseAddition(addition: $addition);

		$rows = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA),
			filters: ['postcode' => $postcode, 'huisnummer' => $number, '_limit' => self::LIMIT],
			_rbac: false,
			_multitenancy: false
		);

		$asked   = ['postcode' => $postcode, 'number' => $number, 'letter' => $letter, 'addition' => $addition];
		$results = [];
		foreach ((array) $rows as $row) {
			$address = self::dataOf(row: $row);
			if (self::matches(address: $address, asked: $asked) === false) {
				continue;
			}

			$results[] = self::answer(address: $address);
		}

		usort($results, static fn (array $a, array $b): int => self::compareAnswers(a: $a, b: $b));

		return ['results' => $results, 'total' => count($results)];
	}//end find()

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

		if (self::sameNumber(address: $address, asked: $asked) === false) {
			return false;
		}

		return self::sameLetterAndAddition(address: $address, asked: $asked);
	}//end matches()

	/**
	 * Whether a stored address has the letter and addition asked for; a null in what was asked matches any.
	 *
	 * @param array<string, mixed>                                                     $address The stored address.
	 * @param array{postcode: string, number: int, letter: ?string, addition: ?string} $asked   What was asked, normalised.
	 *
	 * @return bool
	 */
	private static function sameLetterAndAddition(array $address, array $asked): bool {
		if ($asked['letter'] !== null && self::stored(value: ($address['huisletter'] ?? null)) !== $asked['letter']) {
			return false;
		}

		return $asked['addition'] === null || self::stored(value: ($address['huisnummertoevoeging'] ?? null)) === $asked['addition'];
	}//end sameLetterAndAddition()

	/**
	 * Whether a stored address has the postcode and house number asked for.
	 *
	 * @param array<string, mixed>                                                     $address The stored address.
	 * @param array{postcode: string, number: int, letter: ?string, addition: ?string} $asked   What was asked, normalised.
	 *
	 * @return bool
	 */
	private static function sameNumber(array $address, array $asked): bool {
		return strtoupper(str_replace(' ', '', (string) ($address['postcode'] ?? ''))) === $asked['postcode']
			&& (int) ($address['huisnummer'] ?? 0) === $asked['number'];
	}//end sameNumber()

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
			$object = ($object['identificatie'] ?? ($object['id'] ?? null));
		}

		if ($object === null || $object === '') {
			return null;
		}

		return (string) $object;
	}//end verblijfsobject()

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
