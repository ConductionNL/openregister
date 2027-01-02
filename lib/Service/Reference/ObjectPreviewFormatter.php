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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\MdiIconRenderer;
use OCA\OpenRegister\Service\Reference\AppRoute\NoAccessReference;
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
 * reference URL shapes (see {@see self::shapes()}) and the rich-preview
 * shape resolved from an object. `parseReference()` (recognising) and
 * `buildCanonicalUrls()` (building, for cache invalidation) both iterate
 * the same pattern list, so they cannot drift out of sync — see
 * design.md D4 of the schema-scoped-smart-picker change.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
final class ObjectPreviewFormatter implements ObjectPreviewFormatterInterface, RegisterSchemaLabelsInterface, ObjectPreviewCacheInterface {

	/**
	 * The UUID sub-pattern of every reference shape (standard v4 format).
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

	/**
	 * Schemas read so far in this request, by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $schemas = [];

	/**
	 * Registers read so far in this request, by id.
	 *
	 * @var array<int, Register>
	 */
	private array $registers = [];

	/**
	 * The canonical object-reference URL shapes, read once from object-url-shapes.json
	 * beside this class: the single source of truth `parseReference()` and
	 * `buildCanonicalUrls()` both iterate. `pathTemplate` builds a URL (via `strtr()`);
	 * `pathPattern` is a `sprintf()` template for the recognising regex, with `%s`
	 * standing in for the UUID sub-pattern.
	 *
	 * @var array<int, array{name: string, pathTemplate: string, pathPattern: string}>|null
	 */
	private static ?array $shapes = null;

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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
	 * Iterates {@see self::shapes()} — the single source of truth for the
	 * three URL shapes OpenRegister recognises as an object reference.
	 *
	 * @param string $referenceText The URL to parse
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts or null
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function parseReference(string $referenceText): ?array {
		$base        = $this->baseUrl();
		$escapedBase = preg_quote($base, '/');
		foreach (self::shapes() as $pattern) {
			$regex  = sprintf('/^%s(?:\/index\.php)?%s$/i', $escapedBase, sprintf($pattern['pathPattern'], self::UUID_PATTERN));
			$parsed = self::matchReference(regex: $regex, referenceText: $referenceText);
			if ($parsed !== null) {
				return $parsed;
			}
		}

		return $this->parseAppRoute(referenceText: $referenceText, base: $base);
	}//end parseReference()

