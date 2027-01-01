<?php

/**
 * OpenRegister Mapping Service
 *
 * Service for executing data mappings using Twig templating and dot notation.
 * Provides data transformation capabilities between different formats.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Adbar\Dot;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface;
use OCA\OpenRegister\Twig\MappingLanguageExtension;
use OCA\OpenRegister\Twig\MappingLexer;
use OCA\OpenRegister\Twig\MappingRejected;
use OCA\OpenRegister\Twig\MappingTwigInstaller;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Log\LoggerInterface;
use Throwable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TemplateWrapper;

/**
 * Service for executing data mappings
 *
 * Provides functionality to transform data from one format to another using
 * mapping configurations. Uses Twig templating for dynamic value transformations
 * and dot notation for nested array access.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)    Mapping execution requires comprehensive handling
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)      $list parameter clearly indicates list processing mode
 */
class MappingService implements MappingServiceInterface, MappingRunnerInterface {

	/**
	 * The output key of an item the mapping rejected with `fail(reason)`.
	 *
	 * A rejected mapping returns only `{_rejected: {reason, mapping}}`, so a
	 * caller can tell a refused item from a mapped one without catching.
	 */
	public const REJECTED = '_rejected';

	/**
	 * Casts that carry an argument: prefix as written => cast type.
	 *
	 * @var array<string, string>
	 */
	private const ARGUMENT_CASTS = [
		'unsetIfValue==' => 'unsetIfValue',
		'setNullIfValue==' => 'setNullIfValue',
		'countValue:' => 'countValue',
	];

	/**
	 * Casts that apply a PHP function to the value as it is.
	 *
	 * @var array<string, callable-string>
	 */
	private const VALUE_FUNCTION_CASTS = [
		'string' => 'strval',
		'int' => 'intval',
		'integer' => 'intval',
		'float' => 'floatval',
		'json' => 'json_encode',
	];

	/**
	 * Casts that apply a PHP function to the value as a string.
	 *
	 * @var array<string, callable-string>
	 */
	private const STRING_FUNCTION_CASTS = [
		'date' => 'date',
		'url' => 'urlencode',
		'urlDecode' => 'urldecode',
		'rawurl' => 'rawurlencode',
		'rawurlDecode' => 'rawurldecode',
		'html' => 'htmlentities',
		'htmlDecode' => 'html_entity_decode',
		'base64' => 'base64_encode',
		'base64Decode' => 'base64_decode',
	];

	/**
	 * Twig templating environment, built on first use by twig().
	 *
	 * @var Environment|null
	 */
	private ?Environment $twig = null;

	/**
	 * In-memory cache for compiled Twig templates, keyed by template string hash
	 *
	 * @var array<string, TemplateWrapper>
	 */
	private array $templateCache = [];

	/**
	 * Distributed cache for mapping entity lookups (APCu/Redis)
	 *
	 * @var ICache|null
	 */
	private ?ICache $mappingCache = null;

	/**
	 * Evaluates rules that are a single expression to their native value.
	 *
	 * @var MappingNativeValue
	 */
	private readonly MappingNativeValue $nativeValue;

	/**
	 * Cache TTL for mapping entities in seconds (5 minutes)
	 *
	 * @var int
	 */
	private const MAPPING_CACHE_TTL = 300;

	/**
	 * Cache key prefix for mapping entities
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'openregister_mapping_';

	/**
	 * MappingService constructor
	 *
	 * @param MappingMapperInterface $mappingMapper The mapping mapper for database operations
	 * @param ICacheFactory $cacheFactory Cache factory for distributed caching
	 * @param LoggerInterface $logger Logger for cache diagnostics
	 * @param IEventDispatcher|null $events Collects Twig functions contributed by other apps.
	 *                                      Nullable so the service still constructs where no
	 *                                      dispatcher is available (tests, early boot).
	 */
	public function __construct(
		private readonly MappingMapperInterface $mappingMapper,
		ICacheFactory $cacheFactory,
		private readonly LoggerInterface $logger,
		private readonly ?IEventDispatcher $events = null,
	) {
		$this->mappingCache = $this->createMappingCache(cacheFactory: $cacheFactory);
		$this->nativeValue  = new MappingNativeValue();
	}//end __construct()

