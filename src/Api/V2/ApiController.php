<?php declare(strict_types=1);

namespace FapiMember\Api\V2;

use FapiMember\Api\ApiError;
use FapiMember\FapiMemberPlugin;
use FapiMember\LegacyStorage;
use FapiMember\Library\SmartEmailing\Types\Arrays;
use FapiMember\Library\SmartEmailing\Types\IntType;
use FapiMember\Model\Enums\Alert;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Types\RequestMethodType;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Utils\AlertProvider;
use Throwable;
use WP_REST_Request;

class ApiController
{
	public function handleRequest(WP_REST_Request $request): mixed
	{
		try {
			return $this->dispatch($request);
		} catch (ApiError $error) {
			return $error->toResponse();
		}
	}

	private function getNormalizedRoute(WP_REST_Request $request): string
	{
		return rtrim($request->get_route(), '/');
	}

	private function dispatch(WP_REST_Request $request): mixed
	{
		$params = $request->get_query_params();
		$controllerName = substr($this->getNormalizedRoute($request), strlen('/fapi/v2/'));
		$route = 'FapiMember\\Api\\V2\\Endpoints\\' . ucfirst($controllerName) . 'Controller';

		if (isset($params['action'])) {
			$action = $params['action'];
		} elseif (isset($params['id'])) {
			$action = 'get';
		} else {
			$action = 'list';
		}

		if (!is_string($action)) {
			$this->invalidParameterError('action');
		}
		$actionFunction = 'handle' . ucfirst($action);

		try {
			$controller = new $route();
		} catch (Throwable) {
			$this->callbackError([
				'class'=> self::class,
				'description' => "Specified endpoint doesn't exist.",
			]);
		}

		if (!is_callable([$controller, $action])) {
			$this->callbackError([
				'class'=> $controller::class,
				'description' => "Specified action doesn't exist. Action: " . $action,
			]);
		}

		if (is_callable([$this, $actionFunction])) {
			return $this->$actionFunction($request, $controller, $action);
		}

		return $controller->$action($request);
	}

	private function handleList(WP_REST_Request $request, mixed $controller, string $action): mixed
	{
		if ($request->get_method() !== RequestMethodType::GET) {
			$this->wrongMethodError(RequestMethodType::GET);
		}

		return $controller->$action();
	}


	private function handleGet(WP_REST_Request $request, mixed $controller, string $action): mixed
	{
		if ($request->get_method() !== RequestMethodType::GET) {
			$this->wrongMethodError(RequestMethodType::GET);
		}

		$params = $request->get_params();

		if (!isset($params['id'])) {
			$this->missingParameterError('id');
		}

		try {
			$id = IntType::extract($params, 'id');
		} catch (Throwable) {
			$this->invalidParameterError('id');
		}

		return $controller->$action($id);
	}

	private function handleDelete(WP_REST_Request $request, mixed $controller, string $action): array
	{
		if ($request->get_method() !== RequestMethodType::POST) {
			$this->wrongMethodError(RequestMethodType::POST);
		}

		$body = json_decode($request->get_body(), true);

		$id = $this->extractParam($body, 'id', IntType::class);

		return $controller->$action($id);
	}

	private function handleCreate(WP_REST_Request $request, mixed $controller, string $action): bool|array
	{
		if ($request->get_method() !== RequestMethodType::POST) {
			$this->wrongMethodError(RequestMethodType::POST);
		}

		$body = json_decode($request->get_body(), true);

		return $controller->$action($body);
	}

	private function handleUpdate(WP_REST_Request $request, mixed $controller, string $action): array
	{
		if ($request->get_method() !== RequestMethodType::POST) {
			$this->wrongMethodError(RequestMethodType::POST);
		}

		$body = json_decode($request->get_body(), true);

		$id = $this->extractParam($body, 'id', IntType::class);
		$data = $this->extractParam($body, 'data', Arrays::class);

		return $controller->$action($id, $data);
	}


