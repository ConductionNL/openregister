<?php

/**
 * OpenRegister Object Preview Formatter
 *
 * Shared logic behind every OpenRegister Smart Picker reference provider:
 * recognising OpenRegister object URLs, building the canonical URLs for a
 * given object, and formatting the rich `IReference` preview card. Both the
 * generic `ObjectReferenceProvider` and the schema-scoped
 * `AbstractSchemaReferenceProvider` delegate to this service so the URL
 * shapes and the preview shape are defined exactly once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPreviewCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\MdiIconRenderer;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\Reference;
use OCP\IL10N;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Builds and recognises OpenRegister object references for the Smart Picker.
 *
 * Owns the single source of truth for OpenRegister's canonical object
 * reference URL shapes (see {@see self::PATTERNS}) and the rich-preview
 * shape resolved from an object. `parseReference()` (recognising) and
 * `buildCanonicalUrls()` (building, for cache invalidation) both iterate
 * the same pattern list, so they cannot drift out of sync — see
 * design.md D4 of the schema-scoped-smart-picker change.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
final class ObjectPreviewFormatter implements ObjectPreviewFormatterInterface, RegisterSchemaLabelsInterface, ObjectPreviewCacheInterface {

	/**
	 * Internal fields to exclude from preview properties.
	 *
	 * @var string[]
	 */
	private const INTERNAL_FIELDS = [
		'@self',
		'_translationMeta',
		'_schema',
		'_register',
		'_id',
		'_uuid',
		'_created',
		'_updated',
		'_owner',
		'_organisation',
		'id',
		'uuid',
	];

	/**
	 * Maximum number of preview properties to display.
	 *
	 * @var int
	 */
	private const MAX_PREVIEW_PROPERTIES = 4;

	/**
	 * Maximum length for description text.
	 *
	 * @var int
	 */
	private const MAX_DESCRIPTION_LENGTH = 200;

	/**
	 * The UUID sub-pattern of every reference shape (standard v4 format).
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

	/**
	 * Single source of truth for OpenRegister's canonical object-reference
	 * URL shapes. `parseReference()` and `buildCanonicalUrls()` both iterate
	 * this array — there is no second, independently maintained pattern
	 * list. `pathTemplate` builds a URL (via `strtr()`); `pathPattern` is a
	 * `sprintf()` template for the equivalent recognising regex, with `%s`
	 * standing in for the UUID sub-pattern. PHP class constants cannot hold
	 * closures, so both directions are expressed as data (templates)
	 * consumed by `parseReference()`/`buildCanonicalUrls()` rather than as
	 * callables — the guarantee (one list, both directions) is the same.
	 *
	 * @var array<int, array{name: string, pathTemplate: string, pathPattern: string}>
	 */
	private const PATTERNS = [
		[
			'name' => 'hash-routed',
			'pathTemplate' => '/apps/openregister/#/registers/{registerId}/schemas/{schemaId}/objects/{uuid}',
			'pathPattern' => '\/apps\/openregister\/#\/registers\/(\d+)\/schemas\/(\d+)\/objects\/(%s)',
		],
		[
			'name' => 'api',
			'pathTemplate' => '/apps/openregister/api/objects/{registerId}/{schemaId}/{uuid}',
			'pathPattern' => '\/apps\/openregister\/api\/objects\/(\d+)\/(\d+)\/(%s)',
		],
		[
			// The versioned API path OpenRegister links to since the unversioned paths were deprecated.
			'name' => 'api-v1',
			'pathTemplate' => '/apps/openregister/api/v1/objects/{registerId}/{schemaId}/{uuid}',
			'pathPattern' => '\/apps\/openregister\/api\/v1\/objects\/(\d+)\/(\d+)\/(%s)',
		],
		[
			'name' => 'direct-route',
			'pathTemplate' => '/apps/openregister/objects/{registerId}/{schemaId}/{uuid}',
			'pathPattern' => '\/apps\/openregister\/objects\/(\d+)\/(\d+)\/(%s)',
		],
	];

	/**
	 * Constructor for ObjectPreviewFormatter.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator
	 * @param IL10N $l10n The localization service
	 * @param ObjectPreviewSources $sources The object service, deep link registry and schema/register mappers
	 * @param LoggerInterface $logger Logger
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly IL10N $l10n,
		private readonly ObjectPreviewSources $sources,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Parse a reference URL into its component parts.
	 *
	 * Iterates {@see self::PATTERNS} — the single source of truth for the
	 * three URL shapes OpenRegister recognises as an object reference.
	 *
	 * @param string $referenceText The URL to parse
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts or null
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d4
	 */
	#[\Override]
	public function parseReference(string $referenceText): ?array {
		$escapedBase = preg_quote($this->baseUrl(), '/');
		foreach (self::PATTERNS as $pattern) {
			$regex  = sprintf('/^%s(?:\/index\.php)?%s$/i', $escapedBase, sprintf($pattern['pathPattern'], self::UUID_PATTERN));
			$parsed = self::matchReference(regex: $regex, referenceText: $referenceText);
			if ($parsed !== null) {
				return $parsed;
			}
		}

		return null;
	}//end parseReference()

	/**
	 * The parts of a reference URL one shape's regex matches, or null.
	 *
	 * @param string $regex         The full regex of one reference shape.
	 * @param string $referenceText The URL to parse.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts or null
	 */
	private static function matchReference(string $regex, string $referenceText): ?array {
		if (preg_match($regex, $referenceText, $matches) !== 1) {
			return null;
		}

		return [
			'registerId' => (int)$matches[1],
			'schemaId' => (int)$matches[2],
			'uuid' => $matches[3],
		];
	}//end matchReference()

	/**
	 * Forward-build every canonical URL for one object.
	 *
	 * Iterates the same {@see self::PATTERNS} array `parseReference()` uses,
	 * so a pattern this class can recognise is always a pattern it can also
	 * build — there is no separately maintained "build" list to drift out of
	 * sync. Used by the cache-invalidation hook (design.md D4) to invalidate
	 * every URL shape a cached preview of this object might be keyed under.
	 *
	 * @param ObjectRef $ref The register and schema database ids and the object UUID.
	 *
	 * @return string[] Every canonical URL for this object, one per pattern
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d4
	 */
	#[\Override]
	public function buildCanonicalUrls(ObjectRef $ref): array {
		return $this->canonicalUrls(
			placeholders: ['{registerId}' => (string)$ref->register, '{schemaId}' => (string)$ref->schema, '{uuid}' => $ref->id]
		);
	}//end buildCanonicalUrls()

	/**
	 * Every canonical URL shape with its placeholders filled in.
	 *
	 * @param array<string, string> $placeholders The register id, schema id and uuid, keyed by placeholder.
	 *
	 * @return array<int, string>
	 */
	private function canonicalUrls(array $placeholders): array {
		$baseUrl = $this->baseUrl();

		$urls = [];
		foreach (self::PATTERNS as $pattern) {
			$urls[] = $baseUrl . strtr($pattern['pathTemplate'], $placeholders);
		}

		return $urls;
	}//end canonicalUrls()

	/**
	 * Resolve the cache prefix for a reference URL: parse-and-collapse, or
	 * pass the text through unchanged when it does not match a known shape.
	 *
	 * The single place that decides what cache prefix a reference text
	 * hashes under — `getCachePrefix()` on both reference providers AND the
	 * cache-invalidation hook all delegate here, so no code path hand-types
	 * the `"{registerId}/{schemaId}/{uuid}"` format independently.
	 *
	 * @param string $referenceText The reference URL
	 *
	 * @return string Cache prefix based on register/schema/uuid, or the
	 *                original text when it does not parse
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d4
	 */
	#[\Override]
	public function resolveCachePrefix(string $referenceText): string {
		$parsed = $this->parseReference(referenceText: $referenceText);
		if ($parsed === null) {
			return $referenceText;
		}

		return $parsed['registerId'] . '/' . $parsed['schemaId'] . '/' . $parsed['uuid'];
	}//end resolveCachePrefix()

	/**
	 * Resolve a matched reference URL into a rich `IReference`.
	 *
	 * Fetches the object data, schema/register names, and deep link URL to
	 * build a rich preview card for the Smart Picker widget. Returns `null`
	 * on any failure, including an RBAC denial, without leaking metadata.
	 *
	 * @param string $referenceText The matched URL
	 *
	 * @return IReference|null The reference object or null on failure
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	#[\Override]
	public function buildReference(string $referenceText): ?IReference {
		$parsed = $this->parseReference(referenceText: $referenceText);
		if ($parsed === null) {
			return null;
		}

		try {
			return $this->referenceFor(parsed: $parsed, referenceText: $referenceText);
		} catch (\Exception $exception) {
			// Catch all exceptions including authorization errors.
			// Return null to prevent metadata leakage on RBAC failures.
			$this->logUnresolved(exception: $exception, referenceText: $referenceText);
			return null;
		}
	}//end buildReference()

	/**
	 * Log, at debug level, why a reference did not resolve.
	 *
	 * @param \Exception $exception     The failure.
	 * @param string     $referenceText The reference URL.
	 *
	 * @return void
	 */
	private function logUnresolved(\Exception $exception, string $referenceText): void {
		$this->logger->debug(
			'[ObjectPreviewFormatter] Failed to resolve reference: {error}',
			['error' => $exception->getMessage(), 'reference' => $referenceText]
		);
	}//end logUnresolved()

	/**
	 * The reference of a parsed URL, or null when its object is not found.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed        The parsed reference.
	 * @param string                                              $referenceText The matched URL.
	 *
	 * @return IReference|null The reference.
	 */
	private function referenceFor(array $parsed, string $referenceText): ?IReference {
		$object = $this->findObject(parsed: $parsed);
		if ($object === null) {
			return null;
		}

		return $this->composeReference(
			referenceText: $referenceText,
			richData: $this->richData(parsed: $parsed, objectData: $object->jsonSerialize())
		);
	}//end referenceFor()

	/**
	 * The referenced object, read as a lookup (the ambient audit cause), or null.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed The parsed reference.
	 *
	 * @return mixed The object, or null when it is not found.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function findObject(array $parsed): mixed {
		return (new WriteCause())->asLookup(fn () => $this->sources->objectService()->find(
			id: $parsed['uuid'],
			options: new ObjectFindOptions(register: $parsed['registerId'], schema: $parsed['schemaId'])
		));
	}//end findObject()

	/**
	 * Build the reference for a found object from its rich data.
	 *
	 * @param string               $referenceText The original URL.
	 * @param array<string, mixed> $richData      The `openregister-object` rich object; see richData().
	 *
	 * @return IReference
	 */
	private function composeReference(string $referenceText, array $richData): IReference {
		$reference = new Reference($referenceText);
		$reference->setTitle($richData['title']);
		$reference->setDescription($richData['description']);
		$reference->setImageUrl($richData['image_url'] ?? $richData['icon_url']);
		$reference->setUrl($richData['url']);
		$reference->setRichObject('openregister-object', $richData);

		return $reference;
	}//end composeReference()

	/**
	 * The `openregister-object` rich object of a found object, from its serialised data.
	 *
	 * The metadata lives in `@self` and nowhere else: `jsonSerialize()` always emits it, so it
	 * is read without a fallback, and `updated` is read from it alone.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed     The parsed reference.
	 * @param array<string, mixed>                                $objectData The serialised object.
	 *
	 * @return array<string, mixed>
	 */
	private function richData(array $parsed, array $objectData): array {
		$selfData = $objectData['@self'];
		$card     = $this->declaredCard(schemaId: $parsed['schemaId']);
		$image    = $card?->image(objectData: $objectData);

		$rich = array_merge(
			$this->headline(card: $card, objectData: $objectData, parsed: $parsed),
			$this->location(parsed: $parsed, selfData: $selfData),
			['properties' => $this->cardProperties(card: $card, objectData: $objectData)]
		);

		// Only a declared image adds the key: an undeclared schema's card keeps
		// the shape every existing consumer reads.
		if ($image !== null) {
			$rich['image_url'] = $image;
		}

		return $rich;
	}//end richData()

	/**
	 * The id, title and description of the rich object.
	 *
	 * @param ReferenceCardDeclaration|null                       $card       The declaration, or null.
	 * @param array<string, mixed>                                $objectData The serialised object.
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed     The parsed reference.
	 *
	 * @return array{id: string, title: string, description: string}
	 */
	private function headline(?ReferenceCardDeclaration $card, array $objectData, array $parsed): array {
		return [
			'id' => $parsed['uuid'],
			'title' => ($card?->title(objectData: $objectData) ?? $this->extractTitle(objectData: $objectData, selfData: $objectData['@self'])),
			'description' => $this->cardDescription(card: $card, objectData: $objectData, parsed: $parsed),
		];
	}//end headline()

	/**
	 * Where the object lives: its schema, register, URL, icon and last update.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed   The parsed reference.
	 * @param mixed                                               $selfData The object's `@self` metadata.
	 *
	 * @return array<string, mixed>
	 */
	private function location(array $parsed, mixed $selfData): array {
		return [
			'schema' => ['id' => $parsed['schemaId'], 'title' => $this->resolveSchemaName(schemaId: $parsed['schemaId'])],
			'register' => ['id' => $parsed['registerId'], 'title' => $this->resolveRegisterName(registerId: $parsed['registerId'])],
			'url' => $this->resolveObjectUrl(parsed: $parsed, selfData: $selfData),
			'icon_url' => $this->resolveDeepLinkOrDefaultIconUrl(registerId: $parsed['registerId'], schemaId: $parsed['schemaId']),
			'updated' => $selfData['updated'] ?? '',
		];
	}//end location()

	/**
	 * The card this schema declares, or null when it declares none.
	 *
	 * A schema that cannot be loaded reads as declaring none: the dull default
	 * is the right failure for something that renders in a chat window.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return ReferenceCardDeclaration|null The declaration.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private function declaredCard(int $schemaId): ?ReferenceCardDeclaration {
		try {
			return ReferenceCardDeclaration::of(
				schema: $this->sources->schemaMapper->find($schemaId, _multitenancy: false, _rbac: false)
			);
		} catch (\Exception $e) {
			$this->logger->debug(
				message: '[ObjectPreviewFormatter] Reference card declaration not resolved',
				context: ['schemaId' => $schemaId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end declaredCard()

	/**
	 * The card's description: the declared summary rows, else the object's own
	 * summary or description. A declared card with neither falls back to the
	 * schema's name, which is what the card of an undeclared schema shows
	 * beside its title through `schema.title` of the rich object.
	 *
	 * @param ReferenceCardDeclaration|null $card       The declaration, or null.
	 * @param array<string, mixed>          $objectData The rendered object.
	 * @param array<string, mixed>          $parsed     The parsed reference.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private function cardDescription(?ReferenceCardDeclaration $card, array $objectData, array $parsed): string {
		$summary = self::summaryText(card: $card, objectData: $objectData);
		if ($summary !== '') {
			return $summary;
		}

		$described = $this->extractDescription(objectData: $objectData);
		if ($described !== '' || $card === null) {
			return $described;
		}

		return $this->resolveSchemaName(schemaId: $parsed['schemaId']);
	}//end cardDescription()

	/**
	 * The declared summary rows as one line (`label: value · ...`), or '' when none are declared or filled.
	 *
	 * @param ReferenceCardDeclaration|null $card       The declaration, or null.
	 * @param array<string, mixed>          $objectData The rendered object.
	 *
	 * @return string The summary line.
	 */
	private static function summaryText(?ReferenceCardDeclaration $card, array $objectData): string {
		$rows = ($card?->summaryRows(objectData: $objectData) ?? []);
		return implode(' · ', array_map(static fn (array $row): string => $row['label'] . ': ' . $row['value'], $rows));
	}//end summaryText()

	/**
	 * The card's rows: the declared summary properties, else the first few the object fills.
	 *
	 * @param ReferenceCardDeclaration|null $card       The declaration, or null.
	 * @param array<string, mixed>          $objectData The rendered object.
	 *
	 * @return array<int, array{label: string, value: string}> The rows.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private function cardProperties(?ReferenceCardDeclaration $card, array $objectData): array {
		$rows = ($card?->summaryRows(objectData: $objectData) ?? []);
		if ($rows !== []) {
			return $rows;
		}

		return $this->extractPreviewProperties(objectData: $objectData);
	}//end cardProperties()

	/**
	 * The absolute object URL: the registered deep link, else the show route.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed   The parsed reference.
	 * @param mixed                                               $selfData The object's `@self` metadata.
	 *
	 * @return string
	 */
	private function resolveObjectUrl(array $parsed, mixed $selfData): string {
		$objectUrl = $this->sources->deepLinkRegistry->resolveUrl(
			registerId: $parsed['registerId'],
			schemaId: $parsed['schemaId'],
			objectData: self::flatData(parsed: $parsed, selfData: $selfData)
		);

		if ($objectUrl === null) {
			$objectUrl = $this->urlGenerator->linkToRoute(
				'openregister.objects.show',
				['register' => $parsed['registerId'], 'schema' => $parsed['schemaId'], 'id' => $parsed['uuid']]
			);
		}

		return $this->urlGenerator->getAbsoluteURL($objectUrl);
	}//end resolveObjectUrl()

	/**
	 * The object's `@self` metadata with its uuid, register and schema, as a deep link template reads it.
	 *
	 * @param array{registerId: int, schemaId: int, uuid: string} $parsed   The parsed reference.
	 * @param mixed                                               $selfData The object's `@self` metadata.
	 *
	 * @return array<string, mixed>
	 */
	private static function flatData(array $parsed, mixed $selfData): array {
		$selfArray = [];
		if (is_array($selfData) === true) {
			$selfArray = $selfData;
		}

		return array_merge(
			$selfArray,
			['uuid' => $parsed['uuid'], 'register' => $parsed['registerId'], 'schema' => $parsed['schemaId']]
		);
	}//end flatData()

	/**
	 * Resolve a schema ID to its display title.
	 *
	 * @param int $schemaId The schema ID
	 *
	 * @return string The schema title or fallback
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	#[\Override]
	public function resolveSchemaName(int $schemaId): string {
		return $this->filledOrLogged(
			read: fn () => $this->sources->schemaMapper->find($schemaId, _multitenancy: false, _rbac: false)->getTitle(),
			message: '[ObjectPreviewFormatter] Schema name not resolved',
			context: ['schemaId' => $schemaId]
		) ?? $this->l10n->t('Unknown schema');
	}//end resolveSchemaName()

	/**
	 * Resolve a register ID to its display title.
	 *
	 * @param int $registerId The register ID
	 *
	 * @return string The register title or fallback
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	#[\Override]
	public function resolveRegisterName(int $registerId): string {
		return $this->filledOrLogged(
			read: fn () => $this->sources->registerMapper->find($registerId, _multitenancy: false, _rbac: false)->getTitle(),
			message: '[ObjectPreviewFormatter] Register name not resolved',
			context: ['registerId' => $registerId]
		) ?? $this->l10n->t('Unknown register');
	}//end resolveRegisterName()

	/**
	 * Resolve a schema ID to its configured MDI icon reference (e.g. "Dog").
	 *
	 * Tenancy/RBAC bypassed: this answers "what icon is configured", not an
	 * access-controlled question — the caller already resolved the object
	 * (or is only building a picker entry's static metadata).
	 *
	 * @param int $schemaId The schema ID
	 *
	 * @return string|null The schema's icon reference, or null when unset/unknown
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2
	 */
	public function resolveSchemaIconName(int $schemaId): ?string {
		return $this->filledOrLogged(
			read: fn () => $this->sources->schemaMapper->find($schemaId, _multitenancy: false, _rbac: false)->getIcon(),
			message: '[ObjectPreviewFormatter] Schema icon not resolved',
			context: ['schemaId' => $schemaId]
		);
	}//end resolveSchemaIconName()

	/**
	 * The non-empty string a lookup reads, or null when it reads none or fails.
	 *
	 * A failure is logged at debug level with the lookup's context and the
	 * exception message, and never thrown: a name or icon that cannot be read
	 * falls back to the caller's default.
	 *
	 * @param \Closure(): ?string  $read    The lookup.
	 * @param string               $message The debug message on failure.
	 * @param array<string, mixed> $context The debug context on failure.
	 *
	 * @return string|null The value, or null.
	 */
	private function filledOrLogged(\Closure $read, string $message, array $context): ?string {
		try {
			$value = $read();
		} catch (\Exception $e) {
			$this->logger->debug(message: $message, context: array_merge($context, ['exception' => $e->getMessage()]));
			return null;
		}

		if ($value === null || $value === '') {
			return null;
		}

		return $value;
	}//end filledOrLogged()

	/**
	 * Resolve a schema's configured MDI icon to a same-origin renderable URL.
	 *
	 * Same resolution `ObjectsProvider::resolveSchemaIcon()` already
	 * performed inline: only icons in the curated {@see MdiIconRenderer} set
	 * are renderable; the caller falls back to another icon source when this
	 * returns `null` (e.g. the schema has no icon, or an unrecognised one).
	 *
	 * @param int $schemaId The schema ID
	 *
	 * @return string|null URL through the `openregister.icon.mdi` route, or null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MdiIconRenderer::has() is a stateless
	 *   lookup over a curated const map — the same pattern ObjectsProvider used
	 *   inline before this was extracted.
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2
	 */
	#[\Override]
	public function resolveMdiIconUrl(int $schemaId): ?string {
		$iconName = $this->resolveSchemaIconName(schemaId: $schemaId);
		if ($iconName === null || MdiIconRenderer::has(icon: $iconName) === false) {
			return null;
		}

		return $this->urlGenerator->linkToRoute(
			'openregister.icon.mdi',
			['name' => $iconName]
		);
	}//end resolveMdiIconUrl()

	/**
	 * Resolve the icon URL used by reference-provider previews: the deep
	 * link registry's icon for the (register, schema) pair, falling back to
	 * the generic OpenRegister app icon.
	 *
	 * @param int $registerId The register database ID
	 * @param int $schemaId The schema database ID
	 *
	 * @return string The resolved icon URL
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	public function resolveDeepLinkOrDefaultIconUrl(int $registerId, int $schemaId): string {
		$iconUrl = $this->sources->deepLinkRegistry->resolveIcon(
			registerId: $registerId,
			schemaId: $schemaId
		);

		if ($iconUrl === null) {
			return $this->getAppIconUrl();
		}

		return $iconUrl;
	}//end resolveDeepLinkOrDefaultIconUrl()

	/**
	 * The generic OpenRegister app icon, used as the final fallback whenever
	 * no more specific icon (schema MDI icon, deep-link icon) is available.
	 *
	 * @return string URL to the app icon
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	#[\Override]
	public function getAppIconUrl(): string {
		return $this->urlGenerator->imagePath('openregister', 'app-dark.svg');
	}//end getAppIconUrl()

	/**
	 * Extract the display title from object data.
	 *
	 * @param array $objectData The full object data
	 * @param array $selfData The @self metadata
	 *
	 * @return string The object title
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	private function extractTitle(array $objectData, array $selfData): string {
		// Try @self.name first, then the title property, then the name property.
		foreach ([($selfData['name'] ?? null), ($objectData['title'] ?? null), ($objectData['name'] ?? null)] as $candidate) {
			if ($this->isFilledString(value: $candidate) === true) {
				return $candidate;
			}
		}

		// Fall back to UUID.
		$uuid = $selfData['id'] ?? $objectData['id'] ?? '';
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return $this->l10n->t('Unknown Object');
	}//end extractTitle()

	/**
	 * Extract a description from object data.
	 *
	 * @param array $objectData The full object data
	 *
	 * @return string Truncated description (max 200 chars)
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	private function extractDescription(array $objectData): string {
		// Try summary first.
		$summary = ($objectData['summary'] ?? null);
		if ($this->isFilledString(value: $summary) === true) {
			return mb_substr($summary, 0, self::MAX_DESCRIPTION_LENGTH);
		}

		// Try description.
		$description = ($objectData['description'] ?? null);
		if ($this->isFilledString(value: $description) === false) {
			return '';
		}

		$desc = mb_substr($description, 0, self::MAX_DESCRIPTION_LENGTH);
		if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
			$desc .= '...';
		}

		return $desc;
	}//end extractDescription()

	/**
	 * Whether a value is a string that `empty()` does not treat as empty.
	 *
	 * @param mixed $value The candidate.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true non-empty-string $value
	 */
	private function isFilledString(mixed $value): bool {
		return empty($value) === false && is_string($value) === true;
	}//end isFilledString()

	/**
	 * Extract up to 4 preview properties from object data.
	 *
	 * Skips internal fields and non-scalar values.
	 *
	 * @param array $objectData The full object data
	 *
	 * @return array<int, array{label: string, value: string}> Preview properties
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d1
	 */
	private function extractPreviewProperties(array $objectData): array {
		$properties = [];
		$count = 0;

		foreach ($objectData as $key => $value) {
			if ($count >= self::MAX_PREVIEW_PROPERTIES) {
				break;
			}

			$property = $this->previewProperty(key: $key, value: $value);
			if ($property !== null) {
				$properties[] = $property;
				$count++;
			}
		}

		return $properties;
	}//end extractPreviewProperties()

	/**
	 * The preview row for one top-level field, or null when it is not shown.
	 *
	 * Internal fields and fields starting with `_` or `@` are skipped; only
	 * non-empty strings (cut at 100 characters) and numbers are shown.
	 *
	 * @param int|string $key   The field name.
	 * @param mixed      $value The field value.
	 *
	 * @return array{label: string, value: string}|null
	 */
	private function previewProperty(int|string $key, mixed $value): ?array {
		if ($this->isPreviewKey(key: $key) === false) {
			return null;
		}

		$shown = $this->previewValue(value: $value);
		if ($shown === '') {
			return null;
		}

		return ['label' => ucfirst($key), 'value' => $shown];
	}//end previewProperty()

	/**
	 * Whether a field may appear in the preview: not internal, not `_` / `@` prefixed.
	 *
	 * @param int|string $key The field name.
	 *
	 * @return bool
	 */
	private function isPreviewKey(int|string $key): bool {
		if (in_array($key, self::INTERNAL_FIELDS, true) === true) {
			return false;
		}

		return strpos($key, '_') !== 0 && strpos($key, '@') !== 0;
	}//end isPreviewKey()

	/**
	 * The shown text of a field value: a string cut at 100 characters, a
	 * number as text, otherwise '' (not shown; an empty string is not shown either).
	 *
	 * @param mixed $value The field value.
	 *
	 * @return string
	 */
	private function previewValue(mixed $value): string {
		if (is_string($value) === true) {
			return mb_substr($value, 0, 100);
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		return '';
	}//end previewValue()

	/**
	 * The absolute base URL of this Nextcloud instance, right-trimmed.
	 *
	 * @return string The base URL, e.g. `https://cloud.example.com`
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d4
	 */
	private function baseUrl(): string {
		return rtrim($this->urlGenerator->getAbsoluteURL('/'), '/');
	}//end baseUrl()
}//end class