	/**
	 * Build the Twig environment mappings render in.
	 *
	 * Autoescape is disabled: mappings transform data (not HTML), and the
	 * sandbox policy does not allow the `escape` filter that autoescaping
	 * injects into every output expression. Functions only another app can
	 * provide — `callSource` needs OpenConnector's CallService, the contract
	 * lookups its contract service — are collected BEFORE the sandbox policy
	 * is built, because a contributed function that is not allowlisted fails
	 * as "unknown function" inside a mapping, nowhere near its registration.
	 *
	 * @return Environment The sandboxed environment.
	 */
	private function twig(): Environment {
		// Built lazily: createTwig() dispatches RegisterMappingFunctionsEvent, and a listener
		// that resolves services depending on this one would otherwise recurse during construction.
		if ($this->twig === null) {
			$this->twig = $this->createTwig();
		}

		return $this->twig;
	}//end twig()

	/**
	 * Build the sandboxed environment with the built-in and contributed functions.
	 *
	 * @return Environment The sandboxed environment.
	 */
	private function createTwig(): Environment {
		$twig = new Environment(new ArrayLoader([]), ['autoescape' => false]);
		(new MappingTwigInstaller(mappingService: $this, mappingMapper: $this->mappingMapper))->installOn(twig: $twig);
		$twig->addExtension(new MappingLanguageExtension());
		$twig->setLexer(new MappingLexer(env: $twig));
		$twig->addFunction($this->nativeValue->captureFunction());

		$contributed = $this->contributedFunctions();
		foreach ($contributed['functions'] as $function) {
			$twig->addFunction($function);
		}

		$twig->addExtension((new MappingTwigSandbox())->extension(contributedNames: $contributed['names']));

		return $twig;
	}//end createTwig()