	public function extractParam(array $array, string $key, string $type): mixed
	{
		if (!isset($array[$key])) {
			$this->missingParameterError($key);
		}


		$param = $this->extractParamOrNull($array, $key, $type);

		if ($param === null) {
			$this->invalidParameterError($key);

		} else {
			return $param;
		}
	}

	public function extractParamOrNull(array $array, string $key, string $type): mixed
	{
		if (!isset($array[$key])) {
			return null;
		}

		try {
			return $type::extractOrNull($array, $key);
		} catch (Throwable) {
			return null;
		}
	}

	public function callbackSettingsSaved(array $data = []): array
	{
		return $this->callbackResponse($data, Alert::SETTINGS_SAVED);
	}

	public function callbackError(array $data, string $alert = Alert::INTERNAL_ERROR): never
	{
		$data[FapiMemberPlugin::FAPI_MEMBER_PLUGIN_VERSION_KEY ] = FAPI_MEMBER_PLUGIN_VERSION;
		$data['alert'] = AlertProvider::getError($alert);

		$error = new ApiError($data);
		throw $error;
	}

	public function callbackSuccess(array $data = []): array
	{
		return ['success' => true, 'data' => $data];
	}

	public function callbackResponse(array $data, string $alert): array
	{
		$data[FapiMemberPlugin::FAPI_MEMBER_PLUGIN_VERSION_KEY ] = FAPI_MEMBER_PLUGIN_VERSION;
		$data['alert'] = AlertProvider::getError($alert);

		return $this->callbackSuccess($data);
	}


	public function wrongMethodError(string $method): never
	{
		$this->callbackError([
			'class'=> ApiController::class,
			'description' => "wrong request method. Expecting: " . $method,
		]);
	}

	public function missingParameterError(string $parameter): never
	{
		$this->callbackError([
			'class'=> self::class,
			'description' => "Missing parameter '" . $parameter . "'",
		]);
	}

	public function invalidParameterError(string $parameter): never
	{
		$this->callbackError([
			'class'=> self::class,
			'description' => "Invalid parameter '" . $parameter . "'",
		]);
	}

	public function checkOptionsAvailable(): void
	{
		if (!LegacyStorage::optionsAvailable()) {
			$this->callbackError([
				'class' => self::class,
				'description' => 'Plugin settings could not be loaded. Please retry.',
			]);
		}
	}

	public function checkRequestMethod(\WP_REST_Request $request, string $method): void
	{
		if ($request->get_method() !== $method) {
			$this->wrongMethodError($method);
		}
	}

	public function canAccess(WP_REST_Request $request): bool
	{
		$params = $request->get_query_params();
		$nonce = $request->get_header('X-WP-Nonce');
		if (strtolower($this->getNormalizedRoute($request)) === '/fapi/v2/membershipkeys') {
			return current_user_can(UserPermission::REQUIRED_CAPABILITY)
				&& is_string($nonce) && wp_verify_nonce($nonce, 'wp_rest') !== false;
		}

		if ($this->getNormalizedRoute($request) === '/fapi/v2/memberships'
			&& ($params['action'] ?? null) === 'unlockLevelForLoggedInUser'
		) {
			$nonce ??= $params['_wpnonce'] ?? null;
			return $request->get_method() === RequestMethodType::GET && is_user_logged_in()
				&& is_string($nonce) && wp_verify_nonce($nonce, 'wp_rest') !== false;
		}

		$body = json_decode($request->get_body() ?? '', true);
		if (is_array($body) && isset($body['token'])) {
			$token = get_option(OptionKey::TOKEN, '');
			return is_string($token) && $token !== '' && is_string($body['token']) && hash_equals($token, $body['token']);
		}

		return current_user_can(UserPermission::REQUIRED_CAPABILITY)
			&& is_string($nonce) && wp_verify_nonce($nonce, 'wp_rest') !== false;
	}

}
