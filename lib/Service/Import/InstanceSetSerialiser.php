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
	 * Leaves secret values out of the exports. It holds no state, so the serialiser builds it itself.
	 *
	 * @var InstanceSecretFilter
	 */
	private readonly InstanceSecretFilter $filter;

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Lists the registers to serialise.
	 * @param ExportHandler           $exportHandler  Exports one register with its schemas and objects.
	 * @param InstanceAppConfigReader $configReader   Reads the app configuration without secrets.
	 * @param InstanceFileCollector|null $files       Reads the objects' files into the set.
	 * @param FieldEnvelopeOpenerInterface|null $fields     Opens field-encrypted values for an encrypted set.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly ExportHandler $exportHandler,
		private readonly InstanceAppConfigReader $configReader,
		private readonly ?InstanceFileCollector $files=null,
		private readonly ?FieldEnvelopeOpenerInterface $fields=null,
	) {
		$this->filter = new InstanceSecretFilter();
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
		$parts = $this->exportRegisters(fieldValues: $fieldValues);
		[$configuration, $configExcluded] = $this->configReader->read(app: self::APP);

		return [
			'format'        => self::FORMAT,
			'version'       => self::VERSION,
			'registers'     => $parts['registers'],
			'outcome'       => $parts['outcome'],
			'files'         => $parts['files'],
			'fileOutcome'   => $parts['fileOutcome'],
			'configuration' => $configuration,
			'secrets'       => self::secrets(paths: array_merge($parts['excluded'], $configExcluded)),
			'omittedFields' => self::distinct(rows: $parts['omitted']),
		];
	}//end build()

	/**
	 * The secrets section of a set: the excluded paths and a note to supply them again.
	 *
	 * @param list<string> $paths The paths whose values were left out.
	 *
	 * @return array{excluded: true, paths: list<string>, note: string}
	 */
	private static function secrets(array $paths): array {
		return [
			'excluded' => true,
			'paths'    => $paths,
			'note'     => 'Secret values were left out of this set; supply them again after loading it.',
		];
	}//end secrets()

	/**
	 * Export every register, collecting the set's register sections.
	 *
	 * @param string $fieldValues FIELDS_OPENED or FIELDS_OMITTED.
	 *
	 * @return array{registers: array<string, mixed>, outcome: list<array<string, mixed>>, excluded: list<string>,
	 *     omitted: list<array<string, string>>, files: array<string, mixed>, fileOutcome: list<mixed>} The sections.
	 */
	private function exportRegisters(string $fieldValues): array {
		$parts = [
			'registers'   => [],
			'outcome'     => [],
			'excluded'    => [],
			'omitted'     => [],
			'files'       => [],
			'fileOutcome' => [],
		];
		foreach ($this->registerMapper->findAll() as $register) {
			$parts = self::withPiece(parts: $parts, piece: $this->exportRegister(register: $register, fieldValues: $fieldValues));
		}

		return $parts;
	}//end exportRegisters()

	/**
	 * The set's register sections with one register's piece added.
	 *
	 * @param array<string, mixed> $parts The sections so far.
	 * @param array<string, mixed> $piece One register's outcome and, when it exported, its export, paths and files.
	 *
	 * @return array<string, mixed> The sections.
	 */
	private static function withPiece(array $parts, array $piece): array {
		$parts['outcome'][] = $piece['outcome'];
		if (array_key_exists('export', $piece) === false) {
			return $parts;
		}

		$parts['registers'][$piece['name']] = $piece['export'];
		$parts['excluded'] = array_merge($parts['excluded'], $piece['excluded']);
		$parts['omitted']  = array_merge($parts['omitted'], $piece['omitted']);
		if ($piece['files'] !== null) {
			$parts['files'][$piece['name']] = $piece['files'];
		}

		$parts['fileOutcome'] = array_merge($parts['fileOutcome'], $piece['fileOutcome']);
		return $parts;
	}//end withPiece()

	/**
	 * One register's piece of the set: only a failed outcome when it cannot be exported.
	 *
	 * @param Register $register    The register.
	 * @param string   $fieldValues FIELDS_OPENED or FIELDS_OMITTED.
	 *
	 * @return array<string, mixed> The piece.
	 */
	private function exportRegister(Register $register, string $fieldValues): array {
		$name = $this->nameOf(register: $register);
		try {
			$export = $this->exportHandler->exportConfig(input: $register, includeObjects: true);
		} catch (Throwable $error) {
			return ['name' => $name, 'outcome' => ['register' => $name, 'status' => 'failed', 'error' => $error->getMessage()]];
		}

		[$export, $omitted] = $this->withFieldValues(export: $export, fieldValues: $fieldValues);

		return ['omitted' => self::inRegister(register: $name, rows: $omitted)] + $this->exportedPiece(name: $name, export: $export);
	}//end exportRegister()

	/**
	 * The left-out field rows of one register, each named by that register.
	 *
	 * @param string                                          $register The register's name in the set.
	 * @param list<array{schema: string, property: string}> $rows     The left-out fields.
	 *
	 * @return list<array{register: string, schema: string, property: string}> The rows with their register.
	 */
	private static function inRegister(string $register, array $rows): array {
		return array_map(static fn (array $row): array => ['register' => $register] + $row, $rows);
	}//end inRegister()

	/**
	 * The piece of an exported register: its export without secrets, the excluded paths, its outcome and its files.
	 *
	 * @param string               $name   The register's name in the set.
	 * @param array<string, mixed> $export The register's export, field values already handled.
	 *
	 * @return array<string, mixed> The piece.
	 */
	private function exportedPiece(string $name, array $export): array {
		[$clean, $excluded] = $this->withoutSecrets(export: $export, path: 'registers.'.$name);
		[$files, $fileRows] = $this->filesOf(export: $export, name: $name);

		return [
			'name'        => $name,
			'export'      => $clean,
			'excluded'    => $excluded,
			'outcome'     => ['register' => $name, 'status' => 'exported', 'objects' => $this->objectCount(export: $export)],
			'files'       => $files,
			'fileOutcome' => $fileRows,
		];
	}//end exportedPiece()

	/**
	 * The files of a register's objects and their outcome rows; none without a file collector.
	 *
	 * @param array<string, mixed> $export The register's export.
	 * @param string               $name   The register's name in the set.
	 *
	 * @return array{0: mixed, 1: list<mixed>} The files (null without a collector) and the rows.
	 */
	private function filesOf(array $export, string $name): array {
		if ($this->files === null) {
			return [null, []];
		}

		return $this->files->collect(objects: $this->objectsOf(export: $export), register: $name);
	}//end filesOf()

	/**
	 * Open or leave out the field-encrypted values of one register's objects.
	 *
	 * @param array<string, mixed> $export      The register's export.
	 * @param string               $fieldValues FIELDS_OPENED (an encrypted set) or FIELDS_OMITTED.
	 *
	 * @return array{0: array<string, mixed>, 1: list<array{schema: string, property: string}>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/design.md
	 */
	private function withFieldValues(array $export, string $fieldValues): array {
		$objects = ($export['components']['objects'] ?? null);
		if ($this->fields === null || is_array($objects) === false) {
			return [$export, []];
		}

		$omitted = [];
		foreach ($objects as $index => $object) {
			[$objects[$index], $rows] = $this->objectFieldValues(object: $object, fieldValues: $fieldValues);
			$omitted = array_merge($omitted, $rows);
		}

		$export['components']['objects'] = $objects;

		return [$export, $omitted];
	}//end withFieldValues()

	/**
	 * One object with its field-encrypted values opened or left out, and the schema and property of each left out.
	 *
	 * @param mixed  $object      The exported object; anything but an array is kept as it is.
	 * @param string $fieldValues FIELDS_OPENED or FIELDS_OMITTED.
	 *
	 * @return array{0: mixed, 1: list<array{schema: string, property: string}>}
	 */
	private function objectFieldValues(mixed $object, string $fieldValues): array {
		if (is_array($object) === false) {
			return [$object, []];
		}

		$envelopes = $this->envelopeProperties(object: $object);
		if ($fieldValues === self::FIELDS_OPENED) {
			return [$this->openedFields(object: $object, properties: $envelopes), []];
		}

		$omitted = [];
		foreach ($envelopes as $property) {
			unset($object[$property]);
			$omitted[] = ['schema' => (string)($object['@self']['schema'] ?? ''), 'property' => (string)$property];
		}

		return [$object, $omitted];
	}//end objectFieldValues()

	/**
	 * The properties of an object, its `@self` aside, whose value is a field-encryption envelope.
	 *
	 * @param array<int|string, mixed> $object The exported object.
	 *
	 * @return list<int|string> The property names.
	 */
	private function envelopeProperties(array $object): array {
		$properties = [];
		foreach ($object as $property => $value) {
			if ($property !== '@self' && $this->fields?->isEnvelope(value: $value) === true) {
				$properties[] = $property;
			}
		}

		return $properties;
	}//end envelopeProperties()

	/**
	 * An object with the given properties' envelopes opened.
	 *
	 * @param array<int|string, mixed> $object     The exported object.
	 * @param list<int|string>         $properties The properties holding an envelope.
	 *
	 * @return array<int|string, mixed> The object.
	 */
	private function openedFields(array $object, array $properties): array {
		foreach ($properties as $property) {
			$object[$property] = $this->fields?->decryptValue(envelope: $object[$property]);
		}

		return $object;
	}//end openedFields()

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

		[$clean['components'], $inner] = $this->strippedComponents(components: $components, path: $path);

		return [$clean, array_merge($excluded, $inner)];
	}//end withoutSecrets()

	/**
	 * An export's components without secrets; schema definitions and anything but a list are kept whole.
	 *
	 * @param array<string, mixed> $components The export's components by section.
	 * @param string               $path       The export's path in the set.
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The cleaned components and the excluded paths.
	 */
	private function strippedComponents(array $components, string $path): array {
		$clean    = [];
		$excluded = [];
		foreach ($components as $section => $entries) {
			if (in_array($section, self::DEFINITION_SECTIONS, true) === true || is_array($entries) === false) {
				$clean[$section] = $entries;
				continue;
			}

			[$clean[$section], $inner] = $this->filter->strip(node: $entries, path: $path.'.components.'.$section);
			$excluded = array_merge($excluded, $inner);
		}

		return [$clean, $excluded];
	}//end strippedComponents()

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