	/**
	 * The distributed cache for mapping entity lookups, or null when it cannot be created.
	 *
	 * @param ICacheFactory $cacheFactory Cache factory for distributed caching.
	 *
	 * @return ICache|null The cache, or null to fall back to the database.
	 */
	private function createMappingCache(ICacheFactory $cacheFactory): ?ICache {
		try {
			return $cacheFactory->createDistributed(self::CACHE_PREFIX);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MappingService] Failed to initialize distributed cache, falling back to DB-only',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end createMappingCache()

	/**
	 * Replaces strings in array keys, helpful for characters like . in array keys.
	 *
	 * @param array             $array   The array to encode the array keys for.
	 * @param MappingKeyRewrite $rewrite The substring to replace in every key, and its replacement.
	 *
	 * @return array The array with encoded array keys
	 *
	 * @spec exclude Pure array-key encoding helper used internally by executeMapping; no standalone behavior.
	 */
	public function encodeArrayKeys(array $array, MappingKeyRewrite $rewrite): array {
		$result = [];
		foreach ($array as $key => $value) {
			$newKey          = str_replace($rewrite->search, $rewrite->replacement, (string)$key);
			$result[$newKey] = $value;
			if (is_array($value) === true && $value !== []) {
				$result[$newKey] = $this->encodeArrayKeys(array: $value, rewrite: $rewrite);
			}
		}

		return $result;
	}//end encodeArrayKeys()

	/**
	 * Maps (transforms) an array (input) to a different array (output).
	 *
	 * One item; {@see executeListMapping()} maps a list.
	 *
	 * @param Mapping $mapping The mapping object that forms the recipe for the mapping
	 * @param array $input The array that need to be mapped (transformed) otherwise known as input
	 *
	 * @return array The result (output) of the mapping process
	 *
	 * @throws Exception When mapping fails
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[\Override]
	public function executeMapping(Mapping $mapping, array $input): array {
		$run      = new MappingRun(mapping: $mapping, input: $input);
		$dotArray = $this->startOutput(run: $run);
		try {
			$values = $this->mappedValues(run: $run);
		} catch (MappingRejected $rejected) {
			return [self::REJECTED => ['reason' => $rejected->reason, 'mapping' => $this->mappingLabel(mapping: $mapping)]];
		}

		self::setValues(dotArray: $dotArray, values: $values);

		$this->applyUnsets(mapping: $mapping, dotArray: $dotArray);
		$this->applyCasts(mapping: $mapping, dotArray: $dotArray);

		$output = $this->encodeArrayKeys(array: $dotArray->all(), rewrite: MappingKeyRewrite::decodeDots());

		return $this->unwrapRootValue(output: $output);
	}//end executeMapping()

	/**
	 * Write the mapped values into the output, each under its (dotted) output key.
	 *
	 * @param Dot                      $dotArray The output being built.
	 * @param array<int|string, mixed> $values   Output key => value.
	 *
	 * @return void
	 */
	private static function setValues(Dot $dotArray, array $values): void {
		foreach ($values as $key => $value) {
			$dotArray->set($key, $value);
		}
	}//end setValues()

	/**
	 * Map (transform) one input array with a mapping a caller outside Integrations holds.
	 *
	 * @param object $mapping The mapping, as MappingLookupInterface returned it.
	 * @param array  $input   The input.
	 *
	 * @return array The output.
	 *
	 * @throws InvalidArgumentException When the value is not a mapping.
	 * @throws Exception When mapping fails.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	#[\Override]
	public function runMapping(object $mapping, array $input): array {
		if (($mapping instanceof Mapping) === false) {
			throw new InvalidArgumentException('Not a mapping: ' . $mapping::class);
		}

		return $this->executeMapping(mapping: $mapping, input: $input);
	}//end runMapping()

	/**
	 * Whether a rule value can name a path in the input.
	 *
	 * Only a string or an integer can. A list or object literal is a value, and
	 * handing a nested one to `Dot::has()`, which reads an array as a list of
	 * paths, threw a TypeError.
	 *
	 * @param mixed $value The rule value.
	 *
	 * @return bool True when the value may be a path.
	 */
	private function isInputPath(mixed $value): bool {
		return (is_string($value) === true && $value !== '') || is_int($value) === true;
	}//end isInputPath()

	/**
	 * The name a rejection reports for its mapping: slug, else name, else id.
	 *
	 * @param Mapping $mapping The mapping.
	 *
	 * @return string The label.
	 */
	private function mappingLabel(Mapping $mapping): string {
		foreach ([$mapping->getSlug(), $mapping->getName(), (string)$mapping->getId()] as $label) {
			if (is_string($label) === true && $label !== '') {
				return $label;
			}
		}

		return '';
	}//end mappingLabel()

	/**
	 * The output a mapping starts from: empty, or for pass-through the input with dots in keys encoded.
	 *
	 * @param MappingRun $run The mapping recipe and its input.
	 *
	 * @return Dot The output to build on.
	 */
	private function startOutput(MappingRun $run): Dot {
		if ($run->mapping->getPassThrough() === true) {
			return new Dot($this->encodeArrayKeys(array: $run->input, rewrite: MappingKeyRewrite::encodeDots()));
		}

		return new Dot();
	}//end startOutput()

	/**
	 * Render one Twig template string against a context.
	 *
	 * The text is returned as rendered: an `&amp;` in the data stays `&amp;`.
	 *
	 * Ported from Integriq's copy (the former OpenConnector), which renders
	 * synchronisation endpoints with it; here it shares the mapping rules'
	 * environment and template cache.
	 *
	 * @param string               $template The template.
	 * @param array<string, mixed> $context  The variables it renders against.
	 *
	 * @return string The rendered text.
	 *
	 * @throws \Twig\Error\Error When the template does not parse or render
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#requirement-one-mapping-engine
	 */
	#[\Override]
	public function renderTemplateString(string $template, array $context = []): string {
		return $this->getCachedTemplate(templateString: $template)->render($context);
	}//end renderTemplateString()

	/**
	 * Map every item of a list, passing the extra values of a `listInput` wrapper down to each item.
	 *
	 * @param Mapping $mapping The mapping recipe.
	 * @param array   $input   The list, or a `listInput` wrapper with extra values.
	 *
	 * @return array The mapped items, keyed as in the list.
	 *
	 * @throws Exception When mapping an item fails
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[\Override]
	public function executeListMapping(Mapping $mapping, array $input): array {
		$listResult  = [];
		$extraValues = [];

		if (array_key_exists('listInput', $input) === true) {
			$extraValues = $input;
			$input       = $input['listInput'];
			unset($extraValues['listInput'], $extraValues['value']);
		}

		foreach ($input as $key => $value) {
			$itemInput        = $this->listItemInput(value: $value, extraValues: $extraValues);
			$listResult[$key] = $this->executeMapping(mapping: $mapping, input: $itemInput);
		}

		return $listResult;
	}//end executeListMapping()

	/**
	 * The input for one list item: the item itself, or, for a scalar item or
	 * when the list carries extra values, the item merged with `value` and the extras.
	 *
	 * The mapping function expects an array for its input, so this always returns one.
	 *
	 * @param mixed $value       The list item.
	 * @param array $extraValues The extra values of a `listInput` wrapper.
	 *
	 * @return array The item's input.
	 */
	private function listItemInput(mixed $value, array $extraValues): array {
		if (is_array($value) === false || empty($extraValues) === false) {
			return array_merge((array)$value, ['value' => $value], $extraValues);
		}

		return $value;
	}//end listItemInput()

	/**
	 * The value of every mapping rule, in rule order.
	 *
	 * A rule whose value is a path in the input takes the value found there; an
	 * array value is used as it is; any other value is rendered as a Twig
	 * template against the input. The root rule (`#`) is the exception: a
	 * value without Twig tags is a path, and a path not in the input gives null.
	 *
	 * @param MappingRun $run The mapping recipe and its input.
	 *
	 * @return array<int|string, mixed> Output key => value.
	 *
	 * @throws Exception When a template fails to render
	 */
	private function mappedValues(MappingRun $run): array {
		$dotInput = new Dot($this->encodeArrayKeys(array: $run->input, rewrite: MappingKeyRewrite::encodeDots()));
		$values   = [];

		foreach ($run->mapping->getMapping() as $key => $value) {
			$values[$key] = $this->ruleValue(run: $run, dotInput: $dotInput, key: $key, value: $value);
		}

		return $values;
	}//end mappedValues()

	/**
	 * The value of one mapping rule.
	 *
	 * @param MappingRun $run      The mapping recipe and its input.
	 * @param Dot        $dotInput The input, keys encoded for dot access.
	 * @param int|string $key      The output key of the rule.
	 * @param mixed      $value    The rule's value.
	 *
	 * @return mixed The path value, null for a missing root path, the array as it is, or the rendered template.
	 *
	 * @throws Exception When a template fails to render
	 */
	private function ruleValue(MappingRun $run, Dot $dotInput, int|string $key, mixed $value): mixed {
		if ($this->isPresentPath(dotInput: $dotInput, value: $value) === true) {
			return $dotInput->get($value);
		}

		if (self::isMissingRootPath(key: $key, value: $value) === true) {
			return null;
		}

		if (is_array($value) === true) {
			return $value;
		}

		return $this->renderRule(run: $run, key: $key);
	}//end ruleValue()

	/**
	 * Whether a rule's value is a path that the input holds.
	 *
	 * @param Dot   $dotInput The input, addressable by dotted path.
	 * @param mixed $value    The rule's value.
	 *
	 * @return bool
	 */
	private function isPresentPath(Dot $dotInput, mixed $value): bool {
		return $this->isInputPath(value: $value) === true && $dotInput->has($value) === true;
	}//end isPresentPath()

	/**
	 * Whether a rule is the root rule (`#`) holding a path without Twig tags, which the input did not hold.
	 *
	 * @param int|string $key   The rule's output key.
	 * @param mixed      $value The rule's value.
	 *
	 * @return bool
	 */
	private static function isMissingRootPath(int|string $key, mixed $value): bool {
		return $key === '#' && is_string($value) === true && preg_match('/{{|{%/', $value) !== 1;
	}//end isMissingRootPath()

	/**
	 * Render one rule's value as a Twig template against the input.
	 *
	 * @param MappingRun $run The mapping recipe (named in the error) and the input rendered against.
	 * @param int|string $key The output key whose rule is the template, named in the error.
	 *
	 * A rule that is one variable or one function call keeps a list or object
	 * as it is, and every type under `structured()` ({@see MappingNativeValue});
	 * any other value renders to a string.
	 *
	 * @return mixed The value, or the rendered text as rendered.
	 *
	 * @throws MappingRejected When the template calls `fail(reason)`.
	 * @throws Exception       When the template fails to render
	 *
	 * @spec openspec/specs/flow-mapping/spec.md#requirement-a-single-expression-rule-keeps-its-native-type
	 * @spec openspec/specs/flow-mapping/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MappingRejected::foundIn() is a stateless lookup over the error chain.
	 */
	private function renderRule(MappingRun $run, int|string $key): mixed {
		$template = (string)$run->mapping->getMapping()[$key];
		try {
			return $this->renderTemplate(run: $run, template: $template);
		} catch (Throwable $e) {
			$rejected = MappingRejected::foundIn(error: $e);
			if ($rejected !== null) {
				throw $rejected;
			}

			$mappingName = $run->mapping->getName() ?? 'Unknown';
			throw new Exception(
				"Error for mapping: {$mappingName}, key: $key, value: $template and message: {$e->getMessage()}"
			);
		}
	}//end renderRule()

	/**
	 * Render one template against the run's input: a single expression keeps its native type, anything else is text.
	 *
	 * @param MappingRun $run      The input rendered against.
	 * @param string     $template The rule's template.
	 *
	 * @return mixed The value, or the rendered text.
	 *
	 * @throws Throwable When the template fails to compile or render.
	 */
	private function renderTemplate(MappingRun $run, string $template): mixed {
		$expression = $this->nativeValue->expressionOf(twig: $this->twig(), template: $template);
		if ($expression === null) {
			return $this->getCachedTemplate(templateString: $template)->render($run->input);
		}

		$value = $this->nativeValue->evaluate(
			template: $this->getCachedTemplate(templateString: $this->nativeValue->capturingTemplate(expression: $expression)),
			context: $run->input
		);
		if ($this->nativeValue->isExplicit(expression: $expression) === true) {
			return $value;
		}

		return $this->nativeValue->scalarsAsText(value: $value);
	}//end renderTemplate()

	/**
	 * Remove the mapping's unset keys from the output.
	 *
	 * @param Mapping $mapping  The mapping recipe.
	 * @param Dot     $dotArray The output being built.
	 *
	 * @return void
	 */
	private function applyUnsets(Mapping $mapping, Dot $dotArray): void {
		foreach ($mapping->getUnset() as $unset) {
			if ($dotArray->has($unset) === false) {
				continue;
			}

			$dotArray->delete($unset);
		}
	}//end applyUnsets()

	/**
	 * Apply the mapping's casts to the output keys that exist.
	 *
	 * A cast is a list or a comma-separated string; each cast in it applies in order.
	 *
	 * @param Mapping $mapping  The mapping recipe.
	 * @param Dot     $dotArray The output being built.
	 *
	 * @return void
	 */
	private function applyCasts(Mapping $mapping, Dot $dotArray): void {
		foreach ($mapping->getCast() as $key => $cast) {
			if ($dotArray->has($key) === false) {
				continue;
			}

			if (is_array($cast) === false) {
				$cast = explode(',', (string)$cast);
			}

			foreach ($cast as $singleCast) {
				$this->handleCast(cast: $this->parseCast(cast: $singleCast) + ['key' => $key, 'dotArray' => $dotArray]);
			}
		}
	}//end applyCasts()

	/**
	 * Write a root-level value: an output holding only `#` becomes that value.
	 *
	 * A null root becomes an empty array, a scalar root a one-item list.
	 *
	 * @param array $output The mapped output.
	 *
	 * @return array The output to return.
	 */
	private function unwrapRootValue(array $output): array {
		$keys = array_keys($output);
		if (count($keys) !== 1 || $keys[0] !== '#') {
			return $output;
		}

		$rootValue = $output['#'];
		if ($rootValue === null) {
			return [];
		}

		if (is_array($rootValue) === true) {
			return $rootValue;
		}

		return [$rootValue];
	}//end unwrapRootValue()

	/**
	 * Handles a single cast operation.
	 *
	 * @param array{type: string, argument: string|null, key: string, dotArray: Dot} $cast The parsed cast,
	 *        the key of the field being cast and the dot array of the document being mapped.
	 *
	 * @return void
	 */
	private function handleCast(array $cast): void {
		$dotArray = $cast['dotArray'];
		$value = $this->applyCast(value: $dotArray->get($cast['key']), cast: $cast);

		// Don't reset key that was deleted on purpose.
		if ($dotArray->has($cast['key']) === true) {
			$dotArray->set($cast['key'], $value);
		}
	}//end handleCast()

	/**
	 * Split a cast into its type and its argument.
	 *
	 * `unsetIfValue==<v>`, `setNullIfValue==<v>` and `countValue:<key>` carry an
	 * argument; every other cast is a bare type.
	 *
	 * @param string $cast The cast as written in the mapping.
	 *
	 * @return array{type: string, argument: string|null} The cast type and its argument.
	 */
	private function parseCast(string $cast): array {
		foreach (self::ARGUMENT_CASTS as $prefix => $type) {
			if (str_starts_with($cast, $prefix) === true) {
				return ['type' => $type, 'argument' => substr($cast, strlen($prefix))];
			}
		}

		return ['type' => $cast, 'argument' => null];
	}//end parseCast()

	/**
	 * Apply a specific cast to a value.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	private function applyCast(mixed $value, array $cast): mixed {
		$type = $cast['type'];
		if (isset(self::VALUE_FUNCTION_CASTS[$type]) === true) {
			return (self::VALUE_FUNCTION_CASTS[$type])($value);
		}

		if (isset(self::STRING_FUNCTION_CASTS[$type]) === true) {
			return (self::STRING_FUNCTION_CASTS[$type])((string)$value);
		}

		return $this->applyNamedCast(value: $value, cast: $cast);
	}//end applyCast()

	/**
	 * Apply a cast that is not a plain PHP function.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	private function applyNamedCast(mixed $value, array $cast): mixed {
		return match ($cast['type']) {
			'bool', 'boolean' => $this->isTrueCastValue(value: $value),
			'?bool', '?boolean' => $this->castToNullableBool(value: $value),
			'array' => (array)$value,
			'jsonToArray' => $this->castJsonToArray(value: $value),
			'utf8' => $this->castToAscii(value: $value),
			'nullStringToNull' => $this->castNullStringToNull(value: $value),
			'coordinateStringToArray' => $this->coordinateStringToArray(coordinates: (string)$value),
			'moneyStringToInt' => (int)str_replace(',', '', str_replace('.', '', (string)$value)),
			'intToMoneyString' => number_format(($value / 100), 2, ',', '.'),
			default => $this->applyDocumentCast(value: $value, cast: $cast),
		};
	}//end applyNamedCast()

	/**
	 * Whether a value reads as true: 1, `true` or `yes` (case-insensitive).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a truthy value.
	 */
	private function isTrueCastValue(mixed $value): bool {
		return (int)$value === 1 || strtolower((string)$value) === 'true' || strtolower((string)$value) === 'yes';
	}//end isTrueCastValue()

	/**
	 * Cast to a boolean, keeping null and the empty string as null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool|null The boolean, or null for an empty value.
	 */
	private function castToNullableBool(mixed $value): ?bool {
		if ($value === null || $value === '') {
			return null;
		}

		return $this->isTrueCastValue(value: $value);
	}//end castToNullableBool()

	/**
	 * Decode a JSON string; an array passes unchanged.
	 *
	 * The text is decoded as it is. Only text that is not JSON as it stands is
	 * tried again with HTML entities decoded, for JSON that arrives entity-encoded
	 * (`{&quot;a&quot;:1}`); an `&amp;` inside valid JSON stays `&amp;`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The decoded value.
	 */
	private function castJsonToArray(mixed $value): mixed {
		if (is_array($value) === true) {
			return $value;
		}

		$decoded = json_decode((string)$value, true);
		if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
			$decoded = json_decode(html_entity_decode((string)$value), true);
		}

		return $decoded;
	}//end castJsonToArray()

