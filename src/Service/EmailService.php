<?php

namespace FapiMember\Service;

use FapiMember\Api\V2\ApiController;
use FapiMember\Container\Container;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Types\EmailType;
use FapiMember\Model\MemberLevel;
use FapiMember\Repository\EmailRepository;
use FapiMember\Utils\EmailHelper;

class EmailService
{
	private EmailRepository $emailRepository;
	private ApiController $apiController;

	public function __construct()
	{
		$this->emailRepository = Container::get(EmailRepository::class);
		$this->apiController = Container::get(ApiController::class);
	}

	public function sendEmail(string $email, string $type, int $levelId, array $props): bool
	{
		$emails = $this->emailRepository->getTemplatesForLevel($levelId, true);

		if (!isset($emails[$type])) {
			return false;
		}

		$subject = $emails[$type]['s'];
		$body = $emails[$type]['b'];
		$subject = EmailHelper::replaceShortcodes($subject, $props);
		$body = EmailHelper::replaceShortcodes($body, $props);

		return wp_mail($email, $subject, $body);
	}

	/**
	 * @param array<MemberLevel> $levels
	 * @return array<array<string|MemberLevel>>
	 */
	public function findEmailsToSend(
		array $levels,
		bool $wasUserCreated,
		bool $newToMembership,
	): array
	{
		$toSend = [];

		foreach ($levels as $level) {
			if ($wasUserCreated === true) {
				$toSend[] = [EmailType::AFTER_REGISTRATION, $level];

				return $toSend;
			}

			if ($newToMembership) {
				$toSend[] = [EmailType::AFTER_ADDING, $level];

				continue;
			}

			$toSend[] = [EmailType::AFTER_MEMBERSHIP_PROLONGED, $level];
		}

		return $toSend;
	}

	public function getEmailFromBodyWithValidToken(array $data): array
	{
		$token = get_option(OptionKey::TOKEN, null);

		if ($data['token'] !== $token) {
			$this->apiController->callbackError(
				array(
					'class' => self::class,
					'description' => 'Invalid token provided. Check token correctness.',
				)
			);
		}

		if (!isset($data['email'])) {
			$this->apiController->callbackError(
				array(
					'class' => self::class,
					'description' => 'Parameter email is missing.',
				)
			);
		}

		return array(
			'email' => $data['email'],
			'first_name' => isset($data['first_name']) ? $data['first_name'] : null,
			'last_name' => isset($data['last_name']) ? $data['last_name'] : null,
		);
	}

}
