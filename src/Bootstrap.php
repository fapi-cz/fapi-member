<?php declare(strict_types = 1);

namespace FapiMember;

use FapiMember\Api\V1\RequestHandler;
use FapiMember\Api\V2\ApiController;
use FapiMember\Container\Container;
use FapiMember\Divi\FapiMemberDivi;
use FapiMember\Divi5\FapiMemberDivi5;
use FapiMember\Mioweb\FapiMemberMioweb;
use FapiMember\Model\Enums\Keys\OptionKey;
use FapiMember\Model\Enums\Keys\ScheduleKey;
use FapiMember\Model\Enums\Types\MembershipChangeType;
use FapiMember\Model\Enums\Types\RequestMethodType;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Model\User;
use FapiMember\Repository\MemberActivityRepository;
use FapiMember\Repository\MembershipChangeRepository;
use FapiMember\Repository\MembershipRepository;
use FapiMember\Repository\NotificationRepository;
use FapiMember\Service\ApiService;
use FapiMember\Service\ElementService;
use FapiMember\Service\RedirectService;
use FapiMember\Service\StatisticsService;
use FapiMember\Utils\DisplayHelper;
use FapiMember\Utils\PostTypeHelper;
use FapiMember\Utils\Random;
use FapiMember\Utils\ShortcodeSubstitutor;

final class Bootstrap
{

	private FapiMemberPlugin $fapiMemberPlugin;

	private FapiMemberDivi $fapiMemberDivi;

	private FapiMemberMioweb $fapiMemberMioweb;

	private ApiService $apiService;

	private ElementService $elementService;

	private RedirectService $redirectService;

	private RequestHandler $requestHandler;

	private ShortcodeSubstitutor $shortcodeSubstitutor;

	private ApiController $apiController;

	private MembershipRepository $membershipRepository;

	private MembershipChangeRepository $membershipChangeRepository;

	private MemberActivityRepository $memberActivityRepository;

	private StatisticsService $statisticsService;

	public function __construct(FapiMemberPlugin $fapiMemberPlugin)
	{
		$this->fapiMemberPlugin = $fapiMemberPlugin;
		Container::set(FapiMemberPlugin::class, $fapiMemberPlugin);

		$this->apiService = Container::get(ApiService::class);
		$this->elementService = Container::get(ElementService::class);
		$this->redirectService = Container::get(RedirectService::class);
		$this->requestHandler = Container::get(RequestHandler::class);
		$this->shortcodeSubstitutor = Container::get(ShortcodeSubstitutor::class);
		$this->apiController = Container::get(ApiController::class);
		$this->fapiMemberDivi = Container::get(FapiMemberDivi::class);
		$this->fapiMemberMioweb = Container::get(FapiMemberMioweb::class);
		$this->membershipRepository = Container::get(MembershipRepository::class);
		$this->membershipChangeRepository = Container::get(MembershipChangeRepository::class);
		$this->memberActivityRepository = Container::get(MemberActivityRepository::class);
		$this->statisticsService = Container::get(StatisticsService::class);
	}

	public function initialize(): void
	{
		$this->addHooks();
		if (get_option(OptionKey::LEGACY_OPTIONS_MIGRATED) !== '1') {
			return;
		}

		$this->generateTokenIfNeeded();
		$this->migrateCredentialsIfNeeded();

		update_option(OptionKey::FAPI_MEMBER_VERSION, FAPI_MEMBER_PLUGIN_VERSION);
	}

	private function generateTokenIfNeeded(): void
	{
		$token = get_option(OptionKey::TOKEN, '');

		if (!$token) {
			update_option(OptionKey::TOKEN, Random::generate(20, 'A-Za-z'));
		}
	}

