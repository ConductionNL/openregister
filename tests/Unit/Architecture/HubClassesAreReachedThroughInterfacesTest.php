<?php

/**
 * Callers reach the high fan-in classes through their interfaces.
 *
 * SIG's module coupling counts the files that depend on a module. The classes
 * below each had more than ten dependants; their callers now type against the
 * interface next to the class, so only construction, `instanceof`, static
 * access and the container binding name the class itself. This test keeps that
 * number at or below ten, the bound of SIG's lowest coupling band.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Notifications\NotificationsWiring;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemUserId;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionMatcherInterface;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\ConfigurationServiceInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Tests\Unit\Db\DbBindingMaps;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\SettingsServiceInterface;
use OCA\OpenRegister\Service\Task\TaskService;
use OCA\OpenRegister\Service\Task\TaskServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
final class HubClassesAreReachedThroughInterfacesTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Class => the interface its callers type against.
	 *
	 * @var array<class-string, class-string>
	 */
	private const HUBS = [
		AuditTrailMapper::class => AuditTrailMapperInterface::class,
		\OCA\OpenRegister\Service\Edepot\TransferListService::class => \OCA\OpenRegister\Service\Edepot\TransferListServiceInterface::class,
		\OCA\OpenRegister\Service\File\PublishedDigestService::class => \OCA\OpenRegister\Service\File\PublishedDigestInterface::class,
		\OCA\OpenRegister\AppHost\Service\AppHostSettingsService::class => \OCA\OpenRegister\AppHost\Service\AppHostSettingsServiceInterface::class,
		CalculationEvaluator::class => CalculationEvaluatorInterface::class,
		ConditionMatcher::class => ConditionMatcherInterface::class,
		ConfigurationService::class => ConfigurationServiceInterface::class,
		CredentialBrokerService::class => CredentialBrokerInterface::class,
		EntityRecognitionHandler::class => TextEntityDetectorInterface::class,
		EntityRelationMapper::class => EntityRelationMapperInterface::class,
		ExternalIntegrationRouter::class => ExternalIntegrationRouterInterface::class,
		FileMapper::class => FileMapperInterface::class,
		FlowRunMapper::class => FlowRunMapperInterface::class,
		FlowService::class => FlowServiceInterface::class,
		\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class => \OCA\OpenRegister\Service\Relation\RelationTypeResolverInterface::class,
		\OCA\OpenRegister\Service\File\FolderManagementHandler::class => \OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface::class,
		FlowRunService::class => FlowRunServiceInterface::class,
		\OCA\OpenRegister\Db\MagicMapper::class => \OCA\OpenRegister\Db\MagicMapperInterface::class,
		\OCA\OpenRegister\Service\Object\CacheHandler::class => \OCA\OpenRegister\Service\Object\CacheHandlerInterface::class,
		\OCA\OpenRegister\Service\Object\RenderObject::class => \OCA\OpenRegister\Service\Object\RenderObjectInterface::class,
		\OCA\OpenRegister\Service\Object\SaveObject::class => \OCA\OpenRegister\Service\Object\SaveObjectInterface::class,
		\OCA\OpenRegister\Service\Object\ValidateObject::class => \OCA\OpenRegister\Service\Object\ValidateObjectInterface::class,
		ObjectService::class => ObjectOperationsInterface::class,
		OrganisationMapper::class => OrganisationMapperInterface::class,
		OrganisationService::class => OrganisationServiceInterface::class,
		RegisterMapper::class => RegisterMapperInterface::class,
		RetentionService::class => RetentionServiceInterface::class,
		SchemaMapper::class => SchemaMapperInterface::class,
		SettingsService::class => SettingsServiceInterface::class,
		TaskMapper::class => TaskMapperInterface::class,
		TaskService::class => TaskServiceInterface::class,
		\OCA\OpenRegister\Service\LinkServiceRuntime::class => \OCA\OpenRegister\Service\LinkServiceRuntimeInterface::class,
		\OCA\OpenRegister\Files\Service\File\ObjectFileAccess::class => \OCA\OpenRegister\Files\Service\File\ObjectFileAccessInterface::class,
		TimelineVisibilityService::class => TimelineVisibilityServiceInterface::class,
		\OCA\OpenRegister\Service\Rules\NamedConditionLibrary::class => \OCA\OpenRegister\Service\Rules\NamedConditionLibraryInterface::class,
		\OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService::class => \OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarServiceInterface::class,
		\OCA\OpenRegister\Service\WebhookService::class => \OCA\OpenRegister\Service\WebhookServiceInterface::class,
		\OCA\OpenRegister\Files\Service\TextExtractionService::class => \OCA\OpenRegister\Files\Service\TextExtractionRunsInterface::class,
		\OCA\OpenRegister\Service\Flow\FlowTaskBridge::class => \OCA\OpenRegister\Service\Flow\FlowTaskNodeBridgeInterface::class,
		\OCA\OpenRegister\Service\PropertyRbacHandler::class => \OCA\OpenRegister\Service\PropertyRbacHandlerInterface::class,
		\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class => \OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface::class,
	];

	/**
	 * Each class implements its interface, and the container binds the interface to it.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsImplementedAndBound(): void {
		foreach (self::HUBS as $class => $interface) {
			$this->assertTrue(is_subclass_of($class, $interface), $class . ' implements ' . $interface);
			$bound = (ContractBindings::bindings() + IntegrationWiring::bindings() + CoreServiceBindings::BINDINGS + ComplianceServiceBindings::bindings() + ProcessesServiceBindings::bindings() + DbBindingMaps::all() + FilesRegistrar::bindings() + NotificationsWiring::bindings())[$interface] ?? null;
			$this->assertSame($class, $bound, $interface . ' is bound');
		}
	}//end testEveryInterfaceIsImplementedAndBound()

	/**
	 * At most ten files in lib/ name each class itself.
	 *
	 * @return void
	 */
	public function testAtMostTenFilesNameTheClassItself(): void {
		foreach (array_keys(self::HUBS) as $class) {
			$referrers = $this->filesNaming(class: $class);
			$this->assertLessThanOrEqual(
				10,
				count($referrers),
				$class . ' is named by ' . implode(', ', $referrers) . '; type the caller against the interface'
			);
		}
	}//end testAtMostTenFilesNameTheClassItself()

	/**
	 * OrganisationService is named only where it is bound and built.
	 *
	 * Callers resolve OrganisationServiceInterface, and the system identifier and its config key
	 * live on Kernel\Contracts\SystemUserId, so nobody reaches into the service for a constant.
	 *
	 * @return void
	 */
	public function testOrganisationServiceIsNamedOnlyWhereItIsWired(): void {
		$this->assertSame(
			expected: ['Service/CoreServiceBindings.php', 'Service/ServiceRegistrar.php'],
			actual: $this->filesNaming(class: OrganisationService::class),
			message: 'type the caller against OrganisationServiceInterface, or read the constant from SystemUserId'
		);
		$this->assertSame(expected: SystemUserId::CONFIG_KEY, actual: OrganisationService::CONFIG_SYSTEM_USER_ID);
		$this->assertSame(expected: SystemUserId::DEFAULT_ID, actual: OrganisationService::SYSTEM_USER_ID_DEFAULT);
	}//end testOrganisationServiceIsNamedOnlyWhereItIsWired()

	/**
	 * ObjectService reaches the renderer through RenderObjectInterface, which carries every call it makes.
	 *
	 * @return void
	 */
	public function testObjectServiceRendersThroughTheInterface(): void {
		$type = (new \ReflectionProperty(class: ObjectReadServices::class, property: 'renderHandler'))->getType();
		$this->assertSame(expected: RenderObjectInterface::class, actual: (string)$type);
		foreach (['render', 'renderEntity', 'getObjectsCache', 'renderRows'] as $method) {
			$this->assertTrue(
				condition: method_exists(object_or_class: RenderObjectInterface::class, method: $method),
				message: 'RenderObjectInterface declares ' . $method
			);
		}
	}//end testObjectServiceRendersThroughTheInterface()

	/**
	 * AuditTrailMapper is named only by the binding that wires it to its interface.
	 *
	 * Its callers type against AuditTrailMapperInterface (or a thinner Core audit role), so a
	 * change to the 4,800-line mapper reaches them only through that contract.
	 *
	 * @return void
	 */
	public function testAuditTrailMapperIsNamedOnlyByItsBinding(): void {
		$this->assertSame(
			expected: ['Db/ComplianceMapperBindings.php'],
			actual: $this->filesNaming(class: AuditTrailMapper::class),
			message: 'type the caller against AuditTrailMapperInterface, not the mapper itself'
		);
	}//end testAuditTrailMapperIsNamedOnlyByItsBinding()

	/**
	 * The lib/ files, other than the class and its interface, whose code names the class.
	 *
	 * An import, a fully qualified name, or the bare name in the class's own
	 * namespace counts; comments do not.
	 *
	 * @param string $class The fully qualified class name.
	 *
	 * @return array<int, string> Paths relative to lib/.
	 */
	private function filesNaming(string $class): array {
		$namespace = substr($class, 0, (int)strrpos($class, '\\'));
		$short     = substr($class, (int)strrpos($class, '\\') + 1);
		$found     = [];
		$files     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::LIB));
		foreach ($files as $file) {
			$path = (string)$file;
			if (str_ends_with($path, '.php') === false
				|| in_array(basename($path, '.php'), [$short, $short . 'Interface'], true) === true
			) {
				continue;
			}

			$code = (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string)file_get_contents($path));
			$sameNamespace = preg_match('/^namespace\s+' . preg_quote($namespace, '/') . ';/m', $code) === 1;
			$body = (string)preg_replace('/^namespace\s+[^;]+;/m', '', $code);
			$named = preg_match('/' . preg_quote($class, '/') . '(?![\w\\\\])/', $body) === 1
				|| ($sameNamespace === true && preg_match('/(?<![\w\\\\])' . $short . '(?!\w)/', $code) === 1);
			if ($named === true) {
				$found[] = substr($path, strlen(self::LIB) + 1);
			}
		}

		sort($found);
		return $found;
	}//end filesNaming()
}//end class
