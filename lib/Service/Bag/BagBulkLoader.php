<?php

/**
 * OpenRegister BAG bulk loader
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

use Generator;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemAuditLineInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Loads a BAG address extract into the bag register as an upsert keyed on `identificatie`.
 *
 * Rows are normalised the way the lookup reads them, compared with what the
 * register holds, and only new or changed rows are written, in chunks through
 * the bulk save path, without an audit row per object. A withdrawn address
 * keeps its BAG status, which the lookup skips. The load itself writes one
 * audit line with the counts.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Bag
 *
 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
 */
class BagBulkLoader {

	/**
	 * Rows read, compared and saved together.
	 */
	public const CHUNK = 5000;

	/**
	 * The most ids one lookup of stored addresses names: Nextcloud's query
	 * builder refuses an IN() list longer than 1,000.
	 */
	private const LOOKUP_SLICE = 1000;

	/**
	 * The audit action of a load.
	 */
	public const AUDIT_ACTION = 'bag.load';

	/**
	 * The status of an address in use.
	 */
	public const ISSUED = 'Naamgeving uitgegeven';

	/**
	 * The namespace the uuid of a new address is derived in, so a repeated load finds the same object.
	 */
	private const UUID_NAMESPACE = '6ba7b811-9dad-11d1-80b4-00c04fd430c8';

	/**
	 * The properties a load writes and compares.
	 *
	 * @var list<string>
	 */
	private const PROPERTIES = [
		'identificatie',
		'huisnummer',
		'huisletter',
		'huisnummertoevoeging',
		'postcode',
		'status',
		'typeAdresseerbaarObject',
		'openbareRuimteNaam',
		'woonplaatsNaam',
		'adresseerbaarObject',
	];

	/**
	 * Reads and writes the bag register's rows.
	 *
	 * @var BagRegisterStore
	 */
	private readonly BagRegisterStore $store;