	public function migrateCredentialsIfNeeded(): void
	{
		$oldVersion = get_option(OptionKey::FAPI_MEMBER_VERSION, '');

		if (!empty($oldVersion)) {
			return;
		}

		$fapiCredentials = get_option(OptionKey::API_CREDENTIALS, null);

		if ((!empty($fapiCredentials))) {
			return;
		}

		$apiUser = get_option(OptionKey::API_USER, null);
		$apiKey = get_option(OptionKey::API_KEY, null);

		if (empty($apiKey) || empty($apiUser)) {
			return;
		}

		update_option(
			OptionKey::API_CREDENTIALS,
			json_encode(
				[
					[
						'username' => $apiUser,
						'token' => $apiKey,
					],
				]
			)
		);

		$credentialsOk = $this->apiService->checkCredentials();
		update_option(OptionKey::API_CHECKED, $credentialsOk);

		if (!$credentialsOk) {
			update_option(OptionKey::API_CREDENTIALS, '0');
		}
	}

	private function addHooks(): void
	{
		$this->addInitHooks();
		$this->addAdminHooks();
		$this->registerUserFapiMemberTableColumn();

		if (version_compare($GLOBALS['wp_version'], '6.8', '<')) {
			add_action('init', static function (): void {
				$file = 'fapi-member-' . sanitize_file_name(determine_locale()) . '.mo';
				if (!is_textdomain_loaded('fapi-member') && !is_file(WP_LANG_DIR . '/plugins/' . $file)) {
					load_textdomain('fapi-member', FAPI_MEMBER_PLUGIN_PATH . 'languages/' . $file);
				}
			}, 1);
		}

		add_action('init', [$this, 'registerPublicStyles']);
		add_action('wp_enqueue_scripts', [$this, 'enqueueLevelSelectionStyle']);

		add_action('rest_api_init', [$this, 'addRestEndpoints']);

		// adds meta boxed to setting page/post side bar
		add_action('add_meta_boxes', [$this->elementService, 'addMetaBoxes']);
		add_action('save_post', [$this->elementService, 'savePostMetadata']);

		// check if page in fapi level
		add_action('template_redirect', [$this->redirectService, 'checkPageForRedirects']);

		// user profile
		add_action('edit_user_profile', [$this->elementService, 'addUserMenuPage']);

		$this->addMiowebHooks();
		$this->addDiviHooks();

		add_image_size('fapi-member-level-selection', 300, 164, true);
		add_filter('login_redirect', [$this->fapiMemberPlugin, 'loginRedirect'], 5, 3);
		add_filter('show_admin_bar', [$this->elementService, 'hideAdminBar']);

		// filters block to render by section and levels provided
		add_filter(
			'render_block',
			function ($blockContent, $block) {
				if (!isset($block['attrs']['hasSectionOrLevel'])) {
					return $blockContent;
				}

				if (!isset($block['attrs']['fapiSectionAndLevels'])) {
					return $blockContent;
				}

				if (DisplayHelper::shouldContentBeRendered(
					(string) $block['attrs']['hasSectionOrLevel'],
					$block['attrs']['fapiSectionAndLevels']
				)) {
					return $blockContent;
				}

				return '';
			},
			15,
			2
		);

		// WPS hide login plugin
		add_filter('whl_logged_in_redirect', [$this->redirectService, 'loggedInRedirect'], 1);
		add_filter('whl_logged_in_redirect', [$this->redirectService, 'loggedInRedirect'], 1);
	}

	private function addInitHooks(): void
	{
		add_filter('wp_sweep_excluded_termids', [$this, 'excludeMemberTermsFromSweep']);
		add_action('init', [self::class, 'registerLevelsTaxonomy']);
		add_action('init', [$this, 'initializeStatisticsIfNeeded']);
		add_action('init', [$this, 'registerRoles']);
		add_action('init', [$this, 'addShortcodes']);
		add_action('init', [$this->fapiMemberPlugin, 'checkTimedLevelUnlock']);
		add_action('init', [$this->statisticsService, 'handleUserActive']);
		add_action(ScheduleKey::EXPIRE_NOTIFICATION, [NotificationRepository::class, 'release']);
	}

