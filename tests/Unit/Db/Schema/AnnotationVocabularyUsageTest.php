<?php

/**
 * A key that OpenRegister reads is a key the vocabulary keeps, derived from usage.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\Schema;

use OCA\OpenRegister\Db\Schema\AnnotationVocabulary;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every `x-openregister` / `x-openregister-*` string literal in lib/ is either a schema
 * configuration key the vocabulary keeps, or named below as something else.
 *
 * The same defect shipped four times (#2168): an engine read a schema-level
 * key that was missing from AnnotationVocabulary::keys(), setConfiguration()
 * dropped it on save, the save answered 200 and the capability never ran.
 * This test derives the expected keys from the code that reads them, so a new
 * reader without a vocabulary entry fails here instead of in production. The
 * converse catches a phantom: a vocabulary key nothing reads.
 *
 * Only string literals count (comments and docblocks do not), and a key a
 * constant holds counts through the literal that defines the constant.
 *
 * @spec exclude schema plumbing, not a capability of its own (issue #2168)
 */
final class AnnotationVocabularyUsageTest extends TestCase {

	/**
	 * `x-openregister-*` names in lib/ that are not schema configuration keys,
	 * each with where it lives. Adding a key here is a claim that it is NOT
	 * read from a schema's configuration: if it is, it belongs in KEYS.
	 */
	private const NOT_SCHEMA_CONFIGURATION = [
		// Property-level annotations: they live on a property definition, not
		// in the schema's configuration, so setConfiguration() never sees them.
		'x-openregister-concepts'           => 'property: coded choice from a concept scheme',
		'x-openregister-consent'            => 'property: consent declaration',
		'x-openregister-default-expression' => 'property: computed default',
		'x-openregister-dependent-values'   => 'property: dependent value table',
		'x-openregister-encrypted'          => 'property: field encryption',
		'x-openregister-generated'          => 'property: generated identifier',
		'x-openregister-help'               => 'property: administered help text',
		'x-openregister-identifier'         => 'property: bsn|kvk|phone identifier match',
		'x-openregister-personal'           => 'property: personal data an export may leave out (dossiq#5323)',
		'x-openregister-property-source'    => 'property: where its values come from',
		'x-openregister-reference-filter'   => 'property: reference picker filter',
		'x-openregister-relation'           => 'property: named relation',
		'x-openregister-required-when'      => 'property: conditional required',
		'x-openregister-role'               => 'property: semantic role',
		'x-openregister-secret'             => 'property / settings declaration: sensitive value; also a webhook header',
		'x-openregister-system-owned'       => 'property: written only by the backend (SystemOwnedProperties)',
		'x-openregister-administrator-owned' => 'property: a newer seed keeps the stored value (AdministratorOwnedFields, #14658)',
		'x-openregister-inverse'            => 'property: introspected back-reference, not a field (#14107)',
		'x-openregister-sparql'             => 'property: false keeps it out of the SPARQL predicate map (#17531)',
		// Keys inside an authorization block, kept by PermissionCatalogue::CONTROL_KEYS.
		'x-openregister-token-grant'        => 'authorization block control key',
		// HTTP headers a flow webhook never binds.
		'x-openregister-signature'          => 'webhook request header',
		// Keys of a flow run's context, not of a schema.
		'x-openregister-attribution-base'   => 'flow run context',
		'x-openregister-attribution-run'    => 'flow run context',
		// Keys OpenRegister WRITES into a generated OpenAPI description.
		'x-openregister-catalogue'          => 'OAS output',
		'x-openregister-withheld-properties' => 'OAS output',
	];

	/**
	 * Vocabulary keys no engine in OpenRegister reads, because another app
	 * reads them from the schema; each names that app.
	 */
	private const READ_BY_ANOTHER_APP = [
		'x-openregister-agent-context' => 'hermiq',
	];

	/**
	 * Vocabulary keys no engine reads because they are prose for a person
	 * reading the schema; KEYS keeps them so a save does not drop them.
	 */
	private const PROSE_FOR_THE_READER = [
		'x-openregister-demo-data' => 'why a schema ships no generated demo data (bundled glossary and decision table schemas)',
	];

	public function testEveryKeyTheCodeNamesIsInTheVocabularyOrNamedAsNotConfiguration(): void {
		$unlisted = [];
		foreach ($this->literalsByKey() as $key => $files) {
			if (in_array($key, AnnotationVocabulary::keys(), true) === true
				|| array_key_exists($key, self::NOT_SCHEMA_CONFIGURATION) === true
			) {
				continue;
			}

			$unlisted[$key] = $files;
		}

		self::assertSame(
			[],
			$unlisted,
			'These x-openregister-* keys are named in lib/ but are neither in AnnotationVocabulary::keys() '
			.'(where setConfiguration() keeps them) nor named in NOT_SCHEMA_CONFIGURATION. A schema-level '
			.'key missing from KEYS is dropped on save with a 200 (#2168).'
		);
	}

	public function testEveryVocabularyKeyIsReadSomewhere(): void {
		$literals = $this->literalsByKey(exclude: 'lib/Db/Schema/AnnotationVocabulary.php');
		$phantoms = [];
		foreach (AnnotationVocabulary::keys() as $key) {
			if (isset($literals[$key]) === false
				&& array_key_exists($key, self::READ_BY_ANOTHER_APP) === false
				&& array_key_exists($key, self::PROSE_FOR_THE_READER) === false
			) {
				$phantoms[] = $key;
			}
		}

		self::assertSame([], $phantoms, 'Vocabulary keys nothing in lib/ names, no other app is listed as reading and that are not prose for the reader.');
	}

	public function testTheNamedExceptionsAreStillNamedAndNotInTheVocabulary(): void {
		$literals = $this->literalsByKey();
		foreach (array_keys(self::NOT_SCHEMA_CONFIGURATION) as $key) {
			self::assertArrayHasKey($key, $literals, $key.' is no longer named in lib/: drop it from NOT_SCHEMA_CONFIGURATION.');
			self::assertNotContains($key, AnnotationVocabulary::keys(), $key.' is in the vocabulary: drop it from NOT_SCHEMA_CONFIGURATION.');
		}

		foreach (array_keys(self::READ_BY_ANOTHER_APP + self::PROSE_FOR_THE_READER) as $key) {
			self::assertContains($key, AnnotationVocabulary::keys());
		}
	}

	/**
	 * The `x-openregister-*` string literals in lib/, each with the files naming it.
	 *
	 * @param string|null $exclude A path relative to the app root to leave out.
	 *
	 * @return array<string, list<string>>
	 */
	private function literalsByKey(?string $exclude=null): array {
		$root  = dirname(__DIR__, 4);
		$found = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$relative = substr($file->getPathname(), strlen($root) + 1);
			if ($relative === $exclude) {
				continue;
			}

			foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
				if (is_array($token) === false || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
					continue;
				}

				$value = substr($token[1], 1, -1);
				if (preg_match('/^x-openregister(-[a-z0-9-]+)?$/', $value) === 1) {
					$found[$value][] = $relative;
				}
			}
		}

		ksort($found);
		return array_map(static fn (array $paths): array => array_values(array_unique($paths)), $found);
	}
}
