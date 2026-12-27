<?php

/**
 * OpenRegister BAG address record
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
use Symfony\Component\Uid\Uuid;

/**
 * An address as the bag register stores it: where it is stored, the status of
 * a withdrawn one, and its parts (postcode, house number, letter, addition)
 * normalised the stored way.
 *
 * Constants and pure functions, no state and no collaborators: the lookup and
 * the bulk loader must store and normalise alike, so both reach these by name
 * (listed in phpmd.xml StaticAccess). Split out of BagAddressLookup, which
 * keeps its constants as aliases and delegates its normalisers.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bag
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class BagAddressRecord {

	/**
	 * The register of the BAG addresses.
	 */
	public const REGISTER = 'bag';

	/**
	 * The schema of a BAG address.
	 */
	public const SCHEMA = 'nummeraanduiding';

	/**
	 * The status of a withdrawn address.
	 */
	public const WITHDRAWN = 'Naamgeving ingetrokken';

	/**
	 * The status of an address in use.
	 */
	public const ISSUED = 'Naamgeving uitgegeven';

	/**
	 * The namespace the uuid of a new address is derived in, so a repeated load finds the same object.
	 */
	private const UUID_NAMESPACE = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

	/**
	 * A postcode as stored: four digits not starting with 0, then two upper case letters, no space.
	 *
	 * @param string $postcode The postcode.
	 *
	 * @return string The normalised postcode.
	 *
	 * @throws InvalidArgumentException When it is not a Dutch postcode.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public static function normalisePostcode(string $postcode): string {
		$normalised = strtoupper((string) preg_replace('/\s+/', '', $postcode));
		if (preg_match('/^[1-9][0-9]{3}[A-Z]{2}$/', $normalised) !== 1) {
			throw new InvalidArgumentException('postcode must be four digits and two letters, such as 2611AB');
		}

		return $normalised;
	}//end normalisePostcode()

	/**
	 * A house number as stored: an integer from 1 to 99999.
	 *
	 * @param string $number The number.
	 *
	 * @return int The number.
	 *
	 * @throws InvalidArgumentException When it is not a house number.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public static function normaliseNumber(string $number): int {
		$number = trim($number);
		if (preg_match('/^[0-9]{1,5}$/', $number) !== 1 || (int) $number < 1) {
			throw new InvalidArgumentException('huisnummer must be a whole number from 1 to 99999');
		}

		return (int) $number;
	}//end normaliseNumber()

	/**
	 * A house letter as stored: one upper case letter, or null.
	 *
	 * @param string|null $letter The letter.
	 *
	 * @return string|null The letter.
	 *
	 * @throws InvalidArgumentException When it is not one letter.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public static function normaliseLetter(?string $letter): ?string {
		$letter = strtoupper(trim((string) $letter));
		if ($letter === '') {
			return null;
		}

		if (preg_match('/^[A-Z]$/', $letter) !== 1) {
			throw new InvalidArgumentException('huisletter must be one letter');
		}

		return $letter;
	}//end normaliseLetter()

	/**
	 * A house number addition as stored: up to four upper case letters or digits, or null.
	 *
	 * @param string|null $addition The addition.
	 *
	 * @return string|null The addition.
	 *
	 * @throws InvalidArgumentException When it is longer than four characters or not alphanumeric.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-an-address-is-found-by-postcode-and-house-number-req-bag-002
	 */
	public static function normaliseAddition(?string $addition): ?string {
		$addition = strtoupper(trim((string) $addition));
		if ($addition === '') {
			return null;
		}

		if (preg_match('/^[A-Z0-9]{1,4}$/', $addition) !== 1) {
			throw new InvalidArgumentException('toevoeging must be up to four letters or digits');
		}

		return $addition;
	}//end normaliseAddition()

	/**
	 * The uuid a new address gets, the same on every load.
	 *
	 * @param string $identificatie The nummeraanduiding id.
	 *
	 * @return string The uuid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v5/fromString are the standard symfony/uid factories.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public static function uuidFor(string $identificatie): string {
		return Uuid::v5(Uuid::fromString(self::UUID_NAMESPACE), 'openregister:bag:nummeraanduiding:' . $identificatie)->toRfc4122();
	}//end uuidFor()

	/**
	 * A row as the register stores it, or null when it is no address.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed>|null The normalised address.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public static function normalise(array $row): ?array {
		$address = self::numbering(row: $row);
		if ($address === null) {
			return null;
		}

		$address['status'] = (self::text(value: ($row['status'] ?? null)) ?? self::ISSUED);
		foreach (['typeAdresseerbaarObject', 'openbareRuimteNaam', 'woonplaatsNaam', 'adresseerbaarObject'] as $property) {
			$address[$property] = self::text(value: ($row[$property] ?? null));
		}

		return array_filter($address, static fn (mixed $value): bool => $value !== null);
	}//end normalise()

	/**
	 * The identificatie, number, letter, addition and postcode of a row, or null when one is invalid.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, int|string|null>|null The normalised parts, the identificatie first.
	 */
	private static function numbering(array $row): ?array {
		$identificatie = self::identificatie(row: $row);
		if ($identificatie === null) {
			return null;
		}

		$parts = self::numberParts(row: $row);
		if ($parts === null) {
			return null;
		}

		return ['identificatie' => $identificatie] + $parts;
	}//end numbering()

	/**
	 * The nummeraanduiding id of a row, or null when it is not sixteen digits.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The identificatie.
	 */
	private static function identificatie(array $row): ?string {
		$identificatie = trim((string) ($row['identificatie'] ?? ''));
		if (preg_match('/^[0-9]{16}$/', $identificatie) !== 1) {
			return null;
		}

		return $identificatie;
	}//end identificatie()

	/**
	 * The number, letter, addition and postcode of a row, or null when one is invalid.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, int|string|null>|null The normalised parts.
	 */
	private static function numberParts(array $row): ?array {
		try {
			return [
				'huisnummer' => self::normaliseNumber(number: (string) ($row['huisnummer'] ?? '')),
				'huisletter' => self::normaliseLetter(letter: self::text(value: ($row['huisletter'] ?? null))),
				'huisnummertoevoeging' => self::normaliseAddition(addition: self::text(value: ($row['huisnummertoevoeging'] ?? null))),
				'postcode' => self::normalisePostcode(postcode: (string) ($row['postcode'] ?? '')),
			];
		} catch (InvalidArgumentException $e) {
			return null;
		}
	}//end numberParts()

	/**
	 * A scalar as trimmed text, or null when empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public static function text(mixed $value): ?string {
		if (is_scalar($value) === false) {
			return null;
		}

		$value = trim((string) $value);
		if ($value === '') {
			return null;
		}

		return $value;
	}//end text()
}//end class