	private function addAdminHooks(): void
	{
		add_action('admin_init', [$this, 'registerSettings']);
		add_action('admin_menu', [$this->elementService, 'addAdminMenu']);
		add_action('admin_enqueue_scripts', [$this, 'addScripts']);
	}

	private function addMiowebHooks(): void
	{
		add_action('wp_ajax_open_element_setting', [$this->fapiMemberMioweb, 'addSetting']);
		add_action('wp_ajax_open_row_setting', [$this->fapiMemberMioweb, 'addSetting']);
		add_action('mw_page_init', [$this->fapiMemberMioweb, 'hideContentIfNeeded']);
	}

	public function addDiviHooks(): void
	{
		Container::get(FapiMemberDivi5::class)->registerHooks();

		add_action('divi_extensions_init', [$this, 'initializeDiviExtension']);

		add_filter('et_builder_get_parent_modules', [$this->fapiMemberDivi, 'addToggle']);
		add_filter('et_builder_get_child_modules', [$this->fapiMemberDivi, 'addToggle']);

		foreach ($this->fapiMemberDivi->allowedModuleSlugs as $slug) {
			add_filter("et_pb_all_fields_unprocessed_" . $slug, [$this->fapiMemberDivi, 'addFields']);
		}

		add_filter('et_pb_module_content', [$this->fapiMemberDivi, 'hideElements'], 10, 4);
	}

	public function initializeDiviExtension(): void
	{
		require_once plugin_dir_path(__FILE__) . 'Divi/includes/FmDivi.php';
	}

	private function getSimpleShopData(): array|null
	{
		if (is_plugin_active('simpleshop-cz/simpleshop-cz.php')
			&& class_exists(\Redbit\SimpleShop\WpPlugin\Group::class)
			&& class_exists(\Redbit\SimpleShop\WpPlugin\Membership::class)
			&& class_exists(\Redbit\SimpleShop\WpPlugin\SimpleShop::class)
		) {
			$ssSections = [];

			$groups = new \Redbit\SimpleShop\WpPlugin\Group();

			foreach ($groups->get_groups() as $groupId => $group) {
				$group = new \Redbit\SimpleShop\WpPlugin\Group($groupId);

				$ssSections[] = [
					'id' => $group->id,
					'name' => $group->name,
					'users' => array_values(array_map(function ($user) use ($groupId) {
						$membership = new \Redbit\SimpleShop\WpPlugin\Membership($user->ID);

						return [
							'id' => $user->ID,
							'email' => $user->user_email,
							'registered' => $membership->groups[$groupId]['subscription_date'] ?? null,
							'until' => $membership->groups[$groupId]['valid_to'] ?? null,
						];
					}, $group->get_users())),
				];
			}

			$pagesGroups = [];

			$pages = get_posts([
				'post_type' => PostTypeHelper::getSupportedPostTypes(),
				'post_status' => 'publish',
				'numberposts' => -1,
			]);

			$access = \Redbit\SimpleShop\WpPlugin\SimpleShop::getInstance()->get_access();
			$frontPageId = (int) get_option('page_on_front');
			$timeRules = [
				'get_post_date_to_access',
				'get_post_date_until_to_access',
				'get_post_days_to_access',
				'get_expire_days_after_registration',
			];

			foreach ($pages as $page) {
				$pageGroups = $access->get_post_groups($page->ID);
				if (!is_array($pageGroups) || $pageGroups === []) {
					continue;
				}

				$requiresReview = $page->ID === $frontPageId;
				foreach ($timeRules as $rule) {
					try {
						$requiresReview = $requiresReview || (is_callable([$access, $rule]) && $access->$rule($page->ID));
					} catch (\Throwable) {
						$requiresReview = true;
					}

					if ($requiresReview) {
						break;
					}
				}

				$pagesGroups[] = [
					'id' => $page->ID,
					'name' => $page->post_title,
					'groups' => $pageGroups,
					'requiresReview' => $requiresReview,
				];
			}

			return ['sections' => $ssSections, 'pages' => $pagesGroups];
		}

		return null;
	}

