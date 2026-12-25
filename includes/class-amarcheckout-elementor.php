<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as C;

/** Shared controls. Values left empty follow the flow. */
abstract class AmarCheckout_Elementor_Base extends \Elementor\Widget_Base {

	public function get_categories() {
		return array( 'general' );
	}
	public function get_keywords() {
		return array( 'order', 'checkout', 'form', 'thank you', 'amarcheckout' );
	}
	public function get_style_depends() {
		return array( 'amarco' );
	}

	protected function text_control( $key, $label, $type = C::TEXT ) {
		$this->add_control( $key, array( 'label' => $label, 'type' => $type, 'default' => '', 'placeholder' => 'From the flow', 'label_block' => true, 'dynamic' => array( 'active' => true ) ) );
	}

	/** Hide switches work with CSS, so the change is instant in the editor. */
	protected function hide_control( $key, $label, $class ) {
		$this->add_control( $key, array( 'label' => $label, 'type' => C::SWITCHER, 'label_on' => 'Hide', 'label_off' => 'Show', 'return_value' => 'none', 'default' => '', 'selectors' => array( '{{WRAPPER}} ' . $class => 'display: {{VALUE}} !important;' ) ) );
	}

	protected function style_controls( $button = true ) {
		$var = function ( $name ) { return array( '{{WRAPPER}} .amarco' => "--of-$name: {{VALUE}} !important;" ); };
		$px  = function ( $name ) { return array( '{{WRAPPER}} .amarco' => "--of-$name: {{SIZE}}px !important;" ); };

		$this->start_controls_section( 'st_box', array( 'label' => 'Box and colours', 'tab' => C::TAB_STYLE ) );
		foreach ( array( 'accent' => 'Main colour', 'bg' => 'Background', 'ink' => 'Text colour', 'line' => 'Border colour' ) as $k => $l ) {
			// "surface" is the control name used before version 1.4.
			$this->add_control( 'bg' === $k ? 'surface' : $k, array( 'label' => $l, 'type' => C::COLOR, 'selectors' => $var( $k ) ) );
		}
		$this->add_responsive_control( 'w', array( 'label' => 'Maximum width', 'type' => C::SLIDER, 'range' => array( 'px' => array( 'min' => 280, 'max' => 1400 ) ), 'selectors' => $px( 'w' ) ) );
		$this->add_responsive_control( 'r', array( 'label' => 'Corner roundness', 'type' => C::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 30 ) ), 'selectors' => $px( 'r' ) ) );
		$this->add_responsive_control( 'pad', array( 'label' => 'Inner space', 'type' => C::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .amarco .of-form' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'shadow', 'selector' => '{{WRAPPER}} .amarco .of-form' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'st_text', array( 'label' => 'Text', 'tab' => C::TAB_STYLE ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'ty_all', 'label' => 'All text', 'selector' => '{{WRAPPER}} .amarco' ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'ty_head', 'label' => 'Heading', 'selector' => '{{WRAPPER}} .amarco .of-heading, {{WRAPPER}} .amarco .of-ty-title' ) );
		$this->add_control( 'head_color', array( 'label' => 'Heading colour', 'type' => C::COLOR, 'selectors' => array( '{{WRAPPER}} .amarco .of-heading, {{WRAPPER}} .amarco .of-ty-title' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'st_btn', array( 'label' => 'Button', 'tab' => C::TAB_STYLE ) );
		$this->add_control( 'btn_bg', array( 'label' => 'Button colour', 'type' => C::COLOR, 'selectors' => $var( 'btn' ) ) );
		$this->add_control( 'btn_ink', array( 'label' => 'Button text colour', 'type' => C::COLOR, 'selectors' => $var( 'btn-ink' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'ty_btn', 'selector' => '{{WRAPPER}} .amarco .of-btn' ) );
		$this->add_responsive_control( 'btn_pad', array( 'label' => 'Button inner space', 'type' => C::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .amarco .of-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();
	}

	protected function overrides( $map ) {
		$s   = $this->get_settings_for_display();
		$out = array();
		foreach ( $map as $control => $key ) {
			if ( isset( $s[ $control ] ) && '' !== trim( (string) $s[ $control ] ) ) {
				$out[ $key ] = sanitize_textarea_field( $s[ $control ] );
			}
		}
		return $out;
	}
}

class AmarCheckout_Elementor_Widget extends AmarCheckout_Elementor_Base {

	public function get_name() {
		return 'amarco_checkout';
	}
	public function get_title() {
		return 'AmarCheckout Form';
	}
	public function get_icon() {
		return 'eicon-checkout';
	}
	public function get_script_depends() {
		return array( 'amarco' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'main', array( 'label' => 'Order form' ) );
		$this->add_control( 'flow', array( 'label' => 'Flow', 'type' => C::SELECT, 'options' => array( '' => 'Select a flow' ) + AmarCheckout_Flow::choices(), 'default' => '' ) );
		$this->add_control( 'flow_link', array(
			'type'            => C::RAW_HTML,
			'raw'             => 'Packages, prices, fields and delivery charges are changed in the flow. <a target="_blank" href="' . esc_url( admin_url( 'admin.php?page=amarcheckout-flows' ) ) . '">Open flows</a>',
			'content_classes' => 'elementor-descriptor',
		) );
		$this->text_control( 't_heading', 'Heading' );
		$this->text_control( 't_sub', 'Text under the heading', C::TEXTAREA );
		$this->text_control( 't_button', 'Button text' );
		$this->text_control( 't_note', 'Text under the button', C::TEXTAREA );
		$this->end_controls_section();

		$this->start_controls_section( 'parts', array( 'label' => 'Show or hide' ) );
		$this->add_control( 'layout', array( 'label' => 'Layout on computer', 'type' => C::SELECT, 'options' => array( '' => 'From the flow', 'auto' => 'Two columns', 'one' => 'One column' ), 'default' => '' ) );
		$this->hide_control( 'h_head', 'Heading', '.of-heading' );
		$this->hide_control( 'h_img', 'Product images', '.of-img' );
		$this->hide_control( 'h_sum', 'Order summary', '.of-summary' );
		$this->end_controls_section();
		$this->style_controls();
	}

	protected function render() {
		echo AmarCheckout_Checkout::render( (int) $this->get_settings_for_display( 'flow' ), $this->overrides( array( 't_heading' => 'heading', 't_sub' => 'subheading', 't_button' => 'button', 't_note' => 'btn_note', 'layout' => 'layout' ) ) ); // phpcs:ignore
	}
}

class AmarCheckout_Elementor_Thankyou extends AmarCheckout_Elementor_Base {

	public function get_name() {
		return 'amarco_thankyou';
	}
	public function get_title() {
		return 'AmarCheckout Thank You';
	}
	public function get_icon() {
		return 'eicon-check-circle';
	}

	protected function register_controls() {
		$this->start_controls_section( 'main', array( 'label' => 'Thank you' ) );
		$this->add_control( 'flow', array( 'label' => 'Flow (for the preview here)', 'type' => C::SELECT, 'options' => array( '' => 'Select a flow' ) + AmarCheckout_Flow::choices(), 'default' => '', 'description' => 'The editor shows a sample order. Customers see their own order.' ) );
		$this->text_control( 't_title', 'Title' );
		$this->text_control( 't_text', 'Message', C::TEXTAREA );
		$this->text_control( 't_phone', 'Call button number' );
		$this->text_control( 't_wa', 'WhatsApp button number' );
		$this->end_controls_section();

		$this->start_controls_section( 'parts', array( 'label' => 'Show or hide' ) );
		$this->hide_control( 'h_tick', 'Tick icon', '.of-tick' );
		$this->hide_control( 'h_title', 'Title', '.of-ty-title' );
		$this->hide_control( 'h_text', 'Message', '.of-ty-text' );
		$this->hide_control( 'h_num', 'Order number', '.of-ty-num' );
		$this->hide_control( 'h_steps', 'What happens next', '.of-ty-steps' );
		$this->hide_control( 'h_sum', 'Order summary', '.of-ty-sum' );
		$this->hide_control( 'h_info', 'Customer details', '.of-ty-who' );
		$this->hide_control( 'h_help', 'Call and WhatsApp buttons', '.of-ty-help' );
		$this->end_controls_section();
		$this->style_controls();
	}

	protected function render() {
		echo AmarCheckout_Thankyou::widget( (int) $this->get_settings_for_display( 'flow' ), $this->overrides( array( 't_title' => 'ty_title', 't_text' => 'ty_text', 't_phone' => 'ty_phone', 't_wa' => 'ty_whatsapp' ) ), \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode() ); // phpcs:ignore
	}
}