	/**
	 * Reads an extract file. It holds no state, so the loader builds it.
	 *
	 * @var BagExtractReader
	 */
	private readonly BagExtractReader $reader;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The bag register.
	 * @param BagExtractSource          $source  Turns a source into a local file.
	 * @param SystemAuditLineInterface  $audit   Records the load.
	 * @param LoggerInterface           $logger  Records rows that could not be saved.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly BagExtractSource $source,
		private readonly SystemAuditLineInterface $audit,
		private readonly LoggerInterface $logger,
	) {
		$this->store  = new BagRegisterStore(objects: $objects);
		$this->reader = new BagExtractReader();
	}//end __construct()

	/**
	 * Load an extract from a local path or an http(s) URL.
	 *
	 * @param string $source The extract: a file path or URL.
	 *
	 * @return array{created: int, updated: int, withdrawn: int, unchanged: int, invalid: int, failed: int} The counts.
	 *
	 * @throws InvalidArgumentException When the source cannot be read.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function loadFrom(string $source): array {
		$path = $this->source->localPath(source: $source);
		try {
			return $this->load(rows: $this->reader->rows(path: $path), label: $source);
		} finally {
			$this->source->release(path: $path, source: $source);
		}
	}//end loadFrom()

	/**
	 * Upsert rows into the bag register and write one audit line with the counts.
	 *
	 * @param iterable<array<string, mixed>> $rows  The rows, keyed by schema property.
	 * @param string                         $label Where they came from, for the audit line.
	 *
	 * @return array{created: int, updated: int, withdrawn: int, unchanged: int, invalid: int, failed: int} The counts.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	public function load(iterable $rows, string $label): array {
		$counts = ['created' => 0, 'updated' => 0, 'withdrawn' => 0, 'unchanged' => 0, 'invalid' => 0, 'failed' => 0];
		foreach (self::chunks(addresses: self::addresses(rows: $rows, counts: $counts)) as $chunk) {
			$this->flush(chunk: $chunk, counts: $counts);
		}

		$this->recordLoad(counts: $counts, label: $label);

		return $counts;
	}//end load()

	/**
	 * The rows that are an address, normalised; the others are counted as invalid.
	 *
	 * @param iterable<array<string, mixed>> $rows   The rows, keyed by schema property.
	 * @param array<string, int>             $counts The counts, updated in place.
	 *
	 * @return Generator<int, array<string, mixed>> The normalised addresses.
	 */
	private static function addresses(iterable $rows, array &$counts): Generator {
		foreach ($rows as $row) {
			$address = self::normalise(row: $row);
			if ($address === null) {
				$counts['invalid']++;
				continue;
			}

			yield $address;
		}
	}//end addresses()

	/**
	 * The addresses in chunks of CHUNK identificaties; a later address replaces an earlier one with the same id.
	 *
	 * @param iterable<array<string, mixed>> $addresses The normalised addresses.
	 *
	 * @return Generator<int, array<string, array<string, mixed>>> The chunks, by identificatie.
	 */
	private static function chunks(iterable $addresses): Generator {
		$chunk = [];
		foreach ($addresses as $address) {
			$chunk[$address['identificatie']] = $address;
			if (count($chunk) >= self::CHUNK) {
				yield $chunk;
				$chunk = [];
			}
		}

		if ($chunk !== []) {
			yield $chunk;
		}
	}//end chunks()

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
				'huisnummer' => BagAddressRecord::normaliseNumber(number: (string) ($row['huisnummer'] ?? '')),
				'huisletter' => BagAddressRecord::normaliseLetter(letter: self::text(value: ($row['huisletter'] ?? null))),
				'huisnummertoevoeging' => BagAddressRecord::normaliseAddition(addition: self::text(value: ($row['huisnummertoevoeging'] ?? null))),
				'postcode' => BagAddressRecord::normalisePostcode(postcode: (string) ($row['postcode'] ?? '')),
			];
		} catch (InvalidArgumentException $e) {
			return null;
		}
	}//end numberParts()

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
	 * Compare one chunk with the register and save what is new or changed.
	 *
	 * @param array<string, array<string, mixed>> $chunk  The addresses, by identificatie.
	 * @param array<string, int>                  $counts The counts, updated in place.
	 *
	 * @return void
	 */
	private function flush(array $chunk, array &$counts): void {
		$save = $this->changed(chunk: $chunk, counts: $counts);
		if ($save === []) {
			return;
		}

		$failed = $this->store->save(objects: $save);
		if ($failed > 0) {
			$counts['failed'] += $failed;
			$this->logger->warning(
				message: '[BagBulkLoader] Some addresses of a chunk could not be saved',
				context: ['failed' => $failed, 'chunk' => count($save)]
			);
		}
	}//end flush()

	/**
	 * The new and changed addresses of a chunk, ready to save; every address is counted in its bucket.
	 *
	 * @param array<string, array<string, mixed>> $chunk  The addresses, by identificatie.
	 * @param array<string, int>                  $counts The counts, updated in place.
	 *
	 * @return list<array<string, mixed>> The objects to save.
	 */
	private function changed(array $chunk, array &$counts): array {
		$existing = $this->existing(identificaties: array_map('strval', array_keys($chunk)));
		$save     = [];
		foreach ($chunk as $identificatie => $address) {
			$identificatie = (string) $identificatie;
			$stored        = ($existing[$identificatie] ?? null);
			$bucket        = self::bucketFor(stored: $stored, address: $address);
			$counts[$bucket]++;
			if ($bucket !== 'unchanged') {
				$uuid   = ($stored['uuid'] ?? self::uuidFor(identificatie: $identificatie));
				$save[] = $address + ['@self' => ['id' => $uuid, 'slug' => $identificatie]];
			}
		}

		return $save;
	}//end changed()

	/**
	 * Which count an address falls in against its stored copy: unchanged, withdrawn (newly), created or updated.
	 *
	 * @param array<string, mixed>|null $stored  The stored object (uuid and data), or null when there is none.
	 * @param array<string, mixed>      $address The address from the extract.
	 *
	 * @return string
	 */
	private static function bucketFor(array|null $stored, array $address): string {
		if ($stored !== null) {
			return self::storedBucket(stored: $stored, address: $address);
		}

		if (self::isWithdrawn(record: $address) === true) {
			return 'withdrawn';
		}

		return 'created';
	}//end bucketFor()

	/**
	 * Which count an address with a stored copy falls in: unchanged, withdrawn (newly) or updated.
	 *
	 * @param array<string, mixed> $stored  The stored object (uuid and data).
	 * @param array<string, mixed> $address The address from the extract.
	 *
	 * @return string
	 */
	private static function storedBucket(array $stored, array $address): string {
		if (self::sameAddress(stored: $stored['data'], address: $address) === true) {
			return 'unchanged';
		}

		if (self::isWithdrawn(record: $address) === true && self::isWithdrawn(record: $stored['data']) === false) {
			return 'withdrawn';
		}

		return 'updated';
	}//end storedBucket()

	/**
	 * Whether an address record carries the withdrawn status.
	 *
	 * @param array<string, mixed> $record The address data.
	 *
	 * @return bool
	 */
	private static function isWithdrawn(array $record): bool {
		return ($record['status'] ?? null) === BagAddressRecord::WITHDRAWN;
	}//end isWithdrawn()

	/**
	 * The stored addresses among the given ids, with their uuid.
	 *
	 * @param list<string> $identificaties The nummeraanduiding ids.
	 *
	 * @return array<string, array{uuid: string, data: array<string, mixed>}> By identificatie.
	 */
	private function existing(array $identificaties): array {
		$found = [];
		// One lookup per slice: Nextcloud's query builder refuses an IN() of
		// more than 1,000 values, so a chunk of 5,000 ids looked up at once
		// failed and nothing of the chunk was saved.
		foreach (array_chunk($identificaties, self::LOOKUP_SLICE) as $slice) {
			$found += $this->existingAmong(identificaties: $slice);
		}

		return $found;
	}//end existing()

	/**
	 * The stored addresses among at most LOOKUP_SLICE ids, with their uuid.
	 *
	 * @param list<string> $identificaties The nummeraanduiding ids.
	 *
	 * @return array<string, array{uuid: string, data: array<string, mixed>}> By identificatie.
	 *
	 * @spec openspec/specs/bag-address-lookup/spec.md#requirement-the-bag-register-holds-the-national-address-set-req-bag-001
	 */
	private function existingAmong(array $identificaties): array {
		return self::wantedAmong(rows: $this->store->rowsAmong(identificaties: $identificaties), wanted: array_flip($identificaties));
	}//end existingAmong()

	/**
	 * The found rows whose identificatie was asked for and that have a uuid.
	 *
	 * @param array<mixed>       $rows   The found entities or rendered objects.
	 * @param array<string, int> $wanted The asked identificaties, as keys.
	 *
	 * @return array<string, array{uuid: string, data: array<string, mixed>}> By identificatie.
	 */
	private static function wantedAmong(array $rows, array $wanted): array {
		$found = [];
		foreach ($rows as $row) {
			[$uuid, $data] = self::uuidAndData(row: $row);
			$identificatie = (string) ($data['identificatie'] ?? '');
			if ($uuid !== null && isset($wanted[$identificatie]) === true) {
				$found[$identificatie] = ['uuid' => $uuid, 'data' => $data];
			}
		}

		return $found;
	}//end wantedAmong()

	/**
	 * The uuid and data of a found row.
	 *
	 * @param mixed $row An entity or a rendered object.
	 *
	 * @return array{0: string|null, 1: array<string, mixed>} The uuid (null when it has none) and the data.
	 */
	private static function uuidAndData(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true && method_exists($row, 'getUuid') === true) {
			return [self::text(value: $row->getUuid()), (array) $row->getObject()];
		}

		if (is_array($row) === false) {
			return [null, []];
		}

		return [self::rowUuid(row: $row), $row];
	}//end uuidAndData()

	/**
	 * The uuid of a rendered object: its `@self` id or uuid, else its own id.
	 *
	 * @param array<string, mixed> $row The rendered object.
	 *
	 * @return string|null The uuid, or null when it has none.
	 */
	private static function rowUuid(array $row): string|null {
		$self = ($row['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		return self::text(value: ($self['id'] ?? ($self['uuid'] ?? ($row['id'] ?? null))));
	}//end rowUuid()

	/**
	 * Whether a stored address already holds what the extract says.
	 *
	 * @param array<string, mixed> $stored  The stored data.
	 * @param array<string, mixed> $address The normalised address.
	 *
	 * @return bool True when no property differs.
	 */
	private static function sameAddress(array $stored, array $address): bool {
		foreach (self::PROPERTIES as $property) {
			if ((string) self::text(value: ($stored[$property] ?? null)) !== (string) self::text(value: ($address[$property] ?? null))) {
				return false;
			}
		}

		return true;
	}//end sameAddress()

	/**
	 * Write the one audit line of a load.
	 *
	 * @param array<string, int> $counts The counts.
	 * @param string             $label  Where the rows came from.
	 *
	 * @return void
	 *
	 */
	private function recordLoad(array $counts, string $label): void {
		$this->audit->recordSystemLine(
			action: self::AUDIT_ACTION,
			userName: 'BAG load',
			changed: $counts + ['source' => self::sourceLabel(source: $label)]
		);
	}//end recordLoad()

	/**
	 * A source as the audit line names it: a URL without its query or credentials, a file by its name.
	 *
	 * @param string $source The source.
	 *
	 * @return string The label.
	 */
	private static function sourceLabel(string $source): string {
		$parts = parse_url($source);
		if (is_array($parts) === true && isset($parts['scheme'], $parts['host']) === true) {
			return $parts['scheme'] . '://' . $parts['host'] . ($parts['path'] ?? '');
		}

		return basename($source);
	}//end sourceLabel()

	/**
	 * A scalar as trimmed text, or null when empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The text.
	 */
	private static function text(mixed $value): ?string {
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
