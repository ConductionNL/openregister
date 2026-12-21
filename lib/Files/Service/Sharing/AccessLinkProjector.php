<?php

/**
 * Projects an object into what an access link may publish.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\Sharing;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealMaskerInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderFilters;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The fields, `@self` keys and timeline entries a link publishes, read as nobody (split out of AccessLinkReader).
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
 */
final class AccessLinkProjector {
	/**
	 * Schema configuration keys that copy a property into a publishable `@self` key.
	 *
	 * The publishable subset of RenderObject::METADATA_COPIES: a copy of a
	 * property the reader may not see is withheld with it.
	 *
	 * @var array<string, string>
	 */
	private const METADATA_COPIES = [
		'objectNameField'        => 'name',
		'objectDescriptionField' => 'description',
		'objectSummaryField'     => 'summary',
	];

	/**
	 * The `@self` keys a link may publish.
	 *
	 * An allow-list, never a deny-list. A key added to `@self` later is absent
	 * from published output until somebody decides it belongs there, which is
	 * the safe direction for a surface that answers without a session.
	 *
	 * @var array<int, string>
	 */
	private const PUBLISHABLE_SELF_KEYS = [
		'id',
		'uuid',
		'name',
		'description',
		'summary',
		'register',
		'schema',
		'published',
		'depublished',
		'created',
		'updated',
	];

	/**
	 * Constructor.
	 *
	 * @param AccessLinkReaderSources $sources The object read path (runs the property filter as nobody).
	 * @param AccessLinkReaderFilters $filters Schema mapper, property RBAC handler and public timeline.
	 * @param LoggerInterface $logger PSR logger.
	 * @param ExplicitRevealMaskerInterface $masks Masks the explicit-reveal values a link never reveals.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AccessLinkReaderSources $sources,
		private readonly AccessLinkReaderFilters $filters,
		private readonly LoggerInterface $logger,
		private readonly ExplicitRevealMaskerInterface $masks,
	) {
	}//end __construct()

	/**
	 * One object, reduced to what a link may publish.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The published projection.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	public function project(ObjectEntity $object): array {
		$data = $this->filteredProperties(object: $object);

		$self = self::publishableSelf(serialised: $object->jsonSerialize());

		foreach ($this->withheldCopies(object: $object, published: $data) as $field) {
			unset($self[$field]);
		}

		$data['@self'] = $self;
		$data['id'] = $object->getUuid();

		return $data;
	}//end project()

	/**
	 * The published projection of every live object among the candidates.
	 *
	 * @param array<int|string, mixed> $candidates The search results.
	 *
	 * @return array<int, array<string, mixed>> The projections.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	public function projectLive(array $candidates): array {
		$rows = [];
		foreach ($candidates as $candidate) {
			if ($candidate instanceof ObjectEntity === false || $candidate->isSoftDeleted() === true) {
				continue;
			}

			$rows[] = $this->project(object: $candidate);
		}

		return $rows;
	}//end projectLive()

	/**
	 * The publishable keys of a serialised object's `@self`.
	 *
	 * @param array<string, mixed> $serialised The serialised object.
	 *
	 * @return array<string, mixed> The publishable `@self` keys.
	 */
	private static function publishableSelf(array $serialised): array {
		$self = $serialised['@self'] ?? null;
		if (is_array($self) === false) {
			return [];
		}

		$publishable = [];
		foreach (self::PUBLISHABLE_SELF_KEYS as $key) {
			if (array_key_exists($key, $self) === true) {
				$publishable[$key] = $self[$key];
			}
		}

		return $publishable;
	}//end publishableSelf()

