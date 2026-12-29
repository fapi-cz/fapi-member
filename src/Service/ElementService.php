<?php declare(strict_types=1);

namespace FapiMember\Service;

use FapiMember\Container\Container;
use FapiMember\Model\Enums\PostValue;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Model\MemberLevel;
use FapiMember\Model\MemberSection;
use FapiMember\Repository\LevelRepository;
use FapiMember\Repository\PageRepository;
use FapiMember\Repository\UserRepository;
use FapiMember\Utils\PostTypeHelper;
use WP_Post;
use function add_meta_box;

class ElementService
{
	private LevelRepository $levelRepository;
	private UserRepository $userRepository;
	private PageRepository $pageRepository;

	public function __construct()
	{
		$this->levelRepository = Container::get(LevelRepository::class);
		$this->userRepository = Container::get(UserRepository::class);
		$this->pageRepository = Container::get(PageRepository::class);
	}

	public function addAdminMenu(): void
	{
        $slug = 'fapi-member-settings';

        add_menu_page(
            __( 'FAPI Member', 'fapi-member' ),
            __( 'FAPI Member', 'fapi-member' ),
            UserPermission::REQUIRED_CAPABILITY,
            $slug,
            [$this, 'addMenuPage'],
            sprintf(
				'data:image/svg+xml;base64,%s',
				base64_encode( file_get_contents( __DIR__ . '/../../_sources/F_fapi2.svg') )
			)
        );
    }

    public function addMenuPage(): void
	{
		echo '<div class="wrap"><div id="fapi-member-settings"></div></div>';
    }

	public function addUserMenuPage(): void
	{
		echo '<div class="wrap"><div id="fapi-member-user-settings"></div></div>';
    }

	public function addMetaBoxes(): void
	{
		$screens = PostTypeHelper::getSupportedPostTypes();

		add_meta_box(
			'fapi_member_meta_box_id',
			'FAPI Member',
			function (WP_Post $post) {
				wp_nonce_field('fapi_member_sections_' . $post->ID, 'fapi_member_sections_nonce');
				echo '<p>' . esc_html__('Přiřazené sekce a úrovně', 'fapi-member') . '</p>';
				echo '<input name="' . esc_attr(PostValue::SECTIONS) . '[]" type="hidden" value="-1">';

				$levels = $this->levelRepository->getAllAsLevels();
				$sections = $this->levelRepository->getAllSections();
				$levelsForThisPage = [];

				foreach ($levels as $level) {
					if (in_array($post->ID, $level->getPageIds(), true)) {
						$levelsForThisPage[] = $level->getId();
					}
				}

				foreach ($sections as $section) {
					echo '<p>';
					$this->renderCheckbox($section, $levelsForThisPage);

					foreach ($section->getLevels() as $level) {
						echo '<span style="margin: 15px;"></span>';
						$this->renderCheckbox($level, $levelsForThisPage);
					}

					echo '</p>';
				}

				echo '<input name="fapi_member_sections_complete" type="hidden" value="1">';
			},
			$screens,
			'side'
		);
	}

	public function savePostMetadata(int $postId): void
	{
		if (!isset($_POST['fapi_member_sections_nonce'], $_POST[PostValue::SECTIONS], $_POST['fapi_member_sections_complete'])
			|| !is_string($_POST['fapi_member_sections_nonce'])
			|| !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fapi_member_sections_nonce'])), 'fapi_member_sections_' . $postId)
			|| $_POST['fapi_member_sections_complete'] !== '1'
			|| !current_user_can('edit_post', $postId)
			|| (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
			|| wp_is_post_revision($postId)
			|| wp_is_post_autosave($postId)
			|| !in_array(get_post_type($postId), PostTypeHelper::getSupportedPostTypes(), true)
			|| !is_array($_POST[PostValue::SECTIONS])
		) {
			return;
		}

		$selection = array_map('sanitize_text_field', wp_unslash($_POST[PostValue::SECTIONS]));
		if (array_shift($selection) !== '-1') {
			return;
		}

		$levelIds = $this->levelRepository->getAllAsLevelIds();
		$selected = [];
		foreach ($selection as $value) {
			if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value) || !in_array((int) $value, $levelIds, true)) {
				return;
			}
			$selected[(int) $value] = true;
		}

		foreach ($levelIds as $levelId) {
			$pageIds = $this->pageRepository->getPageIdsByLevelId($levelId);
			$key = array_search($postId, $pageIds, true);
			if (isset($selected[$levelId]) && $key === false) {
				$pageIds[] = $postId;
			} elseif (!isset($selected[$levelId]) && $key !== false) {
				unset($pageIds[$key]);
			} else {
				continue;
			}

			$this->pageRepository->updatePagesForLevel($levelId, $pageIds);
		}
	}

	public function hideAdminBar($original) {
		$user = $this->userRepository->getCurrentUser();

		if ($user?->isMember()) {
			return false;
		}

		return $original;
	}

	private function renderCheckbox(MemberSection|MemberLevel $level, array $levelsForThisPage): void
	{
		$isAssigned = in_array($level->getId(), $levelsForThisPage, true);

		echo '<input name="' . esc_attr(PostValue::SECTIONS) . '[]" ' . checked($isAssigned, true, false)
			. ' type="checkbox" value="' . esc_attr((string) $level->getId()) . '">' . esc_html($level->getName()) . '<br>';
	}

    public function addUserColumn($columns)
    {
        if (isset($columns['posts'])) {
            $posts = $columns['posts'];
            unset($columns['posts']);
        }

        $columns['fapi_member_edit'] = __('Upravit ve FAPI Member', 'fapi-member');

        if (isset($posts)) {
            $columns['posts'] = $posts;
        }

        return $columns;
    }

    public function showUserColumnContent($value, $columnName, $userId)
    {
        if ('fapi_member_edit' == $columnName) {
            $editUrl = admin_url('admin.php?page=fapi-member-settings&fm-page=members&member=' . $userId);
            return '<a href="' . esc_url($editUrl) . '">' . esc_html__('Upravit ve FAPI Member', 'fapi-member') . '</a>';
        }

        return $value;
    }

    public function addUserProfileSection($user)
    {
        if (!current_user_can('edit_users')) {
            return;
        }

        $editUrl = admin_url('admin.php?page=fapi-member-settings&fm-page=members&member=' . $user->ID);

        echo '<h2>' . esc_html__('FAPI Member', 'fapi-member') . '</h2>';
        echo '<table class="form-table"><tr><th>' . esc_html__('Nastavení členských sekcí', 'fapi-member') . '</th><td>';
        echo '<a href="' . esc_url($editUrl) . '" class="button button-secondary">' . esc_html__('Upravit ve FAPI Member', 'fapi-member') . '</a>';
        echo '</td></tr></table>';
    }

}
