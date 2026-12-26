<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager as C;

/** Shared controls. Values left empty follow the flow. */
abstract class AmarCheckout_Elementor_Base extends \Elementor\Widget_Base {

	public function get_categories() {
		return array( 'amarcheckout', 'general' );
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

/** Shared part of the order button and the price box. */
abstract class AmarCheckout_Elementor_Part extends AmarCheckout_Elementor_Base {

	public function get_keywords() {
		return array( 'amarcheckout', 'order', 'button', 'price', 'buy' );
	}

	protected function source_controls() {
		$this->add_control( 'flow', array( 'label' => 'Flow', 'type' => C::SELECT, 'options' => array( '' => 'The flow of this page' ) + AmarCheckout_Flow::choices(), 'default' => '' ) );
		$pack = array( '' => 'Selected by default' );
		for ( $i = 1; $i <= 10; $i++ ) {
			$pack[ $i ] = 'Package ' . $i;
		}
		$this->add_control( 'pack', array( 'label' => 'Package', 'type' => C::SELECT, 'options' => $pack, 'default' => '', 'description' => 'Counted from the top in the flow, under Products. The price always comes from there.' ) );
	}

	protected function bangla_control() {
		$this->add_control( 'bangla', array( 'label' => 'Bangla digits (১২৩)', 'type' => C::SWITCHER, 'default' => '' ) );
	}

	protected function align_control( $selector, $property = 'justify-content' ) {
		$o = array();
		foreach ( array( 'flex-start' => array( 'Left', 'left' ), 'center' => array( 'Center', 'center' ), 'flex-end' => array( 'Right', 'right' ) ) as $k => $l ) {
			$o[ $k ] = array( 'title' => $l[0], 'icon' => 'eicon-text-align-' . $l[1] );
		}
		$this->add_responsive_control( 'align', array( 'label' => 'Position', 'type' => C::CHOOSE, 'options' => $o, 'default' => 'center', 'selectors' => array( '{{WRAPPER}} ' . $selector => $property . ': {{VALUE}};' ) ) );
	}

	protected static function editing() {
		return \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
	}

	/** Plain text settings, cleaned. */
	protected function values( $texts, $switches ) {
		$s   = $this->get_settings_for_display();
		$out = array( 'flow' => (int) ( $s['flow'] ?? 0 ), 'pack' => (int) ( $s['pack'] ?? 0 ) );
		foreach ( $texts as $k ) {
			$out[ $k ] = sanitize_text_field( is_scalar( $s[ 't_' . $k ] ?? '' ) ? $s[ 't_' . $k ] ?? '' : '' );
		}
		foreach ( $switches as $k ) {
			$out[ $k ] = 'yes' === ( $s[ $k ] ?? '' );
		}
		return $out;
	}
}

class AmarCheckout_Elementor_Button extends AmarCheckout_Elementor_Part {

	public function get_name() {
		return 'amarco_button';
	}
	public function get_title() {
		return 'AmarCheckout Order Button';
	}
	public function get_icon() {
		return 'eicon-button';
	}
	public function get_script_depends() {
		return array( 'amarco' );
	}

	protected function register_controls() {
		$this->start_controls_section( 'main', array( 'label' => 'Order button' ) );
		$this->add_control( 't_text', array( 'label' => 'Text', 'type' => C::TEXT, 'default' => 'অর্ডার করুন - {price}', 'label_block' => true, 'dynamic' => array( 'active' => true ), 'description' => '{price} {old} {save} {percent} {name} are filled in from the flow.' ) );
		$this->add_control( 't_sub', array( 'label' => 'Small text below', 'type' => C::TEXT, 'default' => '', 'label_block' => true, 'dynamic' => array( 'active' => true ) ) );
		$this->add_control( 'icon', array( 'label' => 'Icon', 'type' => C::ICONS, 'default' => array( 'value' => 'fas fa-shopping-bag', 'library' => 'fa-solid' ) ) );
		$this->source_controls();
		$this->bangla_control();
		$this->add_control( 'pulse', array( 'label' => 'Gentle movement', 'type' => C::SWITCHER, 'default' => '' ) );
		$this->add_control( 'fixed', array( 'label' => 'Keep at the bottom on phones', 'type' => C::SWITCHER, 'default' => '', 'description' => 'It hides while the form is on screen. When the form of this page already has its own fixed button, only that one is shown.' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'st_btn', array( 'label' => 'Button', 'tab' => C::TAB_STYLE ) );
		$this->align_control( '.of-go' );
		$this->add_responsive_control( 'width', array( 'label' => 'Width', 'type' => C::SLIDER, 'size_units' => array( 'px', '%' ), 'range' => array( 'px' => array( 'min' => 120, 'max' => 900 ) ), 'selectors' => array( '{{WRAPPER}} .of-go .of-btn' => 'width: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'btn_bg', array( 'label' => 'Button colour', 'type' => C::COLOR, 'selectors' => array( '{{WRAPPER}} .amarco' => '--of-btn: {{VALUE}} !important;' ) ) );
		$this->add_control( 'btn_ink', array( 'label' => 'Text colour', 'type' => C::COLOR, 'selectors' => array( '{{WRAPPER}} .amarco' => '--of-btn-ink: {{VALUE}} !important;' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'ty_btn', 'selector' => '{{WRAPPER}} .amarco .of-btn' ) );
		$this->add_responsive_control( 'r', array( 'label' => 'Corner roundness', 'type' => C::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 60 ) ), 'selectors' => array( '{{WRAPPER}} .amarco' => '--of-r: {{SIZE}}px !important;' ) ) );
		$this->add_responsive_control( 'btn_pad', array( 'label' => 'Inner space', 'type' => C::DIMENSIONS, 'size_units' => array( 'px', 'em' ), 'selectors' => array( '{{WRAPPER}} .amarco .of-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => 'shadow', 'selector' => '{{WRAPPER}} .amarco .of-btn' ) );
		$this->end_controls_section();
	}

	protected function render() {
		$icon = $this->get_settings_for_display( 'icon' );
		ob_start();
		if ( ! empty( $icon['value'] ) ) {
			\Elementor\Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
		}
		$icon = ob_get_clean();
		echo AmarCheckout_Parts::button( $this->values( array( 'text', 'sub' ), array( 'bangla', 'pulse', 'fixed' ) ), $icon, self::editing() ); // phpcs:ignore
	}
}

class AmarCheckout_Elementor_Price extends AmarCheckout_Elementor_Part {

	public function get_name() {
		return 'amarco_price';
	}
	public function get_title() {
		return 'AmarCheckout Price Box';
	}
	public function get_icon() {
		return 'eicon-product-price';
	}

	protected function register_controls() {
		$this->start_controls_section( 'main', array( 'label' => 'Price' ) );
		$this->source_controls();
		$this->add_control( 't_before', array( 'label' => 'Text above', 'type' => C::TEXT, 'default' => '', 'label_block' => true, 'description' => 'For example {name}.' ) );
		$this->add_control( 'old', array( 'label' => 'Show the old price', 'type' => C::SWITCHER, 'default' => 'yes', 'description' => 'Shown when the flow has an old price or a discount for this package.' ) );
		$this->add_control( 't_save', array( 'label' => 'Discount label', 'type' => C::TEXT, 'default' => 'সাশ্রয় {save}', 'label_block' => true, 'description' => '{save} is the amount, {percent} the percentage. Hidden when there is no discount.' ) );
		$this->add_control( 't_after', array( 'label' => 'Text below', 'type' => C::TEXT, 'default' => '', 'label_block' => true ) );
		$this->bangla_control();
		$this->end_controls_section();

		$this->start_controls_section( 'st_price', array( 'label' => 'Price', 'tab' => C::TAB_STYLE ) );
		$this->align_control( '.of-pr', 'align-items' );
		foreach ( array( 'now' => array( 'New price', '.of-pr strong' ), 'was' => array( 'Old price', '.of-pr del' ), 'lab' => array( 'Discount label', '.of-pr .of-pr-save' ), 'txt' => array( 'Other text', '.of-pr .of-pr-label, {{WRAPPER}} .of-pr .of-pr-note' ) ) as $k => $l ) {
			$this->add_control( 'h_' . $k, array( 'label' => $l[0], 'type' => C::HEADING, 'separator' => 'before' ) );
			$this->add_control( 'c_' . $k, array( 'label' => 'Colour', 'type' => C::COLOR, 'selectors' => array( '{{WRAPPER}} ' . $l[1] => 'color: {{VALUE}};' ) ) );
			if ( 'lab' === $k ) {
				$this->add_control( 'b_lab', array( 'label' => 'Background', 'type' => C::COLOR, 'selectors' => array( '{{WRAPPER}} .of-pr .of-pr-save' => 'background: {{VALUE}};' ) ) );
			}
			$this->add_group_control( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'ty_' . $k, 'selector' => '{{WRAPPER}} ' . $l[1] ) );
		}
		$this->end_controls_section();
	}

	protected function render() {
		echo AmarCheckout_Parts::price( $this->values( array( 'before', 'save', 'after' ), array( 'bangla', 'old' ) ), self::editing() ); // phpcs:ignore
	}
}