	/**
	 * The `@self` keys that copy a property the published body left out.
	 *
	 * `objectDescriptionField` and its siblings copy a property into
	 * `@self.description` at save time, so stripping the property alone still
	 * served its value. An object without a schema has no configured copies; a
	 * schema that cannot be resolved withholds every copy.
	 *
	 * @param ObjectEntity         $object    The object.
	 * @param array<string, mixed> $published The filtered properties.
	 *
	 * @return array<int, string> The `@self` keys to leave out.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function withheldCopies(ObjectEntity $object, array $published): array {
		$schemaId = trim((string)$object->getSchema());
		if ($schemaId === '') {
			return [];
		}

		$schema = $this->resolveSchema(schemaId: $schemaId);
		if ($schema instanceof Throwable) {
			$this->logger->info('[AccessLinkReader] Withholding every @self copy, the schema does not resolve: ' . $schema->getMessage());
			return array_values(self::METADATA_COPIES);
		}

		return self::copiesLeftOut(
			configuration: ($schema->getConfiguration() ?? []),
			unpublished: array_diff_key($object->getObject(), $published)
		);
	}//end withheldCopies()

	/**
	 * The `@self` keys whose configured source property is stored but not published.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 * @param array<string, mixed> $unpublished   The stored properties the filtered body left out.
	 *
	 * @return array<int, string> The `@self` keys to leave out.
	 */
	private static function copiesLeftOut(array $configuration, array $unpublished): array {
		$withheld = [];
		foreach (self::METADATA_COPIES as $configKey => $field) {
			$source = explode('.', trim((string)($configuration[$configKey] ?? '')))[0];
			if ($source !== '' && array_key_exists($source, $unpublished) === true) {
				$withheld[] = $field;
			}
		}

		return $withheld;
	}//end copiesLeftOut()

	/**
	 * An object's own properties, with everything a reader may not see removed.
	 *
	 * Runs as nobody, also when the holder has a session. An anonymous
	 * reader is in no group, so a property-authorised property is dropped and a
	 * write-only one is dropped for everybody. A schema that cannot be resolved
	 * yields nothing rather than everything: failing open here would publish a
	 * record whose rules could not be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The readable properties.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	private function filteredProperties(ObjectEntity $object): array {
		$schemaId = trim((string)$object->getSchema());
		if ($schemaId === '') {
			return [];
		}

		$schema = $this->resolveSchema(schemaId: $schemaId);
		if ($schema instanceof Throwable) {
			$this->logger->warning(
				'[AccessLinkReader] Refusing to publish an object whose schema does not resolve: '
				. $schema->getMessage()
			);
			return [];
		}

		// A link never reveals an explicit-reveal value: it reads masked.
		return $this->masks->masked(schema: $schema, object: $this->readableAsNobody(object: $object, schema: $schema));
	}//end filteredProperties()

	/**
	 * The schema with this id, read without RBAC, or the failure that stopped the read.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return Schema|Throwable The schema, or why it does not resolve.
	 */
	private function resolveSchema(string $schemaId): Schema|Throwable {
		try {
			return $this->filters->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $missing) {
			return $missing;
		}
	}//end resolveSchema()

	/**
	 * An object's properties a reader without a session may read.
	 *
	 * Judged as nobody even when the holder has a session: a signed-in
	 * non-member opening the link must not get the people on a record.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema       $schema The object's schema.
	 *
	 * @return array<string, mixed> The readable properties.
	 */
	private function readableAsNobody(ObjectEntity $object, Schema $schema): array {
		return $this->sources->objects->runAsAnonymous(
			fn (): array => $object->filterAsRecord(
				data: $object->getObject(),
				filter: fn (array $probe): array => $this->filters->properties->filterReadableProperties(schema: $schema, object: $probe)
			)
		);
	}//end readableAsNobody()

	/**
	 * The public half of an object's timeline.
	 *
	 * Fixed at `public`, never negotiated. `effectiveFilter()` would answer
	 * `public` for an anonymous caller too, but it answers `null` for a caller
	 * who may manage the object, and a link must publish the public half
	 * whatever session happens to be around it.
	 *
	 * PROJECTED, NOT PASSED THROUGH. This used to hand the link holder each
	 * public note exactly as the note service shapes it, which carries the
	 * author's user id and display name: a stranger with a link learned who
	 * at the organisation wrote every line. It also read notes only, so a
	 * kinded entry that exists as a record and not as a comment never
	 * appeared. {@see PublicTimeline} reads both and lets five keys out.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, array<string, mixed>> The published timeline entries.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	public function publicTimeline(ObjectEntity $object): array {
		return $this->filters->timeline->publicEntries(object: $object);
	}//end publicTimeline()
}//end class
