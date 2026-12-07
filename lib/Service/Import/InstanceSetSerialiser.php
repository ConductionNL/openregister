<?php

/**
 * InstanceSetSerialiser: an instance's registers, schemas, objects, files and configuration as one portable set.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Configuration\ExportHandler;
use OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface;
use Throwable;

/**
 * Serialises the registers the caller can read, each through the existing
 * configuration export with its schemas and objects, plus the app's own
 * configuration, into one portable set (D-5).
 *
 * Secrets are left out and the set says so: `secrets.excluded` is always
 * true and `secrets.paths` lists every entry that was left out, so a set
 * without a credential is never read as an instance that had none. Schema
 * definitions are kept whole (a property named `password` is a field, not a
 * secret); the filter runs over the configuration, the register itself and
 * every other export section, objects included.
 *
 * Each register carries its own outcome: one that fails to export is
 * reported with its error and the others are still serialised. The files
 * attached to the exported objects travel under `files`, by register and
 * object uuid, each with its own outcome in `fileOutcome`.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class InstanceSetSerialiser {

	/**
	 * The set's format name, so a loader can refuse what is not one.
	 */
	public const FORMAT = 'openregister-instance-set';

	/**
	 * The set's format version.
	 */
	public const VERSION = 1;

	/**
	 * The app whose configuration the set carries.
	 */
	private const APP = 'openregister';

	/**
	 * Export sections kept whole: definitions, not values.
	 *
	 * @var list<string>
	 */
	private const DEFINITION_SECTIONS = ['schemas'];

	/**
	 * Field-encrypted values opened, for a set written encrypted.
	 *
	 * @var string
	 */
	private const FIELDS_OPENED = 'opened';

	/**
	 * Field-encrypted values left out and listed, for a plain set.
	 *
	 * @var string
	 */
	private const FIELDS_OMITTED = 'omitted';

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Lists the registers to serialise.
	 * @param ExportHandler           $exportHandler  Exports one register with its schemas and objects.
	 * @param InstanceAppConfigReader $configReader   Reads the app configuration without secrets.
	 * @param InstanceSecretFilter    $filter         Leaves secret values out of the exports.
	 * @param InstanceFileCollector|null $files       Reads the objects' files into the set.
	 * @param FieldEnvelopeOpenerInterface|null $fields     Opens field-encrypted values for an encrypted set.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly ExportHandler $exportHandler,
		private readonly InstanceAppConfigReader $configReader,
		private readonly InstanceSecretFilter $filter,
		private readonly ?InstanceFileCollector $files=null,
		private readonly ?FieldEnvelopeOpenerInterface $fields=null,
	) {
	}//end __construct()

	/**
	 * The portable set.
	 *
	 * Field-encrypted values travel only inside encryption (design D-5 of
	 * exchange-encrypted-instance-export): for a set that will be encrypted
	 * they are opened and written as plaintext, which the receiving instance's
	 * save re-encrypts; for a plain set they are left out and listed under
	 * `omittedFields` by register, schema and property.
	 *
	 * @return array{
	 *     format: string,
	 *     version: int,
	 *     registers: array<string, array<string, mixed>>,
	 *     outcome: list<array{register: string, status: string, objects?: int, error?: string}>,
	 *     files: array<string, array<string, list<array<string, mixed>>>>,
	 *     fileOutcome: list<array<string, mixed>>,
	 *     configuration: array<string, mixed>,
	 *     secrets: array{excluded: true, paths: list<string>, note: string},
	 *     omittedFields: list<array{register: string, schema: string, property: string}>
	 * }
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function serialise(): array {
		return $this->build(fieldValues: self::FIELDS_OMITTED);
	}//end serialise()

	/**
	 * The portable set for an encrypted stream: field-encrypted values opened (design D-5).
	 *
	 * @return array<string, mixed> The set, shaped as serialise() answers it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	public function serialiseEncrypted(): array {
		return $this->build(fieldValues: self::FIELDS_OPENED);
	}//end serialiseEncrypted()

	/**
	 * Build the set, with field-encrypted values opened or left out.
	 *
	 * @param string $fieldValues FIELDS_OPENED or FIELDS_OMITTED.
	 *
	 * @return array<string, mixed> The set.
	 */
	private function build(string $fieldValues): array {
		$registers   = [];
		$omitted     = [];
		$outcome     = [];
		$excluded    = [];
		$files       = [];
		$fileOutcome = [];
		foreach ($this->registerMapper->findAll() as $register) {
			$name = $this->nameOf(register: $register);
			try {
				$export = $this->exportHandler->exportConfig(input: $register, includeObjects: true);
			} catch (Throwable $error) {
				$outcome[] = ['register' => $name, 'status' => 'failed', 'error' => $error->getMessage()];
				continue;
			}

			[$export, $fieldRows] = $this->withFieldValues(export: $export, register: $name, fieldValues: $fieldValues);
			$omitted = array_merge($omitted, $fieldRows);
			[$registers[$name], $inner] = $this->withoutSecrets(export: $export, path: 'registers.'.$name);
			$excluded  = array_merge($excluded, $inner);
			$outcome[] = [
				'register' => $name,
				'status'   => 'exported',
				'objects'  => $this->objectCount(export: $export),
			];

			if ($this->files !== null) {
				[$files[$name], $rows] = $this->files->collect(objects: $this->objectsOf(export: $export), register: $name);
				$fileOutcome = array_merge($fileOutcome, $rows);
			}
		}//end foreach

		[$configuration, $configExcluded] = $this->configReader->read(app: self::APP);

		return [
			'format'        => self::FORMAT,
			'version'       => self::VERSION,
			'registers'     => $registers,
			'outcome'       => $outcome,
			'files'         => $files,
			'fileOutcome'   => $fileOutcome,
			'configuration' => $configuration,
			'secrets'       => [
				'excluded' => true,
				'paths'    => array_merge($excluded, $configExcluded),
				'note'     => 'Secret values were left out of this set; supply them again after loading it.',
			],
			'omittedFields' => self::distinct(rows: $omitted),
		];
	}//end build()

	/**
	 * Open or leave out the field-encrypted values of one register's objects.
	 *
	 * @param array<string, mixed> $export      The register's export.
	 * @param string               $register    The register's name in the set.
	 * @param string               $fieldValues FIELDS_OPENED (an encrypted set) or FIELDS_OMITTED.
	 *
	 * @return array{0: array<string, mixed>, 1: list<array{register: string, schema: string, property: string}>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	private function withFieldValues(array $export, string $register, string $fieldValues): array {
		$objects = ($export['components']['objects'] ?? null);
		if ($this->fields === null || is_array($objects) === false) {
			return [$export, []];
		}

		$omitted = [];
		foreach ($objects as $index => $object) {
			if (is_array($object) === false) {
				continue;
			}

			foreach ($object as $property => $value) {
				if ($property === '@self' || $this->fields->isEnvelope(value: $value) === false) {
					continue;
				}

				if ($fieldValues === self::FIELDS_OPENED) {
					$object[$property] = $this->fields->decryptValue(envelope: $value);
					continue;
				}

				unset($object[$property]);
				$omitted[] = ['register' => $register, 'schema' => (string)($object['@self']['schema'] ?? ''), 'property' => (string)$property];
			}

			$objects[$index] = $object;
		}

		$export['components']['objects'] = $objects;

		return [$export, $omitted];
	}//end withFieldValues()

	/**
	 * Rows without repeats, in first-seen order.
	 *
	 * @param list<array<string, string>> $rows The rows.
	 *
	 * @return list<array<string, string>> The distinct rows.
	 */
	private static function distinct(array $rows): array {
		$seen = [];
		foreach ($rows as $row) {
			$seen[json_encode($row)] = $row;
		}

		return array_values($seen);
	}//end distinct()

	/**
	 * One register export without secrets, its schema definitions kept whole.
	 *
	 * @param array<string, mixed> $export The register's configuration export.
	 * @param string               $path   The export's path in the set.
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The cleaned export and the excluded paths.
	 */
	private function withoutSecrets(array $export, string $path): array {
		$components = $export['components'] ?? null;
		unset($export['components']);
		[$clean, $excluded] = $this->filter->strip(node: $export, path: $path);
		if (is_array($components) === false) {
			return [$clean, $excluded];
		}

		$clean['components'] = [];
		foreach ($components as $section => $entries) {
			if (in_array($section, self::DEFINITION_SECTIONS, true) === true || is_array($entries) === false) {
				$clean['components'][$section] = $entries;
				continue;
			}

			[$clean['components'][$section], $inner] = $this->filter->strip(node: $entries, path: $path.'.components.'.$section);
			$excluded = array_merge($excluded, $inner);
		}

		return [$clean, $excluded];
	}//end withoutSecrets()

	/**
	 * How many objects an export carries, across its schemas.
	 *
	 * @param array<string, mixed> $export The register's configuration export.
	 *
	 * @return int
	 */
	private function objectCount(array $export): int {
		return count($this->objectsOf(export: $export));
	}//end objectCount()

	/**
	 * The objects an export carries.
	 *
	 * @param array<string, mixed> $export The register's configuration export.
	 *
	 * @return list<mixed>
	 */
	private function objectsOf(array $export): array {
		$objects = $export['components']['objects'] ?? [];
		if (is_array($objects) === false) {
			return [];
		}

		return array_values($objects);
	}//end objectsOf()

	/**
	 * The name a register is filed under in the set: its slug, else its id.
	 *
	 * @param Register $register The register.
	 *
	 * @return string
	 */
	private function nameOf(Register $register): string {
		$slug = $register->getSlug();
		if ($slug !== null && $slug !== '') {
			return $slug;
		}

		return (string) $register->getId();
	}//end nameOf()
}//end class