	public function addRestEndpoints(): void
	{
		$this->addRestEndpointV1('sections', 'handleApiSections', RequestMethodType::GET, '__return_true');
		$this->addRestEndpointV1('sections-simple', 'handleApiSectionsSimple', RequestMethodType::GET, '__return_true');
		$this->addRestEndpointV1('callback', 'handleApiCallback', RequestMethodType::POST, [$this->requestHandler, 'hasValidToken']);
		$this->addRestEndpointV1('check-connection', 'handleApiCheckConnectionCallback', RequestMethodType::POST, [$this->requestHandler, 'hasValidToken']);
		$canManage = static fn(): bool => current_user_can(UserPermission::REQUIRED_CAPABILITY);
		$this->addRestEndpointV1(
			'list-forms/(?P<user>[^/]+(?:\+[^/]+)?)',
			'handleApiListFormsCallback',
			RequestMethodType::GET,
			$canManage,
		);
		$this->addRestEndpointV1('divi-forms', 'handleApiDiviFormsCallback', RequestMethodType::GET, $canManage);
		$this->addRestEndpointV1('list-users', 'handleApiUsernamesCallback', RequestMethodType::GET, $canManage);

		$this->addRestEndpointV2('sections');
		$this->addRestEndpointV2('pages');
		$this->addRestEndpointV2('emails');
		$this->addRestEndpointV2('memberships');
		$this->addRestEndpointV2('users');
		$this->addRestEndpointV2('apiConnections');
		$this->addRestEndpointV2('membershipKeys');
		$this->addRestEndpointV2('statistics');
	}

	public function addRestEndpointV2(
		string $route
	): void
	{
		register_rest_route(
			'fapi/v2',
			'/' . $route,
			[
				'methods' => [RequestMethodType::GET, RequestMethodType::POST],
				'callback' => [$this->apiController, 'handleRequest'],
				'permission_callback' => [$this->apiController, 'canAccess'],
			],
		);
	}

	public function addRestEndpointV1(
		string $route,
		string $functionName,
		string $method,
		callable $canAccess,
	): void
	{
		register_rest_route(
			'fapi/v1',
			'/' . $route,
			[
				'methods' => $method,
				'callback' => [$this->requestHandler, $functionName],
				'permission_callback' => $canAccess,
			],
		);
	}

	public function addShortcodes(): void
	{
		add_shortcode('fapi-member-login', [$this->shortcodeSubstitutor, 'shortcodeLoginForm']);
		add_shortcode('fapi-member-user', [$this->shortcodeSubstitutor, 'shortcodeUser']);
		add_shortcode('fapi-member-user-section-expiration', [$this->shortcodeSubstitutor, 'shortcodeSectionExpirationDate']);
		add_shortcode('fapi-member-level-unlock-date', [$this->shortcodeSubstitutor, 'shortcodeLevelUnlockDate']);
		add_shortcode('fapi-member-unlock-level', [$this->shortcodeSubstitutor, 'shortcodeUnlockLevel']);
	}

	public function addScripts(string $hook): void
	{
		if ($hook !== 'toplevel_page_fapi-member-settings' || !current_user_can(UserPermission::REQUIRED_CAPABILITY)) {
			return;
		}

		wp_enqueue_style('fapi-member-admin-font', FAPI_MEMBER_PLUGIN_URL . 'media/font/stylesheet.css', [], FAPI_MEMBER_PLUGIN_VERSION);
		wp_enqueue_script(
			'fapi-member-app',
			add_query_arg('build', filemtime(FAPI_MEMBER_PLUGIN_PATH . 'app/dist/bundle.js'), FAPI_MEMBER_PLUGIN_URL . 'app/dist/bundle.js'),
			['jquery', 'wp-element'],
			FAPI_MEMBER_PLUGIN_VERSION,
			true,
		);

		wp_set_script_translations(
			'fapi-member-app',
			'fapi-member',
			FAPI_MEMBER_PLUGIN_PATH . 'languages'
		);

		$data = [
			'timeZoneOffset' => get_option('gmt_offset'),
			'nonce' => wp_create_nonce('wp_rest'),
			'licenceActive' => $this->apiService->checkLicence(),
			'simpleShop' => $this->getSimpleShopData(),
		];
		wp_add_inline_script(
			'fapi-member-app',
			'window.fapi_member_admin = ' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';',
			'before',
		);
	}

