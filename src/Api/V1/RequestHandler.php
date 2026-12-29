<?php declare(strict_types=1);

namespace FapiMember\Api\V1;

use FapiMember\Api\ApiError;
use FapiMember\Api\V2\Endpoints\MembershipsController;
use FapiMember\Container\Container;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Model\MemberLevel;
use FapiMember\Repository\LevelRepository;
use FapiMember\Repository\MembershipKeyRepository;
use FapiMember\Service\ApiService;
use WP_REST_Request;
use WP_REST_Response;

class RequestHandler
{
	private ApiService $apiService;
	private LevelRepository $levelRepository;
	private MembershipsController $membershipsController;

	public function __construct()
	{
		$this->apiService = Container::get(ApiService::class);
		$this->levelRepository = Container::get(LevelRepository::class);
		$this->membershipsController = Container::get(MembershipsController::class);
	}

	public function handleApiSections(WP_REST_Request $request): array
	{
		$sections = $this->levelRepository->getAllSections();
		$canManage = current_user_can(UserPermission::REQUIRED_CAPABILITY);
		$array = [];

		foreach ($sections as $section) {
			$array[] = $canManage ? $section->toArray() : [
				'id' => $section->getId(),
				'name' => $section->getName(),
				'levels' => array_map(
					static fn(MemberLevel $level): array => ['id' => $level->getId(), 'name' => $level->getName()],
					$section->getLevels(),
				),
			];
		}

		return $array;
	}

	public function handleApiSectionsSimple(WP_REST_Request $request): array
	{
		$params = $request->get_query_params();
		$limit = null;

		if (isset($params['limit']) && is_numeric($params['limit'])) {
			$limit = (int) $params['limit'];
		}

		$sections = $this->levelRepository->getAllSections();
		$simplifiedSections = [];

		$iterator = 0;

		foreach ($sections as $section) {
			if ($iterator === $limit) {
				break;
			}

			$iterator++;

			$simplifiedSections[] = [
				'id'   => $section->getId(),
				'name' => $section->getName(),
			];

			foreach ($section->getLevels() as $level) {
				$simplifiedSections[] = [
					'id'   => $level->getId(),
					'name' => $section->getName() . ' - ' . $level->getName(),
				];
			}
		}

		return $simplifiedSections;
	}

	public function handleApiCallback(WP_REST_Request $request): array|WP_REST_Response
	{
		try {
			$integration = $this->getIntegration($request);
			if ($integration === null) {
				throw new ApiError(['description' => 'Invalid membership key.'], 401);
			}

			$data = $this->getCallbackData($request);
			if (array_diff(array_keys($data), ['event_id', 'level', 'days', 'email', 'first_name', 'last_name', 'send_email']) !== []
				|| !is_string($data['event_id'] ?? null)
				|| !preg_match('/^[a-zA-Z0-9._:-]{1,160}$/D', $data['event_id'])
				|| !is_string($data['email'] ?? null)
				|| (isset($data['days']) && (is_bool($data['days']) || filter_var(
					$data['days'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]],
				) === false))
				|| (isset($data['send_email']) && !in_array($data['send_email'], [0, 1, '0', '1', 'true', 'false', true, false], true))
			) {
				throw new ApiError(['description' => 'Invalid membership data. Supply a stable event_id, email and level.']);
			}

			return $this->membershipsController->create($data, $integration);
		} catch (ApiError $error) {
			return $error->toResponse();
		}
	}

	public function hasValidToken(WP_REST_Request $request): bool
	{
		return $this->getIntegration($request) !== null;
	}

	private function getCallbackData(WP_REST_Request $request): array
	{
		if ($request->is_json_content_type()) {
			$data = $request->get_json_params() ?? [];
		} else {
			parse_str($request->get_body() ?? '', $data);
		}

		if (!is_array($data)) {
			throw new ApiError(['description' => 'Expected a membership object.']);
		}

		return $data + array_intersect_key($request->get_query_params(), ['level' => true, 'days' => true]);
	}

	private function getIntegration(WP_REST_Request $request): string|null
	{
		return MembershipKeyRepository::identify($request->get_header('X-FAPI-Member-Key') ?? '');
	}

	public function handleApiCheckConnectionCallback(WP_REST_Request $request): array
	{
		return ['success' => true];
	}

	public function handleApiUsernamesCallback(WP_REST_Request $request): string
	{
		$usernames = [];
		foreach ($this->apiService->getApiConnections() as $connection) {
			$usernames[] = [
				'label' => $connection->getApiUser(),
				'value' => $connection->getApiUser(),
			];
		}
		return wp_json_encode($usernames);
	}

	public function handleApiDiviFormsCallback(WP_REST_Request $request): array
	{
		$forms = ['' => ['label' => __('-- vyberte prodejní formulář --', 'fapi-member')]];
		$formsError = false;
		foreach ($this->apiService->getApiClients() as $client) {
			$connection = $client->getConnection();
			if ($connection === null || !$connection->getApiUser() || !$connection->getApiKey()) {
				continue;
			}
			$clientForms = $client->getForms();
			if (!is_array($clientForms)) {
				$formsError = true;
				continue;
			}
			foreach ($clientForms as $form) {
				$forms[$form['path']] = ['label' => $form['name'] . ' (' . $connection->getApiUser() . ')'];
			}
		}

		return ['forms' => (object) $forms, 'error' => $formsError];
	}

	public function handleApiListFormsCallback(WP_REST_Request $request): array
	{
		$user = $request->get_param('user');
		$forms = [];
		foreach ($this->apiService->getApiClients() as $apiClient) {
			if ($user !== 'all' && $apiClient->getConnection()->getApiUser() !== $user) {
				continue;
			}

			$clientForms = $apiClient->getForms();
			if (!is_array($clientForms)) {
				continue;
			}
			foreach ($clientForms as $form) {
				$forms[] = ['label' => $form['name'], 'value' => $form['path']];
			}
		}

		return $forms;
	}
}