	/**
	 * Transliterate a UTF-8 string to ASCII.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|false The ASCII string, or false when iconv fails.
	 */
	private function castToAscii(mixed $value): string|false {
		setlocale(category: LC_CTYPE, locales: 'cs_CZ');
		return iconv('UTF-8', 'ASCII//TRANSLIT', (string)$value);
	}//end castToAscii()

	/**
	 * Turn the string `null` into null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed Null for `null`, otherwise the value.
	 */
	private function castNullStringToNull(mixed $value): mixed {
		if ($value === 'null') {
			return null;
		}

		return $value;
	}//end castNullStringToNull()

	/**
	 * Apply a cast that reads or changes the mapped document.
	 *
	 * `keyCantBeValue` and `unsetIfValue` may delete the key; `setNullIfValue`
	 * may null the value; `countValue` counts another key's value.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The cast value; an unknown cast leaves the value unchanged.
	 */
	private function applyDocumentCast(mixed $value, array $cast): mixed {
		return match ($cast['type']) {
			'keyCantBeValue', 'unsetIfValue' => $this->unsetKeyWhenMatching(value: $value, cast: $cast),
			'setNullIfValue' => $this->nullWhenMatching(value: $value, argument: $cast['argument']),
			'countValue' => $this->countCastValue(value: $value, cast: $cast),
			default => $value,
		};
	}//end applyDocumentCast()

