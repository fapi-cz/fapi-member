<?php

namespace FapiMember\Api\V2\Endpoints;

use DateTimeImmutable;
use FapiMember\Api\ApiError;
use FapiMember\Api\V2\ApiController;
use FapiMember\Container\Container;
use FapiMember\FapiMemberPlugin;
use FapiMember\Library\SmartEmailing\Types\BoolType;
use FapiMember\Library\SmartEmailing\Types\IntType;
use FapiMember\Library\SmartEmailing\Types\StringType;
use FapiMember\Model\Enums\Alert;
use FapiMember\Model\Enums\Format;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Types\RequestMethodType;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Model\Membership;
use FapiMember\Repository\LevelRepository;
use FapiMember\Repository\MembershipRepository;
use FapiMember\Repository\NotificationRepository;
use FapiMember\Repository\PageRepository;
use FapiMember\Service\ApiService;
use FapiMember\Service\EmailService;
use FapiMember\Service\LevelService;
use FapiMember\Service\MembershipService;
use FapiMember\Service\RedirectService;
use FapiMember\Service\UserService;
use FapiMember\Utils\DateTimeHelper;
use Redbit\SimpleShop\WpPlugin\Membership as SimpleShopMembership;
use Throwable;
use WP_REST_Request;

class MembershipsController
{
	private MembershipRepository $membershipRepository;
	private LevelRepository $levelRepository;
	private PageRepository $pageRepository;
	private MembershipService $membershipService;
	private RedirectService $redirectService;
	private EmailService $emailService;
	private UserService $userService;
	private LevelService $levelService;
	private ApiService $apiService;
	private ApiController $apiController;

	public function __construct()
	{
		$this->membershipRepository = Container::get(MembershipRepository::class);
		$this->levelRepository = Container::get(LevelRepository::class);
		$this->pageRepository = Container::get(PageRepository::class);
		$this->membershipService = Container::get(MembershipService::class);
		$this->redirectService = Container::get(RedirectService::class);
		$this->emailService = Container::get(EmailService::class);
		$this->userService = Container::get(UserService::class);
		$this->levelService = Container::get(LevelService::class);
		$this->apiController = Container::get(ApiController::class);
		$this->apiService = Container::get(ApiService::class);
	}

	public function list(): array
	{
		$membershipsByUsers = $this->membershipRepository->getAll();
		$membershipData = [];

		foreach ($membershipsByUsers as $membershipsByUser) {
			foreach ($membershipsByUser as $membership) {
				$membershipData[] = $membership->toArray();
			}
		}

		return $membershipData;
	}

