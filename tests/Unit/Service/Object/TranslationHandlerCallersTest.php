<?php

declare(strict_types=1);

/**
 * TranslationHandler callers depend on its interface
 *
 * The render, save, aggregation, GraphQL and status classes reach the
 * translation handler through TranslationHandlerInterface, so the concrete
 * class is named only by its container binding (openregister#16979). This
 * test pins that: it fails when a caller is typed against the concrete class
 * again, or when the interface stops declaring a method those callers use.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\TranslatableGroupKeyProjection;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolverShaping;
use OCA\OpenRegister\Service\Object\RenderTranslations;
use OCA\OpenRegister\Service\Object\SaveObject\OutdatedTranslations;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
use OCA\OpenRegister\Service\TranslationStatusService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Every caller of the translation handler types its interface.
 */
#[CoversNothing]
class TranslationHandlerCallersTest extends TestCase {

	/**
	 * The callers and the constructor parameter that holds the handler.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function callers(): array {
		return [
			'render translations'      => [RenderTranslations::class, 'translationHandler'],
			'outdated translations'    => [OutdatedTranslations::class, 'translations'],
			'save value handlers'      => [SaveObjectValueHandlers::class, 'translationHandler'],
			'translation status'       => [TranslationStatusService::class, 'translationHandler'],
			'aggregation presentation' => [AggregationPresentation::class, 'translationHandler'],
			'group key projection'     => [TranslatableGroupKeyProjection::class, 'translations'],
			'graphql shaping'          => [GraphQLResolverShaping::class, 'translationHandler'],
		];
	}//end callers()

	/**
	 * The constructor parameter is typed against the interface, not the class.
	 *
	 * @param class-string $caller    The class that uses the handler.
	 * @param string       $parameter The constructor parameter holding it.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testCallerTypesTheInterface(string $caller, string $parameter): void {
		$constructor = (new ReflectionClass($caller))->getConstructor();
		$this->assertNotNull($constructor, $caller.' has no constructor.');

		$found = null;
		foreach ($constructor->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$found = $candidate;
			}
		}

		$this->assertNotNull($found, $caller.' has no constructor parameter $'.$parameter.'.');
		$type = $found->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(TranslationHandlerInterface::class, $type->getName());
	}//end testCallerTypesTheInterface()

	/**
	 * The interface declares every method the callers invoke, and the class implements it.
	 *
	 * @return void
	 */
	public function testInterfaceDeclaresWhatCallersUse(): void {
		$interface = new ReflectionClass(TranslationHandlerInterface::class);
		foreach (['getTranslatableProperties', 'resolveTranslationsForRender', 'translatedName', 'normalizeTranslationsForSave'] as $method) {
			$this->assertTrue($interface->hasMethod($method), 'The interface lacks '.$method.'().');
		}

		$this->assertTrue(is_subclass_of(TranslationHandler::class, TranslationHandlerInterface::class));
	}//end testInterfaceDeclaresWhatCallersUse()
}//end class