	/**
	 * Delete the key being cast when the value matches; the value is returned unchanged.
	 *
	 * `keyCantBeValue` matches a value equal to the key's own name,
	 * `unsetIfValue` a value matching the cast argument.
	 *
	 * @param mixed                $value The value being cast.
	 * @param array<string, mixed> $cast  The cast type and argument, the key being cast and the dot array.
	 *
	 * @return mixed The value.
	 */
	private function unsetKeyWhenMatching(mixed $value, array $cast): mixed {
		$matches = $this->matchesCastArgument(value: $value, argument: $cast['argument']);
		if ($cast['type'] === 'keyCantBeValue') {
			$matches = ($cast['key'] === $value);
		}

		if ($matches === true) {
			$cast['dotArray']->delete($cast['key']);
		}

		return $value;
	}//end unsetKeyWhenMatching()

	/**
	 * The `setNullIfValue` cast: null when the value matches the argument.
	 *
	 * @param mixed       $value    The value being cast.
	 * @param string|null $argument The cast argument.
	 *
	 * @return mixed Null on a match, otherwise the value.
	 */
	private function nullWhenMatching(mixed $value, ?string $argument): mixed {
		if ($this->matchesCastArgument(value: $value, argument: $argument) === true) {
			return null;
		}

		return $value;
	}//end nullWhenMatching()

