<?php

/**
 * Seeds the processing activities an app declares with its register import
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr;

use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ProcessingCatalogueSeederInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The processing activities a configuration declares, written to the record of processing as drafts.
 *
 * A configuration declares them in `x-openregister-processing` on a register
 * or a schema (at the top level or under `configuration`): either a list under
 * `activities` (OR-PA-2), or a block that is itself one entry because it
 * carries a `code`. Each code is written once, in status `concept` (draft); an
 * activity that already has the code is never changed, so a privacy officer's
 * edits and activation survive every re-import.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
 */
class ProcessingCatalogueSeeder implements ProcessingCatalogueSeederInterface {

	/**
	 * The annotation that carries an app's processing contribution.
	 */
	public const ANNOTATION = 'x-openregister-processing';

	/**
	 * The status a seeded activity starts in: a draft the privacy officer activates.
	 */
	public const DRAFT = 'concept';

	/**
	 * The longest retention the record's retention column holds.
	 */
	private const RETENTION_LENGTH = 64;

	/**
	 * Constructor.
	 *
	 * @param VerwerkingsactiviteitMapperInterface $mapper The record of processing.
	 * @param LoggerInterface                      $logger The logger.
	 */
	public function __construct(
		private readonly VerwerkingsactiviteitMapperInterface $mapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write every activity the configuration declares that the record does not hold yet.
	 *
	 * @param array<string, mixed> $data The configuration being imported.
	 *
	 * @return array{created: list<string>, kept: list<string>, failed: array<string, string>}
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
	 */
	#[\Override]
	public function seed(array $data): array {
		$counts = ['created' => [], 'kept' => [], 'failed' => []];
		foreach ($this->entries(data: $data) as $code => $entry) {
			try {
				$counts[$this->seedOne(code: $code, entry: $entry)][] = $code;
			} catch (Throwable $e) {
				$counts['failed'][$code] = $e->getMessage();
				$this->logger->warning(
					'[ProcessingCatalogueSeeder] a declared processing activity could not be seeded',
					['code' => $code, 'error' => $e->getMessage()]
				);
			}
		}

		return $counts;
	}//end seed()

	/**
	 * Keep the activity the record already holds under this code, or write a draft for the entry.
	 *
	 * @param string               $code  The activity's code.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return string `kept` or `created`.
	 *
	 * @throws Throwable When the record cannot be read or written.
	 */
	private function seedOne(string $code, array $entry): string {
		if ($this->mapper->findByCode(code: $code) !== null) {
			return 'kept';
		}

		$this->mapper->insert(entity: $this->activityFor(code: $code, entry: $entry));

		return 'created';
	}//end seedOne()

	/**
	 * The declared catalogue entries by code; the first entry of a code wins.
	 *
	 * @param array<string, mixed> $data The configuration.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-register-import-seeds-every-processing-activity-its-schemas-declare-req-pcs-001
	 */
	public function entries(array $data): array {
		$entries = [];
		foreach (self::components(data: $data) as $component) {
			foreach ($this->declaredBy(component: $component) as $entry) {
				$code = trim((string)$entry['code']);
				if (isset($entries[$code]) === false) {
					$entries[$code] = $entry;
				}
			}
		}

		return $entries;
	}//end entries()

	/**
	 * The configuration's registers, then its schemas.
	 *
	 * @param array<string, mixed> $data The configuration.
	 *
	 * @return list<mixed> The components, unchecked.
	 */
	private static function components(array $data): array {
		$components = [];
		foreach (['registers', 'schemas'] as $kind) {
			$ofKind = ($data['components'][$kind] ?? []);
			if (is_array($ofKind) === true) {
				array_push($components, ...array_values($ofKind));
			}
		}

		return $components;
	}//end components()

	/**
	 * The entries one register or schema declares, at its top level or under `configuration`.
	 *
	 * @param mixed $component The register or schema.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function declaredBy(mixed $component): array {
		if (is_array($component) === false) {
			return [];
		}

		$entries = [];
		foreach ([($component[self::ANNOTATION] ?? null), ($component['configuration'][self::ANNOTATION] ?? null)] as $block) {
			foreach ($this->entriesOf(block: $block) as $entry) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}//end declaredBy()

	/**
	 * The entries of one annotation: its `activities` list, and the block itself when it carries a code.
	 *
	 * @param mixed $block The annotation.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function entriesOf(mixed $block): array {
		if (is_array($block) === false) {
			return [];
		}

		$candidates = [];
		if (is_array($block['activities'] ?? null) === true) {
			$candidates = array_values($block['activities']);
		}

		$candidates[] = $block;

		return array_values(array_filter($candidates, self::isCoded(...)));
	}//end entriesOf()

	/**
	 * Whether a candidate is an entry: an array with a non-blank string code.
	 *
	 * @param mixed $entry The candidate.
	 *
	 * @return bool
	 */
	private static function isCoded(mixed $entry): bool {
		return is_array($entry) === true && is_string($entry['code'] ?? null) === true && trim($entry['code']) !== '';
	}//end isCoded()

	/**
	 * A draft activity for one declared entry; the Dutch and the English field names are both read.
	 *
	 * @param string               $code  The activity's code.
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return Verwerkingsactiviteit
	 */
	private function activityFor(string $code, array $entry): Verwerkingsactiviteit {
		$activity = new Verwerkingsactiviteit();
		$activity->setCode($code);
		$activity->setName(($this->text(entry: $entry, keys: ['naam', 'name']) ?? $code));
		[$description, $retention] = $this->descriptionAndRetention(entry: $entry);
		$activity->setDescription($description);
		$activity->setPurpose($this->text(entry: $entry, keys: ['doelbinding', 'purpose']));
		$activity->setLegalBasis($this->legalBasis(value: $this->text(entry: $entry, keys: ['rechtsgrond', 'legalBasis'])));
		$activity->setPersonalDataCategories($this->list(entry: $entry, keys: ['dataCategories', 'personalDataCategories']));
		$activity->setDataSubjectCategories($this->list(entry: $entry, keys: ['betrokkenen', 'dataSubjectCategories']));
		$activity->setRecipients($this->list(entry: $entry, keys: ['ontvangers', 'recipients']));
		$activity->setRetentionPeriod($retention);
		$activity->setStatus(self::DRAFT);

		return $activity;
	}//end activityFor()

	/**
	 * The entry's description and retention period; a retention too long for its column is
	 * moved into the description.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 *
	 * @return array{0: string|null, 1: string|null} The description, then the retention.
	 */
	private function descriptionAndRetention(array $entry): array {
		$description = $this->text(entry: $entry, keys: ['beschrijving', 'description']);
		$retention   = $this->text(entry: $entry, keys: ['bewaartermijn', 'retentionPeriod', 'retentionReference']);
		if ($retention !== null && mb_strlen($retention) > self::RETENTION_LENGTH) {
			// A retention that is a sentence, not a period, does not fit the
			// column: it is kept in the description instead of being cut off.
			return [trim(($description ?? '')."\n\nRetention: ".$retention), null];
		}

		return [$description, $retention];
	}//end descriptionAndRetention()

	/**
	 * The first non-empty string among the keys, or null.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param list<string>         $keys  The keys, in order.
	 *
	 * @return string|null
	 */
	private function text(array $entry, array $keys): ?string {
		foreach ($keys as $key) {
			if (is_string($entry[$key] ?? null) === true && trim($entry[$key]) !== '') {
				return trim($entry[$key]);
			}
		}

		return null;
	}//end text()

	/**
	 * The first list of strings among the keys, or null.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param list<string>         $keys  The keys, in order.
	 *
	 * @return list<string>|null
	 */
	private function list(array $entry, array $keys): ?array {
		foreach ($keys as $key) {
			if (is_array($entry[$key] ?? null) === true) {
				return array_values(array_filter($entry[$key], 'is_string'));
			}
		}

		return null;
	}//end list()

	/**
	 * A legal basis in the record's vocabulary (`public-task` reads as `public_task`), or null.
	 *
	 * @param string|null $value The declared legal basis.
	 *
	 * @return string|null
	 */
	private function legalBasis(?string $value): ?string {
		if ($value === null) {
			return null;
		}

		$basis = str_replace('-', '_', strtolower($value));
		if (in_array(needle: $basis, haystack: Verwerkingsactiviteit::LEGAL_BASIS_VOCABULARY, strict: true) === false) {
			return null;
		}

		return $basis;
	}//end legalBasis()
}//end class
