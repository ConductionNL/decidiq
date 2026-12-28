<?php

/**
 * Decidiq Voting Behaviour Controller
 *
 * REST API endpoint for voting behaviour statistics.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\VotingBehaviourServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Contract\RegisterSlugResolverInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Thin controller for voting behaviour API endpoint.
 *
 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
 */
class VotingBehaviourController extends Controller {
	use TranslatesText;
	use HttpStatuses;
	use MemberVotingAccess;

	/**
	 * Constructor for VotingBehaviourController.
	 *
	 * @param IRequest $request The request object
	 * @param VotingBehaviourServiceInterface $behaviourService The voting behaviour service
	 * @param IUserSession $userSession The user session
	 * @param IGroupManager $groupManager The group manager
	 * @param ObjectServiceInterface $objectService OpenRegister object service for participant lookup
	 * @param RegisterSlugResolverInterface $slugResolver Which slug the decidiq register answers to on THIS
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *                         instance. Not nullable: the only fallback a null would
	 *                         leave is a literal, and both literals are wrong on half
	 *                         the estate.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	public function __construct(
		IRequest $request,
		private readonly VotingBehaviourServiceInterface $behaviourService,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly ObjectServiceInterface $objectService,
		private readonly RegisterSlugResolverInterface $slugResolver,
		protected readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Get voting behaviour statistics for a participant.
	 *
	 * Requires authentication. Current user may only access own stats unless they
	 * are an admin or a chair or secretary of the governance body asked for.
	 *
	 * @param string $participantId The participant UUID
	 * @param string $governanceBodyId The governance body UUID (required in query params)
	 *
	 * @return JSONResponse The statistics array or error
	 *
	 * @throws Throwable When OpenRegister fails for a reason other than an
	 *                    unknown id (those are translated to 404/400 below)
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	#[NoAdminRequired]
	public function getStats(string $participantId, string $governanceBodyId = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Unauthorized'], self::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->accessRefusal(participantId: $participantId, uid: $user->getUID());
		if ($refusal !== null) {
			return $refusal;
		}

		if ($governanceBodyId === '') {
			return new JSONResponse(['message' => 'governanceBodyId required'], self::STATUS_BAD_REQUEST);
		}

		return $this->statsResponse(participantId: $participantId, governanceBodyId: $governanceBodyId);
	}//end getStats()

	/**
	 * The participant's statistics in the body, or the 404/400 the service's errors map to.
	 *
	 * @param string $participantId    The participant.
	 * @param string $governanceBodyId The governance body.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-05-11-p2-motion-and-voting-core-t2/tasks.md#task-1
	 */
	private function statsResponse(string $participantId, string $governanceBodyId): JSONResponse {
		// The service reaches OpenRegister for rounds and votes, so the same
		// "unknown id throws" contract applies to the governance body. Translate
		// it to the status the caller is owed instead of letting it surface as
		// a 500; anything else still propagates.
		try {
			$stats = $this->behaviourService->getStats(
				participantId: $participantId,
				governanceBodyId: $governanceBodyId,
			);
		} catch (DoesNotExistException) {
			return $this->notFoundRefusal();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], self::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($stats);
	}//end statsResponse()

}//end class