	/**
	 * The `countValue:<key>` cast: the number of items under another key.
	 *
	 * @param mixed                $value The value to cast.
	 * @param array<string, mixed> $cast  The cast argument (the key to count) and the dot array.
	 *
	 * @return mixed The count, or the value when the key holds nothing countable.
	 */
	private function countCastValue(mixed $value, array $cast): mixed {
		$countKey = $cast['argument'];
		$dotArray = $cast['dotArray'];
		if (empty($countKey) === false && $dotArray->has($countKey) === true && is_countable($dotArray->get($countKey)) === true) {
			return count($dotArray->get($countKey));
		}

		return $value;
	}//end countCastValue()

	/**
	 * Whether a value matches the argument of `unsetIfValue` or `setNullIfValue`.
	 *
	 * The value equals the argument, or the argument is empty and the value is
	 * empty or an array whose leaves are all empty.
	 *
	 * @param mixed       $value    The value.
	 * @param string|null $argument The cast argument.
	 *
	 * @return bool True when the cast applies.
	 */
	private function matchesCastArgument(mixed $value, ?string $argument): bool {
		if ($argument !== null && $value === $argument) {
			return true;
		}

		return $argument === '' && $this->isEmptyCastValue(value: $value) === true;
	}//end matchesCastArgument()

