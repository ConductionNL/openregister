<?php

/**
 * FlowController: the branches statement-level pcov found unexecuted (7 Dec 2026).
 *
 * A save whose session is gone answers 401 before the node-right check, a run
 * refusal maps to 401 without a session and 403 otherwise, and the incoming-webhook
 * secret a save issued is answered once, on that save only.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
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

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowController;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowStateMapper;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorizationInterface;
use OCA\OpenRegister\Service\Flow\FlowService;
use OCA\OpenRegister\Service\Flow\FlowVersionService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FlowControllerFactory;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\FlowController::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FlowRunRefused::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowDefinitions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FlowNodeTypes::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow\FlowJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowControllerSessionAndSecretsTest extends TestCase {

	private IRequest&MockObject $request;

	private FlowService&MockObject $flows;

	private FlowNodeRightsGuardInterface&MockObject $nodeRights;

	protected function setUp(): void {
		parent::setUp();
		$this->request    = $this->createMock(IRequest::class);
		$this->flows      = $this->createMock(FlowService::class);
		$this->nodeRights = $this->createMock(FlowNodeRightsGuardInterface::class);
	}//end setUp()

	/**
	 * The controller, for a caller who holds every flow verb.
	 *
	 * @param bool $signedIn Whether the access service still sees a user.
	 *
	 * @return FlowController
	 */
	private function controller(bool $signedIn=true): FlowController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('planner');

		$access = $this->createMock(FlowAccess::class);
		$access->method('currentUser')->willReturn($signedIn === true ? $user : null);
		$access->method('may')->willReturn(true);
		$access->method('callerIsAdmin')->willReturn(false);

		$preflight = $this->createMock(FlowNodePreflight::class);
		$preflight->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);

		return FlowControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(EventCatalogService::class),
			$this->createMock(FlowNodeRegistry::class),
			$this->createMock(FlowStateMapper::class),
			$preflight,
			$this->flows,
			$access,
			$this->createMock(FlowVersionService::class),
			$this->nodeRights
		);
	}//end controller()

	/**
	 * A stored flow as the service answers it.
	 *
	 * @return Flow
	 */
	private function storedFlow(): Flow {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('Intake');

		return $flow;
	}//end storedFlow()

	/**
	 * A create whose session is gone answers 401 and neither checks node rights nor saves.
	 *
	 * @return void
	 */
	public function testACreateWithoutASessionAnswers401AndSavesNothing(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Intake', 'nodes' => []]);
		$this->nodeRights->expects($this->never())->method('assertMayAuthor');
		$this->flows->expects($this->never())->method('save');

		$response = $this->controller(signedIn: false)->create();

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Not signed in.'], $response->getData());
	}//end testACreateWithoutASessionAnswers401AndSavesNothing()

	/**
	 * The webhook secret a save issued is in that save's answer.
	 *
	 * @return void
	 */
	public function testTheSaveThatIssuedAWebhookSecretAnswersIt(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Intake', 'nodes' => [['type' => 'openregister.webhook-trigger', 'id' => 'in']]]);
		$this->flows->method('save')->willReturn($this->storedFlow());
		$this->flows->expects($this->once())->method('issuedWebhookSecrets')->willReturn(['in' => 'whsec_7f3a']);

		$response = $this->controller()->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['in' => 'whsec_7f3a'], $response->getData()['webhookSecrets']);
	}//end testTheSaveThatIssuedAWebhookSecretAnswersIt()

	/**
	 * A save that issued no secret carries no webhookSecrets key at all.
	 *
	 * @return void
	 */
	public function testASaveWithoutANewSecretCarriesNoSecretsKey(): void {
		$this->request->method('getParams')->willReturn(['name' => 'Intake', 'nodes' => []]);
		$this->flows->method('save')->willReturn($this->storedFlow());
		$this->flows->method('issuedWebhookSecrets')->willReturn([]);

		$response = $this->controller()->create();

		$this->assertSame(201, $response->getStatus());
		$this->assertArrayNotHasKey('webhookSecrets', $response->getData());
	}//end testASaveWithoutANewSecretCarriesNoSecretsKey()

	/**
	 * A run refused for want of a session answers 401 with the verdict.
	 *
	 * @return void
	 */
	public function testARunRefusedWithoutASessionAnswers401(): void {
		$this->flows->method('run')->willThrowException(
			new FlowRunRefused(verdict: FlowRunAuthorizationInterface::NO_SESSION, message: 'Sign in to run this flow.')
		);

		$response = $this->controller()->run('flow-1');

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Sign in to run this flow.', 'verdict' => FlowRunAuthorizationInterface::NO_SESSION], $response->getData());
	}//end testARunRefusedWithoutASessionAnswers401()

	/**
	 * Any other run refusal answers 403 with its own verdict.
	 *
	 * @return void
	 */
	public function testARunRefusedForAnotherReasonAnswers403(): void {
		$this->flows->method('run')->willThrowException(
			new FlowRunRefused(verdict: 'no-owner', message: 'This flow has no owner to run as.')
		);

		$response = $this->controller()->run('flow-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('no-owner', $response->getData()['verdict']);
	}//end testARunRefusedForAnotherReasonAnswers403()
}//end class