	public function getAllForUser(WP_REST_Request $request): array
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::POST);
		$body = json_decode($request->get_body(), true);

		$userId = $this->apiController->extractParam($body, 'user_id', IntType::class);

		$memberships = $this->membershipRepository->getActiveByUserId($userId);

		$membershipData = [];

		foreach ($memberships as $membership) {
			$membershipData[] = $membership->toArray();
		}

		return $membershipData;
	}

	public function importSimpleShopMembership(WP_REST_Request $request): array
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::POST);
		if (!current_user_can(UserPermission::REQUIRED_CAPABILITY)) {
			$this->apiController->callbackError(['description' => 'Permission denied. Missing required capability.']);
		}

		$body = $request->get_json_params() ?? [];
		$groupId = $this->apiController->extractParam($body, 'group_id', IntType::class);
		$userId = $this->apiController->extractParam($body, 'user_id', IntType::class);
		$levelId = $this->apiController->extractParam($body, 'level_id', IntType::class);
		if (!$this->levelRepository->exists($levelId)) {
			$this->apiController->callbackError(['description' => 'The target level does not exist.']);
		}

		if (!class_exists(SimpleShopMembership::class) || !get_userdata($userId)
			|| get_post_type($groupId) !== 'ssc_group' || get_post_status($groupId) !== 'publish'
		) {
			return ['status' => 'source_missing'];
		}

		$source = (new SimpleShopMembership($userId))->groups[$groupId] ?? null;
		if ($source === null) {
			return ['status' => 'source_missing'];
		}

		$start = $source['subscription_date'] ?? null;
		$end = $source['valid_to'] ?? null;
		$registered = $this->parseSimpleShopDate($start, Format::DATE_TIME_BASIC)
			?? $this->parseSimpleShopDate($start, Format::DATE);
		$unlimited = $end === null || $end === '';
		$until = $unlimited ? null : $this->parseSimpleShopDate($end, Format::DATE)?->setTime(23, 59, 59);
		if ($registered === null || (!$unlimited && ($until === null || $until < $registered))) {
			return ['status' => 'invalid_dates'];
		}

		if ($until !== null && $until < current_datetime()) {
			return ['status' => 'expired'];
		}

		$existing = $this->membershipRepository->getOneByUserIdAndLevelId($userId, $levelId);
		if ($existing !== null) {
			$sameDates = $existing->getRegistered()?->format(Format::DATE_TIME) === $registered->format(Format::DATE_TIME)
				&& $existing->getUntil()?->format(Format::DATE_TIME) === $until?->format(Format::DATE_TIME)
				&& $existing->isUnlimited() === $unlimited;

			return ['status' => $sameDates ? 'existing' : 'conflict'];
		}

		$this->membershipService->saveOne(new Membership([
			'user_id' => $userId,
			'level_id' => $levelId,
			'registered' => $registered,
			'until' => $until,
			'is_unlimited' => $unlimited,
		]));
		$this->membershipService->fixMemberships($userId);

		return ['status' => 'created'];
	}

	private function parseSimpleShopDate(mixed $value, string $format): DateTimeImmutable|null
	{
		if (!is_string($value) || str_contains($value, "\0")) {
			return null;
		}

		$date = DateTimeHelper::createOrNull($value, '!' . $format);

		return $date?->format($format) === $value ? $date : null;
	}

	public function updateAllForUser(WP_REST_Request $request): array
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::POST);
		$body = json_decode($request->get_body(), true);

		$userId = $this->apiController->extractParam($body, 'user_id', IntType::class);

		if (isset($body['memberships']) && is_array($body['memberships'])) {
			$membershipsData = $body['memberships'];
		} else {
			$this->apiController->invalidParameterError('memberships');
		}

		$memberships = [];

		foreach ($membershipsData as $membershipData) {
			$membershipData['user_id'] = $userId;
			$memberships[] = new Membership($membershipData);
		}

		try {
			$this->membershipService->saveAll($userId, $memberships);
		} catch (Throwable) {
			$this->apiController->callbackError([
				'class'=> self::class,
				'description' => "Failed to save memberships.",
			]);
		}

		$savedMemberships = $this->membershipService->getActiveByUserIdAndUpdate($userId);

		foreach ($savedMemberships as $savedMembership) {
			foreach ($memberships as $membership) {
				if (
					$membership->getLevelId() === $savedMembership->getLevelId()
				) {
					if ($membership->getRegistered()->format(Format::DATE_TIME) !== $savedMembership->getRegistered()->format(Format::DATE_TIME)) {
						return $this->apiController->callbackResponse([], Alert::MEMBERSHIP_REGISTERED_EXTENDED);
					}

					if ($membership->getUntil()?->format(Format::DATE_TIME) !== $savedMembership->getUntil()?->format(Format::DATE_TIME)) {
						return $this->apiController->callbackResponse([], Alert::MEMBERSHIP_UNTIL_EXTENDED);
					}
				}
			}
		}

		return $this->apiController->callbackSettingsSaved();
	}

	public function createMultiple(WP_REST_Request $request): void
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::POST);
		$rows = json_decode($request->get_body(), true);

		foreach ($rows as $row) {
			if (isset($row['email']) && $row['email'] !== null && $row['email'] !== '') {
				$this->create($row);
			}
		}
	}

	public function create(array $body): array
	{
		if (!isset($body['level']) || $body['level'] === []) {
			$this->apiController->callbackError([
				'class'=> self::class,
				'description' => 'Level parameter missing in get params.',
			], Alert::IMPORT_FAILED);
		}

		$levelIds = [];
		foreach ((array) $body['level'] as $level) {
			$levelId = is_int($level) || is_string($level)
				? filter_var($level, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
				: false;
			if ($levelId === false) {
				$this->apiController->invalidParameterError('level');
			}
			$levelIds[] = $levelId;
		}

		$token = $this->apiController->extractParamOrNull($body, 'token', StringType::class);
		$voucher = $this->apiController->extractParamOrNull($body, 'voucher', IntType::class);
		$id = $this->apiController->extractParamOrNull($body, 'id', IntType::class);

		$debug = $this->apiController->extractParamOrNull($body, 'debug', BoolType::class);
		$sendEmail = $this->apiController->extractParamOrNull($body, 'send_email', BoolType::class);
		$days = $this->apiController->extractParamOrNull($body, 'days', IntType::class);

		$registeredValue = $this->apiController->extractParamOrNull($body, 'registered', StringType::class);
		$registered = DateTimeHelper::createOrNull($registeredValue, Format::DATE_TIME_BASIC)
			?? DateTimeHelper::createOrNull($registeredValue, Format::DATE);

		$until = DateTimeHelper::createOrNull(
			$this->apiController->extractParamOrNull($body, 'until', StringType::class),
			Format::DATE,
		)?->setTime(23, 59, 59);

		try {
			foreach ($levelIds as $levelId) {
				$level = $this->levelRepository->getLevelById($levelId);

				if ($level === null) {
					$this->apiController->callbackError([
						'class' => self::class,
						'description' => sprintf(
							'Section or level with ID %s, does not exist.',
							$levelId,
						),
					], Alert::IMPORT_LEVEL_ID_DOESNT_EXIST);
				}
			}

			if ($voucher !== null || $id !== null) {
				$client = $this->apiService->getNotificationClient($body);
				if ($client === null) {
					$this->apiController->callbackError(['description' => 'Invalid membership notification.']);
				}

				if ($voucher !== null) {
					$userData = $this->emailService->getEmailFromValidVoucher($body, $client);
				} else {
					$invoice = $client->getInvoice($id);
					$userData = $this->emailService->getEmailFromInvoice($body, $invoice);
				}
			} elseif ($token !== null) {
				$userData = $this->emailService->getEmailFromBodyWithValidToken($body);
			} else {
				$this->apiController->callbackError([
					'class' => self::class,
					'description' => 'Invalid notification received. Missing voucher, id or token.',
				], Alert::MISSING_EMAIL);
			}

			if (!is_email($userData['email'])) {
				$this->apiController->callbackError([
					'class' => self::class,
					'description' => 'Invalid email provided. Email given: ' . $userData['email'],
				], Alert::INVALID_EMAIL);
			}

			$membershipDays = $days;
			if ($id !== null && $days !== null && isset($invoice['partial_parent'])) {
				$repayments = $client->getAllRepaymentInvoices((int) $invoice['partial_parent']);
				$numbers = array_column($repayments['invoices'] ?? [], 'repayment_number');
				if ($numbers === [] || (int) max($numbers) < 1) {
					$this->apiController->callbackError(['description' => 'Error getting invoice installments.']);
				}

				$highestRepayment = (int) max($numbers);
				$membershipDays = intdiv($days, $highestRepayment);
				if ((int) ($invoice['repayment_number'] ?? 1) === 1) {
					$membershipDays += $days % $highestRepayment;
				}
			}

			$claim = null;
			if ($id !== null || $voucher !== null) {
				$claim = NotificationRepository::claim($id, $voucher, $levelIds, $days);
				if ($claim === null) {
					$this->apiController->callbackError(['description' => 'Could not reserve this membership notification.']);
				}
			}

			$props = [];
			try {
				$user = $this->userService->getOrCreateUser($userData, $props);
			} finally {
				if ($claim !== null && !isset($user)) {
					NotificationRepository::release($claim);
				}
			}

			if ($user === null) {
				$this->apiController->callbackError([
						'class' => self::class,
						'description' => 'Failed to create user.',
				], Alert::IMPORT_FAILED);
			}

			foreach ($levelIds as $levelId) {
				if ($registered === null) {
					$props = $this->membershipService->createOrProlongMembershipByDays(
						$user->getId(),
						$levelId,
						$membershipDays,
					) + $props;
				} else {
					$props = $this->membershipService->createOrUpdateMembership(
						$user->getId(),
						$levelId,
						$registered,
						$until,
					) + $props;
				}
			}

			$wasUserCreatedNow = isset($props['new_user']) && $props['new_user'] === true;
			$newToMembership = $props['oldMembership'] === null;
			$levels = $this->levelRepository->getLevelsByIds($levelIds);

			if ($sendEmail === true || $sendEmail === null) {
				$emailsToSend = $this->emailService->findEmailsToSend($levels, $wasUserCreatedNow, $newToMembership);

				foreach ($emailsToSend as $emailToSend) {
					[$type, $level] = $emailToSend;

					$this->emailService->sendEmail($user->getEmail(), $type, $level->getId(), $props);
				}
			}

		} catch (ApiError $error) {
			throw $error;
		} catch (Throwable $exception) {
			$actualToken = get_option(OptionKey::TOKEN, null);

			$showDetails = $token !== null && $token !== '' && $actualToken === $token
				&& $debug === true && wp_get_environment_type() === 'local';

			$this->apiController->callbackError([
				'class' => self::class,
				'description' => $showDetails ? $exception->getMessage() : 'An internal error occurred.',
			]);
		}

		return $this->apiController->callbackSuccess([
			FapiMemberPlugin::FAPI_MEMBER_PLUGIN_VERSION_KEY => FAPI_MEMBER_PLUGIN_VERSION,
		]);
	}

	public function unlockLevelForLoggedInUser(WP_REST_Request $request): void
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::GET);
		$params = $request->get_params();

		$levelId = $this->apiController->extractParamOrNull($params, 'level_id', IntType::class);
		$pageId = $this->apiController->extractParamOrNull($params, 'page_id', IntType::class);

		if ($levelId === null) {
			$this->redirectService->redirectToHomePage();
		}

		$userId = get_current_user_id();

		if ($userId <= 0) {
			$this->redirectService->redirectToNoAccessPage($levelId);
		}

		$level = $this->levelRepository->getLevelById($levelId);

		if ($level === null || !$this->levelRepository->isButtonUnlock($levelId)) {
			$this->redirectService->redirectToNoAccessPage($levelId);
		}

		$memberships = $this->membershipRepository->getActiveByUserId($userId, true);
		$parentMembership = null;

		foreach ($memberships as $membership) {
			if ($membership->getLevelId() === $level->getParentId()) {
				$parentMembership = $membership;
				break;
			}
		}

		if ($parentMembership === null) {
			$this->redirectService->redirectToNoAccessPage($levelId);
		}

		$this->membershipService->saveOne(new Membership([
			'level_id' => $levelId,
			'user_id' => $userId,
			'registered' => DateTimeHelper::getNow()->format(Format::DATE_TIME),
			'until' => $parentMembership->getUntil()?->format(Format::DATE_TIME),
			'is_unlimited' => $parentMembership->isUnlimited(),
		]));

		if ($pageId === null) {
			$pageId = $level->getAfterLoginPageId()
				?? $this->pageRepository->getCommonDashboardPageId();
		}

		if (wp_safe_redirect($pageId === null ? home_url() : home_url() . '/?page_id=' . $pageId)) {
			exit;
		}
	}

	public function getUnlockDate(WP_REST_Request $request): string|null
	{
		$this->apiController->checkRequestMethod($request, RequestMethodType::POST);
		$body = json_decode($request->get_body(), true);
		$userId = get_current_user_id();
		$levelId = $this->apiController->extractParam($body, 'level_id', IntType::class);
		$registrationDate = $this->apiController->extractParamOrNull($body, 'registration_date', StringType::class);
		$registrationDate = DateTimeHelper::createOrNull($registrationDate, Format::DATE);

		try {
			return $this->membershipService
				->getUnlockDate($levelId, $userId, $registrationDate)?->format(Format::DATE_TIME);
		} catch (Throwable) {
			$this->apiController->callbackError([
				'class'=> self::class,
				'description' => "Failed to get unlock date",
			]);
		}
	}

}
