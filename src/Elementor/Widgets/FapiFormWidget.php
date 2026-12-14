<?php

namespace FapiMember\Elementor\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use FapiMember\Container\Container;
use FapiMember\Model\Enums\UserPermission;
use FapiMember\Service\ApiService;
use FapiMember\Utils\FormEmbed;

final class FapiFormWidget extends Widget_Base {

	/**
	 * @var array<mixed>|null
	 */
	private array|null $formOptions = null;

	public function get_name() {
		return 'fapi_form';
	}

	public function get_title() {
		return esc_html__( 'FAPI form', 'fapi-member' );
	}

	public function get_icon() {
		return 'eicon-cart';
	}

	public function get_custom_help_url() {
		 return 'https://fapi.cz';
	}

	public function get_categories() {
		return array( 'fapi' );
	}

	public function get_keywords() {
		return array( 'fapi', 'sale', 'form' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => esc_html__( 'FAPI', 'fapi-member' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'path',
			array(
				'type'         => Controls_Manager::SELECT,
				'label'        => esc_html__( 'Prodejní formulář', 'fapi-member' ),
				'options'      => $this->getFormOptions(),
				'default'      => '',
				'prefix_class' => 'form-control',
			)
		);

		$this->end_controls_section();

	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		$url = FormEmbed::getScriptUrl($settings['path'] ?? null);
		if ($url !== null) {
			echo '<script type="text/javascript" src="' . esc_url($url) . '"></script>';
		}
	}

	protected function content_template() {
		echo '<div style="text-align: center">' . esc_html__('Zde bude prodejní formulář', 'fapi-member') . '</div>';
	}

	/**
	 * @return array<mixed>
	 */
	private function getFormOptions() {
		if ( $this->formOptions !== null ) {
			return $this->formOptions;
		}

		$this->formOptions = array(
			'' => esc_html__(
				'-- vyberte prodejní formulář --',
				'fapi-member'
			),
		);

		if (!current_user_can(UserPermission::REQUIRED_CAPABILITY)) {
			return $this->formOptions;
		}

		foreach (Container::get(ApiService::class)->getApiClients() as $client) {
			$clientForms = $client->getForms();
			if (!is_array($clientForms)) {
				continue;
			}
			foreach ($clientForms as $form) {
				$this->formOptions[$form['path']] = $form['name'] . sprintf(' (%s)', $client->getConnection()->getApiUser());
			}
		}

		return $this->formOptions;
	}

}