	/**
	 * The object a link into another app's declared route names, or null.
	 *
	 * Only a link on this instance is looked up; the app route index answers the rest (design D2, D4).
	 *
	 * @param string $referenceText The URL to parse.
	 * @param string $base          This instance's base URL, as parseReference() read it.
	 *
	 * @return array{registerId: int, schemaId: int, uuid: string}|null Parsed parts or null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	private function parseAppRoute(string $referenceText, string $base): ?array {
		if (str_starts_with(strtolower($referenceText), strtolower($base.'/')) === false) {
			return null;
		}

		return $this->sources->appRouteObjects()?->resolve(path: substr($referenceText, strlen($base)));
	}//end parseAppRoute()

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
	 * Iterates the same {@see self::shapes()} array `parseReference()` uses,
	 * so a pattern this class can recognise is always a pattern it can also
	 * build — there is no separately maintained "build" list to drift out of
	 * sync. Used by the cache-invalidation hook (design.md D4) to invalidate
	 * every URL shape a cached preview of this object might be keyed under.
	 *
	 * @param ObjectRef $ref The register and schema database ids and the object UUID.
	 *
	 * @return string[] Every canonical URL for this object, one per pattern
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
		foreach (self::shapes() as $pattern) {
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function buildReference(string $referenceText): ?IReference {
		$parsed = $this->parseReference(referenceText: $referenceText);
		if ($parsed === null) {
			return null;
		}

		try {
			$reference = $this->referenceFor(parsed: $parsed, referenceText: $referenceText);
		} catch (\Exception $exception) {
			// Authorization errors and failures look the same as a missing object: the "No access" card leaks nothing.
			$this->logUnresolved(exception: $exception, referenceText: $referenceText);
			$reference = null;
		}

		return ($reference ?? $this->noAccess(referenceText: $referenceText));
	}//end buildReference()

	/**
	 * The page card of a link into an app's page, or null when the link names no page.
	 *
	 * @param string $referenceText The URL.
	 * @param bool   $anonymous     Whether to answer as the anonymous visitor (a public share), whoever is signed in.
	 *
	 * @return IReference|null The page card, the "No access" card for a page the viewer may not open, or null.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	#[\Override]
	public function buildPageReference(string $referenceText, bool $anonymous=false): ?IReference {
		$base = $this->baseUrl();
		if (str_starts_with(strtolower($referenceText), strtolower($base.'/')) === false) {
			return null;
		}

		$card = $this->sources->appRoutePageCards()?->card(
			path: substr($referenceText, strlen($base)),
			user: (($anonymous === true) ? null : $this->sources->viewer())
		);
		if ($card === null) {
			return null;
		}

		if ($card['denied'] === true) {
			return $this->noAccess(referenceText: $referenceText);
		}

		$reference = new Reference($referenceText);
		$reference->setTitle($card['title']);
		$reference->setDescription($card['description']);
		$reference->setImageUrl($card['icon']);
		$reference->setUrl($referenceText);

		return $reference;
	}//end buildPageReference()

	/**
	 * The "No access" reference of a link whose target is hidden, missing or unreadable.
	 *
	 * @param string $referenceText The matched URL.
	 *
	 * @return IReference The card, with the app the link points into.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	private function noAccess(string $referenceText): IReference {
		$appId = 'openregister';
		if (preg_match('#/apps/([^/?\#]+)#', $referenceText, $found) === 1) {
			$appId = $found[1];
		}

		return (new NoAccessReference(l10n: $this->l10n))->for(url: $referenceText, appId: $appId);
	}//end noAccess()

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
			$this->headline(card: $card, object: new PreviewedObject(parsed: $parsed, objectData: $objectData)),
			$this->location(parsed: $parsed, selfData: $selfData),
			[
				'properties' => (new ObjectPreviewText(l10n: $this->l10n))->cardProperties(
					rows: ($card?->summaryRows(objectData: $objectData) ?? []),
					objectData: $objectData
				),
			]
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
	 * @param ReferenceCardDeclaration|null $card   The declaration, or null.
	 * @param PreviewedObject               $object The parsed reference and the serialised object.
	 *
	 * @return array{id: string, title: string, description: string}
	 */
	private function headline(?ReferenceCardDeclaration $card, PreviewedObject $object): array {
		$objectData = $object->objectData;
		return [
			'id' => $object->parsed['uuid'],
			'title' => ($card?->title(objectData: $objectData)
				?? (new ObjectPreviewText(l10n: $this->l10n))->extractTitle(objectData: $objectData, selfData: $objectData['@self'])),
			'description' => $this->cardDescription(card: $card, object: $object),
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
				schema: $this->schema(schemaId: $schemaId)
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
	 * @param ReferenceCardDeclaration|null $card   The declaration, or null.
	 * @param PreviewedObject               $object The parsed reference and the rendered object.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
	 */
	private function cardDescription(?ReferenceCardDeclaration $card, PreviewedObject $object): string {
		$objectData = $object->objectData;
		$summary = (new ObjectPreviewText(l10n: $this->l10n))->summaryText(rows: ($card?->summaryRows(objectData: $objectData) ?? []));
		if ($summary !== '') {
			return $summary;
		}

		$described = (new ObjectPreviewText(l10n: $this->l10n))->extractDescription(objectData: $objectData);
		if ($described !== '' || $card === null) {
			return $described;
		}

		return $this->resolveSchemaName(schemaId: $object->parsed['schemaId']);
	}//end cardDescription()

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
	 * A schema, read once per request however many links name it.
	 *
	 * @param int $schemaId The schema ID.
	 *
	 * @return Schema The schema.
	 */
	private function schema(int $schemaId): Schema {
		return ($this->schemas[$schemaId] ??= $this->sources->schemaMapper->find($schemaId, _multitenancy: false, _rbac: false));
	}//end schema()

	/**
	 * A register, read once per request however many links name it.
	 *
	 * @param int $registerId The register ID.
	 *
	 * @return Register The register.
	 */
	private function register(int $registerId): Register {
		return ($this->registers[$registerId] ??= $this->sources->registerMapper->find($registerId, _multitenancy: false, _rbac: false));
	}//end register()

	/**
	 * Resolve a schema ID to its display title.
	 *
	 * @param int $schemaId The schema ID
	 *
	 * @return string The schema title or fallback
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function resolveSchemaName(int $schemaId): string {
		return $this->filledOrLogged(
			read: fn () => $this->schema(schemaId: $schemaId)->getTitle(),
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function resolveRegisterName(int $registerId): string {
		return $this->filledOrLogged(
			read: fn () => $this->register(registerId: $registerId)->getTitle(),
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	public function resolveSchemaIconName(int $schemaId): ?string {
		return $this->filledOrLogged(
			read: fn () => $this->schema(schemaId: $schemaId)->getIcon(),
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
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
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	#[\Override]
	public function getAppIconUrl(): string {
		return $this->urlGenerator->imagePath('openregister', 'app-dark.svg');
	}//end getAppIconUrl()

	/**
	 * The absolute base URL of this Nextcloud instance, right-trimmed.
	 *
	 * @return string The base URL, e.g. `https://cloud.example.com`
	 *
	 * @spec openspec/specs/schema-scoped-reference-providers/spec.md
	 */
	private function baseUrl(): string {
		return rtrim($this->urlGenerator->getAbsoluteURL('/'), '/');
	}//end baseUrl()

	/**
	 * The canonical object-reference URL shapes.
	 *
	 * @return array<int, array{name: string, pathTemplate: string, pathPattern: string}>
	 *
	 * @spec exclude reader of the URL shapes moved out of this class, no capability of its own
	 */
	private static function shapes(): array {
		if (self::$shapes === null) {
			$json = (string)file_get_contents(__DIR__ . '/object-url-shapes.json');
			self::$shapes = json_decode($json, true, 4, JSON_THROW_ON_ERROR)['shapes'];
		}

		return self::$shapes;
	}//end shapes()
}//end class