	public function enqueueLevelSelectionStyle(): void
	{
		if (defined('FAPI_SHOWING_LEVEL_SELECTION') && FAPI_SHOWING_LEVEL_SELECTION) {
			wp_enqueue_style('fapi-member-public-style');
		}
	}

	public function registerPublicStyles(): void
	{
		wp_register_style(
			'fapi-member-public-style',
			plugins_url('fapi-member/media/fapi-member-public.css'),
			[],
			FAPI_MEMBER_PLUGIN_VERSION
		);
	}

	public function registerRoles(): void
	{
		if (get_role(User::MEMBER_ROLE) === null) {
			add_role(User::MEMBER_ROLE, __('Člen', 'fapi-member') . ' (FAPI)', get_role('subscriber')?->capabilities ?? ['read' => true]);
		}
	}

	public function registerSettings(): void
	{
		register_setting(
			'options',
			OptionKey::API_USER,
			[
				'type' => 'string',
				'description' => __('FAPI Member - API e-mail', 'fapi-member'),
				'sanitize_callback' => 'sanitize_email',
				'show_in_rest' => false,
				'default' => null,
			]
		);
		register_setting(
			'options',
			OptionKey::API_KEY,
			[
				'type' => 'string',
				'description' => __('FAPI Member - API key', 'fapi-member'),
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest' => false,
				'default' => null,
			]
		);
	}

	public static function registerLevelsTaxonomy(): void
	{
		register_taxonomy(
			'fapi_levels',
			PostTypeHelper::getSupportedPostTypes(),
			[
				'public' => false,
				'hierarchical' => true,
				'show_ui' => false,
				'show_in_rest' => false,
			]
		);
	}

	public function excludeMemberTermsFromSweep(array $excludedTermIds): array
	{
		$memberTermIds = get_terms([
			'taxonomy' => 'fapi_levels',
			'hide_empty' => false,
			'fields' => 'ids',
		]);

		if (is_wp_error($memberTermIds)) {
			return $excludedTermIds;
		}

		return array_values(array_unique(array_merge(
			$excludedTermIds,
			$memberTermIds,
		)));
	}

	public function initializeStatisticsIfNeeded(): void
	{
		if ($this->membershipChangeRepository->tableExists() === false) {
			$this->initializeMembershipChanges();
		}

		if ($this->memberActivityRepository->tableExists() === false) {
			$this->memberActivityRepository->createTableIfNeeded();
		}
	}

	private function initializeMembershipChanges(): void
	{
		$this->membershipChangeRepository->createTableIfNeeded();

		$memberships = $this->membershipRepository->getAll();

		foreach ($memberships as $membershipsByUserId) {
			foreach ($membershipsByUserId as $membership) {
				$this->membershipChangeRepository->addChange(
					$membership->toMembershipChange(
						MembershipChangeType::CREATED,
						$membership->getRegistered(),
					)
				);
			}
		}
	}

	public function registerUserFapiMemberTableColumn(): void
	{
		add_filter('manage_users_columns', [$this->elementService, 'addUserColumn']);
		add_action('manage_users_custom_column', [$this->elementService, 'showUserColumnContent'], 10, 3);
		add_action('show_user_profile', [$this->elementService, 'addUserProfileSection']);
		add_action('edit_user_profile', [$this->elementService, 'addUserProfileSection']);
	}

}