	/**
	 * Whether a value is empty, or an array whose leaves are all empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an empty value.
	 */
	private function isEmptyCastValue(mixed $value): bool {
		return empty($value) === true || (is_array($value) === true && $this->areAllArrayKeysNull(array: $value) === true);
	}//end isEmptyCastValue()

	/**
	 * Checks if all keys in multi-dimensional array are null.
	 *
	 * @param array $array Array to check.
	 *
	 * @return bool True if array keys are null else false.
	 */
	private function areAllArrayKeysNull(array $array): bool {
		foreach ($array as $value) {
			if ($this->isEmptyLeaf(value: $value) === false) {
				return false;
			}
		}

		return true;
	}//end areAllArrayKeysNull()

	/**
	 * Whether a value is empty: an array when all its keys are, anything else by empty().
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for an empty value.
	 */
	private function isEmptyLeaf(mixed $value): bool {
		if (is_array($value) === true) {
			return $this->areAllArrayKeysNull(array: $value);
		}

		return empty($value);
	}//end isEmptyLeaf()

	/**
	 * Returns a compiled Twig template from the in-memory cache, compiling on first use.
	 *
	 * Avoids re-parsing the same Twig template string on repeated calls within a request.
	 * Templates are keyed by their SHA-256 hash for fast lookup.
	 *
	 * @param string $templateString The Twig template source string
	 *
	 * @return TemplateWrapper The compiled template ready for rendering
	 */
	private function getCachedTemplate(string $templateString): TemplateWrapper {
		$cacheKey = hash('sha256', $templateString);

		if (isset($this->templateCache[$cacheKey]) === false) {
			$this->templateCache[$cacheKey] = $this->twig()->createTemplate($templateString);
		}

		return $this->templateCache[$cacheKey];
	}//end getCachedTemplate()

	/**
	 * Converts a coordinate string to an array of coordinates.
	 *
	 * @param string $coordinates A string containing coordinates.
	 *
	 * @return array An array of coordinates; empty for a blank string.
	 *
	 * @spec exclude Pure coordinate-string parsing helper; no orchestration or persisted state.
	 */
	public function coordinateStringToArray(string $coordinates): array {
		if (trim($coordinates) === '') {
			return [];
		}

		// Pairs of space-separated values; an odd value out ends as a pair of one.
		$coordinateArray = array_chunk(explode(' ', $coordinates), 2);
		if (count($coordinateArray) === 1) {
			return $coordinateArray[0];
		}

		return $coordinateArray;
	}//end coordinateStringToArray()

