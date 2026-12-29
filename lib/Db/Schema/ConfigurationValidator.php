<?php

/**
 * ConfigurationValidator: validates a schema configuration key by key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Schema;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;
use OCA\OpenRegister\Exception\CalendarDateKindException;
use OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;

/**
 * Validates a schema configuration, keeping what passes and recording what it drops.
 *
 * One instance validates one configuration. The keys it dropped are read back
 * with droppedKeys(), so Schema can hand them to SchemaMapper for a warning.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class ConfigurationValidator {

	/**
	 * The annotation that names a schema's object source.
	 */
	private const OBJECT_SOURCE_ANNOTATION = 'x-openregister-object-source';

	/**
	 * The id of the database object-source provider, whose config may carry a query.
	 */
	private const DATABASE_PROVIDER = 'dbal-source';

	/**
	 * Routes each key to its rule.
	 *
	 * @var ConfigurationEntryRules
	 */
	private readonly ConfigurationEntryRules $entries;

	/**
	 * Tells an unknown `x-openregister-*` key from a declared one.
	 *
	 * @var AnnotationVocabulary
	 */
	private readonly AnnotationVocabulary $vocabulary;

	/**
	 * The keys dropped so far, in the order they were met.
	 *
	 * @var array<int, string>
	 */
	private array $dropped = [];

	/**
	 * Constructor.
	 *
	 * @param array|null                                 $properties    The schema's declared properties, which a write-only path must be rooted at.
	 * @param CalendarDateDeclarationCheckInterface|null $calendarDates The check of a calendar-provider block's declared dates.
	 * @param ShaclShapesBodyCheckInterface|null         $shapesBodies  The check that a shacl slice body parses.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function __construct(
		?array $properties,
		?CalendarDateDeclarationCheckInterface $calendarDates=null,
		?ShaclShapesBodyCheckInterface $shapesBodies=null
	) {
		$this->entries = new ConfigurationEntryRules(properties: $properties, calendarDates: $calendarDates, shapesBodies: $shapesBodies);
		$this->vocabulary = new AnnotationVocabulary();
	}//end __construct()

	/**
	 * Validate configuration array
	 *
	 * @param array $configuration Configuration array to validate
	 *
	 * @throws \InvalidArgumentException If validation fails
	 *
	 * @return array Validated configuration
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-schema-configuration-must-accept-and-persist-the-object-slug-keys
	 */
	public function validate(array $configuration): array {
		$validatedConfig = [];
		foreach ($configuration as $key => $value) {
			foreach ($this->keptValues(key: $key, value: $value) as $kept) {
				$validatedConfig[$key] = $kept;
			}
		}

		return $validatedConfig;
	}//end validate()

	/**
	 * The keys dropped by validate(), in the order they were met.
	 *
	 * @return array<int, string>
	 */
	public function droppedKeys(): array {
		return $this->dropped;
	}//end droppedKeys()

	/**
	 * The values one key keeps in the validated configuration (the last one wins).
	 *
	 * Per-key isolation (#419): a bad VALUE for one config key must never
	 * lose the whole configuration. Direct API saves surface the throw as
	 * a 400, but on APP IMPORT the throw is silently swallowed upstream and
	 * every OTHER key — x-openregister-mcp, x-openregister-lifecycle,
	 * x-openregister-calculations, mailObjectTemplate — is lost with it
	 * (observed: pipelinq `lead` carried an invalid linkedType and lost its
	 * entire config incl. its MCP tools). Drop the offending key, record it
	 * so SchemaMapper can warn, and keep the rest of the configuration.
	 *
	 * @param int|string $key   Configuration key.
	 * @param mixed      $value Raw value for the key.
	 *
	 * @throws \InvalidArgumentException If a key that must fail the whole save is invalid
	 *
	 * @return array The values the key keeps; empty when it is dropped.
	 */
	private function keptValues(int|string $key, mixed $value): array {
		if ((string)$key === self::OBJECT_SOURCE_ANNOTATION) {
			$this->guardSourceQuery(source: $value);
		}

		try {
			$accepted = $this->entries->validateConfigurationEntry(key: $key, value: $value);
		} catch (InvalidArgumentException $e) {
			$this->failWholeSaveOn(key: $key, refusal: $e);
			return $this->afterRefusal(key: $key, value: $value);
		}

		$this->noteUnknownAnnotation(key: (string)$key, accepted: $accepted);

		return $accepted;
	}//end keptValues()

	/**
	 * Record an annotation key the vocabulary does not know and that kept no value, so SchemaMapper can warn.
	 *
	 * @param string $key      Configuration key.
	 * @param array  $accepted The values the key keeps.
	 *
	 * @return void
	 */
	private function noteUnknownAnnotation(string $key, array $accepted): void {
		if ($accepted === [] && $this->vocabulary->isUnknownAnnotation(key: $key) === true) {
			$this->dropped[] = $key;
		}
	}//end noteUnknownAnnotation()

	/**
	 * Refuse a database source whose query is not a single read (design D-1).
	 *
	 * The guard runs on save so an author learns at once that a statement will
	 * never be read, and again on every read with the source's own platform.
	 * The whole save fails rather than the key being dropped: without its
	 * object source the schema would read as an ordinary, empty, writable one.
	 * Comment syntax here is the most lenient (MySQL's, which also strips `#`)
	 * because the source's platform is not known at save; the read re-checks
	 * with the real one.
	 *
	 * @param mixed $source The `x-openregister-object-source` value.
	 *
	 * @throws ObjectSourceQueryRefusedException When the query is not a single read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function guardSourceQuery(mixed $source): void {
		if (self::isDatabaseSource(source: $source) === false) {
			return;
		}

		$query = self::nonEmptyQuery(query: ($source['config']['query'] ?? null));
		if ($query === null) {
			return;
		}

		self::assertReadOnly(query: $query);
	}//end guardSourceQuery()

	/**
	 * Refuse a source query that is not a single read-only statement.
	 *
	 * @param string $query The source's SQL.
	 *
	 * @return void
	 *
	 * @throws ObjectSourceQueryRefusedException When the guard refuses the query.
	 */
	private static function assertReadOnly(string $query): void {
		try {
			(new ReadOnlyQueryGuard())->assert(sql: $query, platform: 'mysql');
		} catch (InvalidArgumentException $e) {
			throw new ObjectSourceQueryRefusedException(
				message: sprintf('%s.config.query was refused: %s', self::OBJECT_SOURCE_ANNOTATION, $e->getMessage()),
				code: 0,
				previous: $e
			);
		}
	}//end assertReadOnly()

	/**
	 * Whether an object source reads from the database provider.
	 *
	 * @param mixed $source The declared object source.
	 *
	 * @return bool True for a database source.
	 *
	 * @psalm-assert-if-true array $source
	 * @phpstan-assert-if-true array<string, mixed> $source
	 */
	private static function isDatabaseSource(mixed $source): bool {
		return is_array($source) === true && ($source['provider'] ?? null) === self::DATABASE_PROVIDER;
	}//end isDatabaseSource()

	/**
	 * A source query worth checking: a non-blank string.
	 *
	 * @param mixed $query The declared query.
	 *
	 * @return string|null The query, or null when there is none to check.
	 */
	private static function nonEmptyQuery(mixed $query): ?string {
		if (is_string($query) === false || trim($query) === '') {
			return null;
		}

		return $query;
	}//end nonEmptyQuery()

	/**
	 * Fail the whole save on a refusal that must not degrade to a dropped key.
	 *
	 * The write-only path annotation is exempt from per-key
	 * isolation and MUST fail the whole save.
	 *
	 * For every other key, "drop the offending key and keep the
	 * rest" is a safe degradation: the corresponding feature
	 * simply does not fire. For THIS key the failure mode is
	 * inverted — dropping it means the schema saves successfully
	 * with its nested secrets NO LONGER PROTECTED. A typo'd path
	 * (`configuratio.authentication.keys`) would persist a schema
	 * that looks annotated to a reviewer, passes save, and serves
	 * the secret in cleartext on the next read. That is precisely
	 * the phantom-annotation class this repo has been bitten by,
	 * except fail-OPEN instead of merely inert. A security control
	 * must fail closed and loudly: re-throw so a direct API save
	 * 400s and an app import aborts rather than silently shipping
	 * an unprotected schema.
	 *
	 * A REFUSED SHACL BLOCK FAILS THE SAVE TOO (shacl-validation design 3.3):
	 * dropped, a schema that carried shapes would save as one without them
	 * and stop validating with nobody told. Its 422 names the key.
	 *
	 * A DECLARED DATE KIND IS EXEMPT FOR THE SAME REASON, INVERTED.
	 *
	 * Dropping `calendarProvider` as a whole is a safe degradation:
	 * the virtual calendar does not appear and somebody notices. A
	 * typo INSIDE the `dates` block is not: the schema saves, it
	 * looks annotated to whoever wrote it, and the feed publishes an
	 * agenda that is silently missing the term they just declared.
	 * Nobody reads an empty agenda and concludes the schema is
	 * wrong. So this one fails loudly, naming the property.
	 *
	 * @param int|string               $key     The refused key.
	 * @param InvalidArgumentException $refusal Why it was refused.
	 *
	 * @throws \InvalidArgumentException The refusal, for a key that must fail the whole save.
	 *
	 * @return void
	 */
	private function failWholeSaveOn(int|string $key, InvalidArgumentException $refusal): void {
		if ((string)$key === Schema::WRITEONLY_PATHS_ANNOTATION
			|| $refusal instanceof CalendarDateKindException
			|| $refusal instanceof ShaclConfigurationException
		) {
			throw $refusal;
		}
	}//end failWholeSaveOn()

	/**
	 * Drop a refused key that may degrade, and say what it still keeps.
	 *
	 * @param int|string $key   The refused key.
	 * @param mixed      $value The refused value.
	 *
	 * @return array The values the key keeps: none, `false` for `draftLifetimeDays`, or the known ids of `linkedTypes`.
	 */
	private function afterRefusal(int|string $key, mixed $value): array {
		$kept = $this->keptOnRefusal(key: $key, value: $value);

		$this->dropped[] = (string)$key;

		return $kept;
	}//end afterRefusal()

	/**
	 * What a refused entry still keeps, as a list of zero or one value.
	 *
	 * @param int|string $key   The configuration key.
	 * @param mixed      $value The refused value.
	 *
	 * @return list<mixed> The value kept, or none.
	 */
	private function keptOnRefusal(int|string $key, mixed $value): array {
		// An unreadable `draftLifetimeDays` is kept as `false` (drafts kept):
		// dropping it would turn a typing error into "remove after 30 days".
		if ($key === 'draftLifetimeDays') {
			return [false];
		}

		if ($key === 'linkedTypes' && is_array($value) === true) {
			return $this->knownLinkedTypesKept(value: $value);
		}

		return [];
	}//end keptOnRefusal()

	/**
	 * The known ids a refused `linkedTypes` list keeps, as a list of zero or one value.
	 *
	 * One id whose app is not installed must not take the registered ones with
	 * it. The key is still recorded so the import warns about the id it left out.
	 *
	 * @param array $value The refused `linkedTypes` list.
	 *
	 * @return list<mixed> The known ids as one value, or none.
	 */
	private function knownLinkedTypesKept(array $value): array {
		$known = (new LinkedTypesRule())->knownLinkedTypes(value: $value);
		if ($known === []) {
			return [];
		}

		return [$known];
	}//end knownLinkedTypesKept()
}//end class
