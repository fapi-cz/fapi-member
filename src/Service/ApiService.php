<?php declare(strict_types=1);

namespace FapiMember\Service;

use FapiMember\FapiMemberPlugin;
use FapiMember\Model\ApiConnection;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Utils\ApiClient;
use WP_Error;
use const FAPI_MEMBER_PLUGIN_VERSION;

class ApiService
{
	/** @return array<ApiClient> */
	public function getApiClients(): array
	{
		$credentials = json_decode(get_option(OptionKey::API_CREDENTIALS, ''), true);
		if (!is_array($credentials)) {
			return [];
		}

		$fapiConnections = [];

		foreach ($credentials as $credential) {
			$fapiConnections[] = new ApiClient(
				new ApiConnection($credential['username'], $credential['token'])
			);
		}

		return $fapiConnections;
	}

	/** @return array<ApiConnection> */
	public function getApiConnections(): array
	{
		$clients = $this->getApiClients();
		$connections = [];

		foreach ($clients as $client) {
			$connections[] = $client->getConnection();
		}

		return $connections;
	}

	public function removeCredentials(string $token): void
	{
		$credentials = json_decode(get_option(OptionKey::API_CREDENTIALS)) ?? [];

		foreach ($credentials as $user => $credential) {
			if  ($credential->token === $token) {
				unset( $credentials[$user]);
			}
		}

		if (empty($credentials)) {
			update_option(OptionKey::API_CREDENTIALS, '');
		} else {
			update_option(OptionKey::API_CREDENTIALS, json_encode(array_values($credentials)));
		}

		$credentialsOk = $this->checkCredentials();
		update_option(OptionKey::API_CHECKED, $credentialsOk);
	}

	public function getNotificationClient(array $data): ApiClient|null
	{
		$positive = ['options' => ['min_range' => 1]];
		if (isset($data['voucher']) === isset($data['id'])
			|| filter_var($data['voucher'] ?? $data['id'], FILTER_VALIDATE_INT, $positive) === false
			|| !is_string($data['security'] ?? null) || $data['security'] === ''
			|| !is_string($data['member_signatures'] ?? null)
			|| filter_var($data['time'] ?? null, FILTER_VALIDATE_INT, $positive) === false
			|| abs(current_datetime()->getTimestamp() - (int) $data['time']) > 5 * MINUTE_IN_SECONDS
			|| !is_array($data['level'] ?? null) || $data['level'] === []
			|| (isset($data['days']) && filter_var($data['days'], FILTER_VALIDATE_INT, $positive) === false)
			|| (isset($data['send_email']) && !in_array($data['send_email'], ['0', '1'], true))
			|| array_diff(array_keys($data), ['id', 'voucher', 'time', 'security', 'member_signatures', 'level', 'days', 'send_email']) !== []
		) {
			return null;
		}

		foreach ($data['level'] as $levelId) {
			if (filter_var($levelId, FILTER_VALIDATE_INT, $positive) === false) {
				return null;
			}
		}

		$signatures = explode(',', $data['member_signatures']);
		unset($data['member_signatures']);
		ksort($data);
		$message = "fapi-member-v1\n" . untrailingslashit(get_site_url()) . "\n" . http_build_query($data, '', '&');

		foreach ($this->getApiClients() as $client) {
			$key = $client->getConnection()?->getApiKey();
			if ($key === null || $key === '') {
				continue;
			}

			$expected = hash_hmac('sha256', $message, $key);
			foreach ($signatures as $signature) {
				if (hash_equals($expected, $signature)) {
					return $client;
				}
			}
		}

		return null;
	}

	public function checkCredentials(): bool
	{
		$credentialsOk = true;
		$clients = $this->getApiClients();

		if (count($clients) === 0) {
			return false;
		}

		foreach ($clients as $client) {
			$credentialsOk = $credentialsOk && $client->checkCredentials();
		}

		return $credentialsOk;
	}

	public function checkLicence(): bool
	{
		$clients = $this->getApiClients();
		$licenceActive = false;

		if (count($clients) === 0) {
			return false;
		}

		foreach ($clients as $client) {
			$licenceData = $client->getLicenceData();

			if (isset($licenceData['active']) && $licenceData['active'] === true) {
				$licenceActive = true;
			}
		}

		return $licenceActive;
	}

	public function getCredentialsStatuses(): array
	{
		$clients = $this->getApiClients();

		if (count($clients) === 0) {
			return [];
		}

		$statuses = [];

		foreach ($clients as $client) {
			$statuses[$client->getConnection()->getApiKey()] = $client->checkCredentials();
		}

		return $statuses;
	}

	public function getApiToken(): string
	{
		return get_option(OptionKey::TOKEN, '');
	}

	public function createConnection($webUrl, ApiClient $apiClient): ApiConnection|null
	{
		$response = wp_remote_request(
			sprintf( '%sconnections', $apiClient->getApiUrl()),
			array(
				'method'             => 'POST',
				'headers'            => $apiClient->getHeaders(),
				'timeout'            => 30,
				'connection_timeout' => 30,
				'body'               => json_encode(
					array(
						'application' => 'fapi-member',
						'credentials' => array(
							'web_url' => $webUrl,
						),
					)
				),
			)
		);

		if ($response instanceof WP_Error || $response['response']['code'] !== 201) {
			$apiClient->setLastError($apiClient->findErrorMessage($response));

			return null;
		}

		$credential = json_decode($response['body'], true );

		return new ApiConnection($credential['username'], $credential['token']);
	}

	public function areApiCredentialsSet() {
		return get_option(OptionKey::API_CHECKED, false);
	}

	/** @deprecated  */ //used only in API V1
	public function callbackError(array $data): never
	{
		wp_send_json_error(
			array(
				$data,
				FapiMemberPlugin::FAPI_MEMBER_PLUGIN_VERSION_KEY => FAPI_MEMBER_PLUGIN_VERSION,
			),
			400
		);

		die;
	}

}