	/**
	 * Retrieves a single mapping by its ID, with distributed caching.
	 *
	 * Checks the distributed cache (APCu/Redis) first. On cache miss, fetches from
	 * the database and stores the serialized entity for subsequent requests.
	 *
	 * @param string $mappingId The unique identifier of the mapping to retrieve
	 *
	 * @return Mapping The requested mapping entity
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If mapping is not found
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException If multiple mappings found
	 *
	 * @spec exclude Cache-wrapped read delegating to MappingMapper::find; read-through caching plumbing.
	 */
	public function getMapping(string $mappingId): Mapping {
		$mapping = $this->cachedMapping(mappingId: $mappingId);
		if ($mapping !== null) {
			return $mapping;
		}

		// Cache miss — fetch from database, then store for subsequent requests.
		$mapping = $this->mappingMapper->find($mappingId);
		$this->mappingCache?->set($mappingId, $mapping->jsonSerialize(), self::MAPPING_CACHE_TTL);

		return $mapping;
	}//end getMapping()

	/**
	 * The mapping from the distributed cache, or null when it is not there.
	 *
	 * @param string $mappingId The mapping's identifier.
	 *
	 * @return Mapping|null The cached mapping, hydrated with its id.
	 */
	private function cachedMapping(string $mappingId): ?Mapping {
		$cached = $this->mappingCache?->get($mappingId);
		if ($cached === null) {
			return null;
		}

		$mapping = new Mapping();
		$mapping->hydrate($cached);
		if (isset($cached['id']) === true) {
			$mapping->setId($cached['id']);
		}

		return $mapping;
	}//end cachedMapping()

	/**
	 * Retrieves all available mappings.
	 *
	 * @return Mapping[] An array containing all mapping entities
	 */
	public function getMappings(): array {
		return $this->mappingMapper->findAll();
	}//end getMappings()

	/**
	 * Collect Twig functions contributed by other apps.
	 *
	 * Best-effort by design. A contributing app that is absent, or a listener
	 * that throws, must not stop mappings from evaluating at all — the engine
	 * belongs to OpenRegister and has to work on an instance where no other app
	 * is installed. What it must NOT do is pretend a contributed function
	 * exists: an unregistered function fails loudly inside the mapping, which is
	 * the correct place for that failure to surface.
	 *
	 * @return array{functions: array<int, \Twig\TwigFunction>, names: array<int, string>}
	 *                                                                                     The contributed functions and the names to allowlist.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function contributedFunctions(): array {
		$event = $this->collectContributedFunctions();
		if ($event === null) {
			return ['functions' => [], 'names' => []];
		}

		$this->warnAboutFunctionClashes(event: $event);

		return [
			'functions' => $event->getFunctions(),
			'names' => $event->getAllowedNames(),
		];
	}//end contributedFunctions()

	/**
	 * Ask the other apps for their functions, or null when nobody can be asked or asking failed.
	 *
	 * A failure is logged as a warning and never stops mappings from evaluating.
	 *
	 * @return RegisterMappingFunctionsEvent|null The answered event, or null.
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function collectContributedFunctions(): ?RegisterMappingFunctionsEvent {
		if ($this->events === null) {
			return null;
		}

		try {
			return $this->dispatchContributedFunctions(events: $this->events);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[MappingService] Could not collect contributed Twig functions: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return null;
		}//end try
	}//end collectContributedFunctions()

	/**
	 * Log every function name that more than one owner registered; the first owner keeps it.
	 *
	 * @param RegisterMappingFunctionsEvent $event The answered event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-mapping/spec.md
	 */
	private function warnAboutFunctionClashes(RegisterMappingFunctionsEvent $event): void {
		foreach ($event->getClashes() as $name => $owners) {
			$this->logger->warning(
				message: sprintf(
					'[MappingService] Mapping function "%s" is registered by more than one owner (%s); the first, %s, is kept.',
					$name,
					implode(', ', $owners),
					$owners[0]
				),
				context: ['function' => $name, 'owners' => $owners]
			);
		}
	}//end warnAboutFunctionClashes()

	/**
	 * Ask other apps for their Twig functions.
	 *
	 * The event starts with OpenRegister's and Twig's own function names reserved,
	 * so a contributed function cannot replace one of them.
	 *
	 * @param IEventDispatcher $events The dispatcher the contributing apps listen on.
	 *
	 * @return RegisterMappingFunctionsEvent The event, holding the functions and any clashes.
	 */
	private function dispatchContributedFunctions(IEventDispatcher $events): RegisterMappingFunctionsEvent {
		$event = new RegisterMappingFunctionsEvent(
			reservedNames: array_merge(
				[MappingNativeValue::CAPTURE_FUNCTION],
				(new MappingTwigInstaller(mappingService: $this, mappingMapper: $this->mappingMapper))->functionNames()
			)
		);
		$events->dispatchTyped($event);

		return $event;
	}//end dispatchContributedFunctions()
}//end class
